<?php
/**
 * Unit tests for includes/auth.php
 *
 * Tests requireAuth() and requireAdmin() redirect behaviour.
 *
 * Because both functions call header() and exit, they cannot be invoked
 * directly inside a PHPUnit process without terminating the test runner.
 *
 * Strategy: load auth.php's source code into a PHP namespace (AuthTestNS)
 * via eval(). Within that namespace we define stub versions of header() and
 * setcookie() that print to stdout instead of sending real HTTP headers.
 * PHP's namespace function resolution means that unqualified calls to
 * header() inside the eval'd code resolve to AuthTestNS\header() first,
 * so our stubs intercept every redirect call.
 *
 * The exit() call still terminates the subprocess, but since we run each
 * test case in a separate PHP subprocess via shell_exec(), the PHPUnit
 * process itself is never terminated.
 *
 * Requirements: 2.1, 2.2, 2.3, 2.4, 2.5
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class AuthTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Absolute path to the PHP CLI executable.
     */
    private function phpBin(): string
    {
        $xampp = 'c:\\xampp\\php\\php.exe';
        return file_exists($xampp) ? $xampp : 'php';
    }

    /**
     * Run a PHP snippet in a subprocess and return the raw stdout output.
     *
     * The snippet is written to a temporary file to avoid shell-quoting issues.
     *
     * @param string $snippet PHP code (without opening <?php tag).
     * @return string Raw stdout from the subprocess.
     */
    private function runPhpSnippet(string $snippet): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'auth_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Build the PHP snippet that:
     *   1. Defines JWT_SECRET.
     *   2. Loads jwt.php (global namespace, needed by auth.php).
     *   3. Reads auth.php source, strips its <?php tag and its own
     *      require_once for jwt.php, then wraps the remaining code in the
     *      AuthTestNS namespace together with header() and setcookie() stubs.
     *   4. eval()s the namespaced code so that AuthTestNS\requireAuth() and
     *      AuthTestNS\requireAdmin() are defined with interceptable redirects.
     *
     * @param string $cookieSetup PHP code that populates $_COOKIE.
     * @param string $callCode    PHP code that calls the function under test.
     * @return string Complete PHP snippet (no opening tag).
     */
    private function buildSnippet(string $cookieSetup, string $callCode): string
    {
        $jwtPath  = addslashes(__DIR__ . '/../includes/jwt.php');
        $authPath = addslashes(__DIR__ . '/../includes/auth.php');

        return <<<PHP
if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', 'test-secret-key-for-phpunit');
}

// Load jwt.php in the global namespace (provides base64url_encode, signJWT, verifyJWT).
require_once '{$jwtPath}';

// Read auth.php source and prepare it for namespace-wrapping.
\$authSource = file_get_contents('{$authPath}');
// Strip the opening <?php tag.
\$authSource = preg_replace('/^<\\?php\\s*/i', '', \$authSource);
// Remove the require_once for jwt.php — already loaded above.
\$authSource = preg_replace('/require_once\\s+[^;]+jwt\\.php[^;]*;\\s*/i', '', \$authSource);

// Build the namespaced code block.
// Defining header() and setcookie() in AuthTestNS means that unqualified
// calls to those functions from within the same namespace resolve here first.
\$namespacedCode = 'namespace AuthTestNS;' . PHP_EOL
    . 'function header(string \$h, bool \$r = true, int \$c = 0): void { echo \$h . "\\n"; }' . PHP_EOL
    . 'function setcookie(string \$n, string \$v = "", array|int \$e = 0, string \$p = "", string \$d = "", bool \$s = false, bool \$i = false): bool { return true; }' . PHP_EOL
    . \$authSource;

eval(\$namespacedCode);

// Set up the cookie / session state for this test case.
{$cookieSetup}

// Call the function under test (namespaced).
{$callCode}
PHP;
    }

    /**
     * Convert a PHP associative array to a PHP array literal string
     * suitable for embedding in a code snippet.
     */
    private function phpArrayLiteral(array $arr): string
    {
        $parts = [];
        foreach ($arr as $k => $v) {
            $parts[] = var_export($k, true) . ' => ' . var_export($v, true);
        }
        return '[' . implode(', ', $parts) . ']';
    }

    // -----------------------------------------------------------------------
    // Test 1: requireAuth redirects to index.php when cookie is missing
    // -----------------------------------------------------------------------

    /**
     * When no civiclens_token cookie is present, requireAuth() must redirect
     * to /index.php.
     *
     * Requirement 2.2
     */
    public function testRequireAuthRedirectsWhenCookieMissing(): void
    {
        $cookieSetup = '$_COOKIE = [];';
        $callCode    = '\AuthTestNS\requireAuth();';

        $output = $this->runPhpSnippet(
            $this->buildSnippet($cookieSetup, $callCode)
        );

        $this->assertStringContainsString(
            'Location: /index.php',
            $output,
            'requireAuth() must redirect to /index.php when the cookie is missing'
        );
    }

    // -----------------------------------------------------------------------
    // Test 2: requireAuth redirects to index.php when token is expired
    // -----------------------------------------------------------------------

    /**
     * When the civiclens_token cookie contains an expired JWT, requireAuth()
     * must redirect to /index.php.
     *
     * Requirement 2.3
     */
    public function testRequireAuthRedirectsWhenTokenIsExpired(): void
    {
        $expiredPayload = $this->phpArrayLiteral([
            'id'    => 1,
            'email' => 'user@example.com',
            'role'  => 'user',
            'iat'   => time() - 7200,
            'exp'   => time() - 3600,   // expired 1 hour ago
        ]);

        // Build an expired token using signJWT() (already loaded in global ns).
        $cookieSetup = <<<PHP
\$expiredToken = signJWT({$expiredPayload});
\$_COOKIE['civiclens_token'] = \$expiredToken;
PHP;

        $callCode = '\AuthTestNS\requireAuth();';

        $output = $this->runPhpSnippet(
            $this->buildSnippet($cookieSetup, $callCode)
        );

        $this->assertStringContainsString(
            'Location: /index.php',
            $output,
            'requireAuth() must redirect to /index.php when the token is expired'
        );
    }

    // -----------------------------------------------------------------------
    // Test 3: requireAdmin redirects to dashboard.php when user is not admin
    // -----------------------------------------------------------------------

    /**
     * When the authenticated user's role is not 'admin', requireAdmin() must
     * redirect to /dashboard.php.
     *
     * Requirement 2.4, 2.5
     */
    public function testRequireAdminRedirectsNonAdminToDashboard(): void
    {
        $userPayload = $this->phpArrayLiteral([
            'id'    => 2,
            'email' => 'regular@example.com',
            'role'  => 'user',           // not admin
            'iat'   => time(),
            'exp'   => time() + 3600,
        ]);

        // Build a valid token for a non-admin user.
        $cookieSetup = <<<PHP
\$userToken = signJWT({$userPayload});
\$_COOKIE['civiclens_token'] = \$userToken;
PHP;

        $callCode = '\AuthTestNS\requireAdmin();';

        $output = $this->runPhpSnippet(
            $this->buildSnippet($cookieSetup, $callCode)
        );

        $this->assertStringContainsString(
            'Location: /dashboard.php',
            $output,
            'requireAdmin() must redirect to /dashboard.php when the user role is not admin'
        );
    }
}
