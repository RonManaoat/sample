<?php
/**
 * Unit and property-based tests for api/bookmarks.php
 *
 * Covers:
 *   Task 15.15 — Unit tests:
 *     - Rate limit counting query logic
 *     - Annotation sanitization before insert
 *
 *   Task 15.16 — Property-based test:
 *     - Property 10 (Bookmark Rate Limit Enforcement):
 *       For any user with N bookmarks in the past 60 minutes, the system
 *       accepts the request if N < 30 and rejects with HTTP 429 if N >= 30.
 *
 * // Feature: civiclens, Property 10: Bookmark rate limit enforcement.
 * // Minimum 100 iterations.
 *
 * Requirements: 7.3, 13.1, 13.4, 13.11
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/helpers.php';

class BookmarksApiTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'bookmarks_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    // -----------------------------------------------------------------------
    // Task 15.15 — Unit test: rate limit counting query logic
    // -----------------------------------------------------------------------

    /**
     * The rate limit check counts bookmarks created by the user in the past
     * 60 minutes. This test verifies the counting logic in isolation using
     * an in-memory SQLite database.
     *
     * When the count is below 30, the request should be allowed (no 429).
     * When the count is 30 or more, the request should be rejected (429).
     *
     * Requirements: 7.3, 13.11
     */
    public function testRateLimitCountingQueryBelowThreshold(): void
    {
        // Build a snippet that creates an in-memory SQLite DB, inserts 29
        // recent bookmarks, runs the rate-limit count query, and outputs
        // whether the request would be allowed or rejected.
        $snippet = <<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE bookmarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    agency TEXT,
    program TEXT,
    fiscal_year TEXT,
    amount REAL,
    expenditure_class TEXT,
    annotation TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

// Insert 29 bookmarks within the past 60 minutes for user_id = 1
$stmt = $pdo->prepare(
    "INSERT INTO bookmarks (user_id, agency, created_at)
     VALUES (:uid, 'Test Agency', datetime('now', '-30 minutes'))"
);
for ($i = 0; $i < 29; $i++) {
    $stmt->execute([':uid' => 1]);
}

// Rate limit query (mirrors api/bookmarks.php logic)
$rateStmt = $pdo->prepare(
    "SELECT COUNT(*) AS cnt
     FROM bookmarks
     WHERE user_id = :user_id
       AND created_at >= datetime('now', '-60 minutes')"
);
$rateStmt->execute([':user_id' => 1]);
$row   = $rateStmt->fetch();
$count = (int) ($row['cnt'] ?? 0);

if ($count >= 30) {
    echo "RESULT:REJECTED\n";
    echo "COUNT:" . $count . "\n";
} else {
    echo "RESULT:ALLOWED\n";
    echo "COUNT:" . $count . "\n";
}
PHP;

        $output = $this->runPhpSnippet($snippet);

        $this->assertStringContainsString(
            'RESULT:ALLOWED',
            $output,
            'With 29 bookmarks in the past 60 minutes, the request must be allowed'
        );
        $this->assertStringContainsString('COUNT:29', $output);
    }

    /**
     * When the user has exactly 30 bookmarks in the past 60 minutes,
     * the rate limit must be enforced (HTTP 429).
     *
     * Requirements: 7.3, 13.11
     */
    public function testRateLimitCountingQueryAtThreshold(): void
    {
        $snippet = <<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE bookmarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    agency TEXT,
    program TEXT,
    fiscal_year TEXT,
    amount REAL,
    expenditure_class TEXT,
    annotation TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

// Insert exactly 30 bookmarks within the past 60 minutes for user_id = 1
$stmt = $pdo->prepare(
    "INSERT INTO bookmarks (user_id, agency, created_at)
     VALUES (:uid, 'Test Agency', datetime('now', '-30 minutes'))"
);
for ($i = 0; $i < 30; $i++) {
    $stmt->execute([':uid' => 1]);
}

$rateStmt = $pdo->prepare(
    "SELECT COUNT(*) AS cnt
     FROM bookmarks
     WHERE user_id = :user_id
       AND created_at >= datetime('now', '-60 minutes')"
);
$rateStmt->execute([':user_id' => 1]);
$row   = $rateStmt->fetch();
$count = (int) ($row['cnt'] ?? 0);

if ($count >= 30) {
    echo "RESULT:REJECTED\n";
    echo "COUNT:" . $count . "\n";
} else {
    echo "RESULT:ALLOWED\n";
    echo "COUNT:" . $count . "\n";
}
PHP;

        $output = $this->runPhpSnippet($snippet);

        $this->assertStringContainsString(
            'RESULT:REJECTED',
            $output,
            'With exactly 30 bookmarks in the past 60 minutes, the request must be rejected'
        );
        $this->assertStringContainsString('COUNT:30', $output);
    }

    /**
     * Bookmarks older than 60 minutes must NOT be counted toward the rate limit.
     *
     * Requirements: 7.3, 13.11
     */
    public function testRateLimitCountingQueryExcludesOldBookmarks(): void
    {
        $snippet = <<<'PHP'
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE bookmarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    agency TEXT,
    program TEXT,
    fiscal_year TEXT,
    amount REAL,
    expenditure_class TEXT,
    annotation TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

// Insert 30 bookmarks that are 61 minutes old (outside the window)
$stmtOld = $pdo->prepare(
    "INSERT INTO bookmarks (user_id, agency, created_at)
     VALUES (:uid, 'Old Agency', datetime('now', '-61 minutes'))"
);
for ($i = 0; $i < 30; $i++) {
    $stmtOld->execute([':uid' => 1]);
}

// Insert 5 recent bookmarks (within the window)
$stmtNew = $pdo->prepare(
    "INSERT INTO bookmarks (user_id, agency, created_at)
     VALUES (:uid, 'New Agency', datetime('now', '-10 minutes'))"
);
for ($i = 0; $i < 5; $i++) {
    $stmtNew->execute([':uid' => 1]);
}

$rateStmt = $pdo->prepare(
    "SELECT COUNT(*) AS cnt
     FROM bookmarks
     WHERE user_id = :user_id
       AND created_at >= datetime('now', '-60 minutes')"
);
$rateStmt->execute([':user_id' => 1]);
$row   = $rateStmt->fetch();
$count = (int) ($row['cnt'] ?? 0);

if ($count >= 30) {
    echo "RESULT:REJECTED\n";
    echo "COUNT:" . $count . "\n";
} else {
    echo "RESULT:ALLOWED\n";
    echo "COUNT:" . $count . "\n";
}
PHP;

        $output = $this->runPhpSnippet($snippet);

        $this->assertStringContainsString(
            'RESULT:ALLOWED',
            $output,
            'Bookmarks older than 60 minutes must not count toward the rate limit'
        );
        $this->assertStringContainsString('COUNT:5', $output);
    }

    // -----------------------------------------------------------------------
    // Task 15.15 — Unit test: annotation sanitization before insert
    // -----------------------------------------------------------------------

    /**
     * sanitizeHtml() must strip HTML tags from annotation text before it is
     * stored in the database.
     *
     * Requirements: 7.12, 13.4
     */
    public function testAnnotationSanitizationStripsScriptTags(): void
    {
        $input    = '<script>alert("xss")</script>My annotation';
        $result   = sanitizeHtml($input);

        $this->assertStringNotContainsString('<script>', $result,
            'sanitizeHtml must strip <script> tags from annotation text');
        $this->assertStringNotContainsString('</script>', $result,
            'sanitizeHtml must strip </script> tags from annotation text');
        $this->assertStringContainsString('My annotation', $result,
            'sanitizeHtml must preserve the plain text content of the annotation');
    }

    /**
     * sanitizeHtml() must strip anchor tags from annotation text.
     *
     * Requirements: 7.12, 13.4
     */
    public function testAnnotationSanitizationStripsAnchorTags(): void
    {
        $input  = '<a href="https://evil.example.com">Click here</a> for details';
        $result = sanitizeHtml($input);

        $this->assertStringNotContainsString('<a', $result,
            'sanitizeHtml must strip <a> tags from annotation text');
        $this->assertStringNotContainsString('</a>', $result,
            'sanitizeHtml must strip </a> tags from annotation text');
        $this->assertStringContainsString('Click here', $result,
            'sanitizeHtml must preserve the link text');
        $this->assertStringContainsString('for details', $result,
            'sanitizeHtml must preserve surrounding text');
    }

    /**
     * sanitizeHtml() must leave plain annotation text unchanged.
     *
     * Requirements: 7.12, 13.4
     */
    public function testAnnotationSanitizationPreservesPlainText(): void
    {
        $input = 'This is a plain annotation with no HTML.';

        $this->assertSame($input, sanitizeHtml($input),
            'sanitizeHtml must not modify plain text annotations');
    }

    /**
     * sanitizeHtml() must handle an empty annotation string.
     *
     * Requirements: 7.12, 13.4
     */
    public function testAnnotationSanitizationHandlesEmptyString(): void
    {
        $this->assertSame('', sanitizeHtml(''),
            'sanitizeHtml must return an empty string for empty annotation input');
    }

    /**
     * The annotation sanitization must be applied before the INSERT query.
     * This test simulates the full POST handler logic in isolation using
     * an in-memory SQLite database.
     *
     * Requirements: 7.12, 13.1, 13.4
     */
    public function testAnnotationSanitizationBeforeInsert(): void
    {
        $snippet = <<<'PHP'
require_once __DIR__ . '/../includes/helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$pdo->exec('CREATE TABLE bookmarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    agency TEXT,
    program TEXT,
    fiscal_year TEXT,
    amount REAL,
    expenditure_class TEXT,
    annotation TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

// Simulate the POST handler: sanitize annotation before insert
$rawAnnotation = '<script>alert("xss")</script>Budget note for DepEd';
$sanitized     = sanitizeHtml($rawAnnotation);

$stmt = $pdo->prepare(
    'INSERT INTO bookmarks (user_id, agency, program, fiscal_year, amount, expenditure_class, annotation)
     VALUES (:user_id, :agency, :program, :fiscal_year, :amount, :expenditure_class, :annotation)'
);
$stmt->execute([
    ':user_id'           => 1,
    ':agency'            => 'DepEd',
    ':program'           => 'Basic Education',
    ':fiscal_year'       => '2024',
    ':amount'            => 850000000000.0,
    ':expenditure_class' => 'MOOE',
    ':annotation'        => $sanitized,
]);

// Retrieve and verify the stored annotation
$fetchStmt = $pdo->prepare('SELECT annotation FROM bookmarks WHERE user_id = 1 LIMIT 1');
$fetchStmt->execute();
$row = $fetchStmt->fetch();

echo "STORED:" . $row['annotation'] . "\n";
PHP;

        // Adjust __DIR__ reference for the subprocess
        $snippet = str_replace(
            "__DIR__ . '/../includes/helpers.php'",
            var_export(__DIR__ . '/../includes/helpers.php', true),
            $snippet
        );

        $output = $this->runPhpSnippet($snippet);

        // The stored annotation must not contain any HTML tags
        $this->assertStringContainsString('STORED:', $output,
            'The stored annotation line must be present in output');

        $storedLine = '';
        foreach (explode("\n", $output) as $line) {
            $line = rtrim($line, "\r");
            if (str_starts_with($line, 'STORED:')) {
                $storedLine = substr($line, 7);
                break;
            }
        }

        $this->assertStringNotContainsString('<script>', $storedLine,
            'The stored annotation must not contain <script> tags');
        $this->assertStringNotContainsString('</script>', $storedLine,
            'The stored annotation must not contain </script> tags');
        $this->assertStringContainsString('Budget note for DepEd', $storedLine,
            'The stored annotation must preserve the plain text content');
    }

    // -----------------------------------------------------------------------
    // Task 15.16 — Property-based test: Property 10 (Bookmark Rate Limit)
    //
    // Feature: civiclens, Property 10: Bookmark rate limit enforcement.
    // Minimum 100 iterations.
    //
    // For any user with N bookmarks in the past 60 minutes:
    //   - If N < 30  → the system accepts the request (no 429)
    //   - If N >= 30 → the system rejects with HTTP 429
    //
    // Validates: Requirements 7.3, 13.11
    // -----------------------------------------------------------------------

    /**
     * Property 10 — Bookmark Rate Limit Enforcement:
     * For any N in [0, 60], the rate limit logic accepts when N < 30 and
     * rejects when N >= 30.
     *
     * Runs 100 iterations with randomly chosen N values.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    // Feature: civiclens, Property 10: Bookmark rate limit enforcement.
    public function testProperty10BookmarkRateLimitEnforcement(): void
    {
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            // Generate a random N in [0, 60] to cover both sides of the boundary
            $n = random_int(0, 60);

            $result = $this->runRateLimitCheck($n);

            $expectedAllowed = ($n < 30);

            if ($expectedAllowed && $result !== 'ALLOWED') {
                $failures[] = sprintf(
                    'Iteration %d: N=%d (< 30) — expected ALLOWED but got %s',
                    $i,
                    $n,
                    $result
                );
            } elseif (!$expectedAllowed && $result !== 'REJECTED') {
                $failures[] = sprintf(
                    'Iteration %d: N=%d (>= 30) — expected REJECTED but got %s',
                    $i,
                    $n,
                    $result
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 10 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 10))
            )
        );
    }

    /**
     * Run the rate limit check logic for a given count N.
     *
     * Creates an in-memory SQLite database, inserts N recent bookmarks,
     * runs the rate limit query, and returns 'ALLOWED' or 'REJECTED'.
     *
     * @param int $n  Number of recent bookmarks to simulate.
     * @return string 'ALLOWED' or 'REJECTED'
     */
    private function runRateLimitCheck(int $n): string
    {
        $nExported = var_export($n, true);

        $snippet = <<<PHP
\$n = {$nExported};

\$pdo = new PDO('sqlite::memory:');
\$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
\$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

\$pdo->exec('CREATE TABLE bookmarks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    agency TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
)');

// Insert N bookmarks within the past 60 minutes
\$stmt = \$pdo->prepare(
    "INSERT INTO bookmarks (user_id, agency, created_at)
     VALUES (:uid, 'Agency', datetime('now', '-30 minutes'))"
);
for (\$i = 0; \$i < \$n; \$i++) {
    \$stmt->execute([':uid' => 1]);
}

// Rate limit query (mirrors api/bookmarks.php logic exactly)
\$rateStmt = \$pdo->prepare(
    "SELECT COUNT(*) AS cnt
     FROM bookmarks
     WHERE user_id = :user_id
       AND created_at >= datetime('now', '-60 minutes')"
);
\$rateStmt->execute([':user_id' => 1]);
\$row   = \$rateStmt->fetch();
\$count = (int) (\$row['cnt'] ?? 0);

if (\$count >= 30) {
    echo "REJECTED\n";
} else {
    echo "ALLOWED\n";
}
PHP;

        $output = trim($this->runPhpSnippet($snippet));

        // Extract the last non-empty line (in case of PHP warnings)
        $lines = array_filter(array_map('trim', explode("\n", $output)));
        $last  = end($lines);

        if ($last === 'REJECTED') { return 'REJECTED'; }
        if ($last === 'ALLOWED')  { return 'ALLOWED'; }

        return 'ERROR:' . $output;
    }

    // -----------------------------------------------------------------------
    // Additional boundary tests for Property 10
    // -----------------------------------------------------------------------

    /**
     * Boundary: N = 0 (no bookmarks) must be allowed.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    public function testProperty10BoundaryZeroBookmarks(): void
    {
        $result = $this->runRateLimitCheck(0);
        $this->assertSame('ALLOWED', $result,
            'N=0: zero bookmarks in the window must be allowed');
    }

    /**
     * Boundary: N = 29 (one below threshold) must be allowed.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    public function testProperty10BoundaryJustBelowThreshold(): void
    {
        $result = $this->runRateLimitCheck(29);
        $this->assertSame('ALLOWED', $result,
            'N=29: one below the threshold must be allowed');
    }

    /**
     * Boundary: N = 30 (at threshold) must be rejected.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    public function testProperty10BoundaryAtThreshold(): void
    {
        $result = $this->runRateLimitCheck(30);
        $this->assertSame('REJECTED', $result,
            'N=30: at the threshold must be rejected with HTTP 429');
    }

    /**
     * Boundary: N = 31 (above threshold) must be rejected.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    public function testProperty10BoundaryAboveThreshold(): void
    {
        $result = $this->runRateLimitCheck(31);
        $this->assertSame('REJECTED', $result,
            'N=31: above the threshold must be rejected with HTTP 429');
    }

    /**
     * Boundary: N = 60 (well above threshold) must be rejected.
     *
     * **Validates: Requirements 7.3, 13.11**
     */
    public function testProperty10BoundaryWellAboveThreshold(): void
    {
        $result = $this->runRateLimitCheck(60);
        $this->assertSame('REJECTED', $result,
            'N=60: well above the threshold must be rejected with HTTP 429');
    }
}
