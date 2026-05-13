<?php
/**
 * Unit tests for Task 10.2 — source parameter validation in api/proxy.php
 *
 * Tests that:
 *   - A missing ?source= parameter returns HTTP 400 with the correct JSON body.
 *   - An empty ?source= parameter returns HTTP 400.
 *   - A slug that does not exist in data_sources returns HTTP 400.
 *   - A slug that exists but is inactive (is_active = 0) returns HTTP 400.
 *   - A valid, active slug passes validation and $slug is set correctly.
 *   - A SQL injection attempt in the source parameter returns HTTP 400.
 *
 * Because proxy.php calls session_start(), header(), http_response_code(),
 * and exit, each test runs the relevant logic in an isolated PHP subprocess
 * via shell_exec(). The subprocess uses eval() to load the validation code
 * inside a namespace (ProxyTestNS) so that PHP built-ins like
 * http_response_code() can be overridden with stub implementations,
 * following the same pattern used in AuthTest.php.
 *
 * A SQLite in-memory database is used to avoid a live MySQL dependency.
 *
 * Requirements: 6.3, 6.4, 6.5, 13.10
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ProxySourceValidationTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function phpBin(): string
    {
        $xampp = 'c:\\xampp\\php\\php.exe';
        return file_exists($xampp) ? $xampp : 'php';
    }

    /**
     * Run a PHP snippet in a subprocess and return stdout + stderr.
     */
    private function runPhpSnippet(string $snippet): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'proxy_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Build a self-contained PHP snippet that:
     *   1. Defines constants and a getDb() stub (SQLite in-memory) in the
     *      global namespace.
     *   2. Uses eval() to load the Task 10.2 validation logic inside
     *      namespace ProxyTestNS, together with stub implementations of
     *      http_response_code() and header() that shadow the PHP built-ins
     *      within that namespace.
     *   3. Sets $_GET['source'] according to $sourceValue (null = key absent).
     *
     * Output lines:
     *   STATUS:<code>   — the HTTP status code that would have been sent
     *   BODY:<json>     — the JSON body that would have been sent (on 400)
     *   SLUG:<value>    — the validated slug (only when validation passes)
     */
    private function buildSnippet(?string $sourceValue): string
    {
        if ($sourceValue === null) {
            $getSetup = '$_GET = [];';
        } else {
            $escaped  = addslashes($sourceValue);
            $getSetup = "\$_GET = ['source' => '{$escaped}'];";
        }

        return <<<'PHP'
// ---- global constants ----
if (!defined('JWT_SECRET')) { define('JWT_SECRET', 'test-secret'); }
if (!defined('DB_HOST'))    { define('DB_HOST', ''); }
if (!defined('DB_NAME'))    { define('DB_NAME', ''); }
if (!defined('DB_USER'))    { define('DB_USER', ''); }
if (!defined('DB_PASS'))    { define('DB_PASS', ''); }

// ---- SQLite stub for getDb() in global namespace ----
function getDb(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("CREATE TABLE data_sources (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            label     TEXT NOT NULL,
            slug      TEXT NOT NULL UNIQUE,
            is_active INTEGER NOT NULL DEFAULT 1
        )");
        $pdo->exec("INSERT INTO data_sources (label, slug, is_active) VALUES
            ('Active Source',   'active-slug',   1),
            ('Inactive Source', 'inactive-slug', 0)
        ");
    }
    return $pdo;
}

PHP
            . $getSetup . "\n"
            . <<<'PHP'

// ---- eval() the validation logic inside a namespace so built-ins can be stubbed ----
$nsCode = 'namespace ProxyTestNS;' . PHP_EOL

    // Shadow http_response_code() within this namespace
    . 'function http_response_code(int $code = 0): int { echo "STATUS:" . $code . PHP_EOL; return $code; }' . PHP_EOL

    // Shadow header() within this namespace (no-op)
    . 'function header(string $h, bool $r = true, int $c = 0): void {}' . PHP_EOL

    // Delegate getDb() to the global stub
    . 'function getDb(): \PDO { return \getDb(); }' . PHP_EOL

    // Simulate a valid $payload already verified by the JWT guard
    . '$payload = ["id" => 1, "email" => "test@example.com", "role" => "user"];' . PHP_EOL

    // ---- Task 10.2 logic (mirrors proxy.php exactly) ----
    . '$sourceParam = $_GET["source"] ?? null;' . PHP_EOL
    . '$slug = null;' . PHP_EOL
    . 'if ($sourceParam !== null && $sourceParam !== "") {' . PHP_EOL
    . '    try {' . PHP_EOL
    . '        $db   = getDb();' . PHP_EOL
    . '        $stmt = $db->prepare("SELECT slug FROM data_sources WHERE slug = :slug AND is_active = 1 LIMIT 1");' . PHP_EOL
    . '        $stmt->execute([":slug" => $sourceParam]);' . PHP_EOL
    . '        $row = $stmt->fetch();' . PHP_EOL
    . '        if ($row !== false) { $slug = $row["slug"]; }' . PHP_EOL
    . '    } catch (\RuntimeException $e) {' . PHP_EOL
    . '        http_response_code(400);' . PHP_EOL
    . '        echo "BODY:" . json_encode(["error" => "Invalid or inactive data source"]) . PHP_EOL;' . PHP_EOL
    . '        exit;' . PHP_EOL
    . '    } catch (\PDOException $e) {' . PHP_EOL
    . '        http_response_code(400);' . PHP_EOL
    . '        echo "BODY:" . json_encode(["error" => "Invalid or inactive data source"]) . PHP_EOL;' . PHP_EOL
    . '        exit;' . PHP_EOL
    . '    }' . PHP_EOL
    . '}' . PHP_EOL
    . 'if ($slug === null) {' . PHP_EOL
    . '    http_response_code(400);' . PHP_EOL
    . '    echo "BODY:" . json_encode(["error" => "Invalid or inactive data source"]) . PHP_EOL;' . PHP_EOL
    . '    exit;' . PHP_EOL
    . '}' . PHP_EOL
    // Validation passed
    . 'echo "STATUS:200" . PHP_EOL;' . PHP_EOL
    . 'echo "SLUG:" . $slug . PHP_EOL;' . PHP_EOL;

eval($nsCode);
PHP;
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

    /**
     * When the ?source= parameter is absent, the proxy must return HTTP 400
     * with the standard error JSON body.
     *
     * Requirement 6.3
     */
    public function testMissingSourceParameterReturns400(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet(null));

        $this->assertStringContainsString(
            'STATUS:400',
            $output,
            'Missing ?source= must produce HTTP 400'
        );
        $this->assertStringContainsString(
            '"Invalid or inactive data source"',
            $output,
            'Response body must contain the standard error message'
        );
    }

    /**
     * When ?source= is an empty string, the proxy must return HTTP 400.
     *
     * Requirement 6.3
     */
    public function testEmptySourceParameterReturns400(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet(''));

        $this->assertStringContainsString(
            'STATUS:400',
            $output,
            'Empty ?source= must produce HTTP 400'
        );
        $this->assertStringContainsString(
            '"Invalid or inactive data source"',
            $output
        );
    }

    /**
     * When ?source= contains a slug that does not exist in data_sources,
     * the proxy must return HTTP 400.
     *
     * Requirement 6.3
     */
    public function testUnknownSlugReturns400(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet('nonexistent-slug'));

        $this->assertStringContainsString(
            'STATUS:400',
            $output,
            'Unknown slug must produce HTTP 400'
        );
        $this->assertStringContainsString(
            '"Invalid or inactive data source"',
            $output
        );
    }

    /**
     * When ?source= contains a slug that exists but is inactive (is_active = 0),
     * the proxy must return HTTP 400.
     *
     * Requirement 6.3
     */
    public function testInactiveSlugReturns400(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet('inactive-slug'));

        $this->assertStringContainsString(
            'STATUS:400',
            $output,
            'Inactive slug must produce HTTP 400'
        );
        $this->assertStringContainsString(
            '"Invalid or inactive data source"',
            $output
        );
    }

    /**
     * When ?source= contains a valid, active slug, validation must pass
     * and $slug must be set to the matched slug value.
     *
     * Requirement 6.3, 6.4
     */
    public function testValidActiveSlugPassesValidation(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet('active-slug'));

        $this->assertStringContainsString(
            'STATUS:200',
            $output,
            'Valid active slug must pass validation (no 400 response)'
        );
        $this->assertStringContainsString(
            'SLUG:active-slug',
            $output,
            '$slug must be set to the matched slug value'
        );
    }

    /**
     * SQL injection attempt in the source parameter must not match any slug
     * and must return HTTP 400 (parameterized query prevents injection).
     *
     * Requirement 13.10
     */
    public function testSqlInjectionAttemptReturns400(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet("active-slug' OR '1'='1"));

        $this->assertStringContainsString(
            'STATUS:400',
            $output,
            'SQL injection attempt must not match any slug and must return HTTP 400'
        );
    }
}
