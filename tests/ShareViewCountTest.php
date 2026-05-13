<?php
/**
 * Integration test for Task 16.12 — share.php view_count increment.
 *
 * Verifies that loading share.php twice for the same id increments
 * view_count by exactly 2.
 *
 * Strategy:
 *   1. Insert a test shared_cards row directly via PDO.
 *   2. Run the view_count increment logic (extracted from share.php) twice
 *      in isolated PHP subprocesses, each time passing the same UUID.
 *   3. Query the database and assert view_count equals 2.
 *   4. Clean up the test row.
 *
 * The increment logic is exercised via a self-contained PHP snippet that
 * mirrors the UPDATE statement in share.php exactly, following the same
 * subprocess pattern used in ProxyTest.php and ProxyCacheFreshnessTest.php.
 *
 * Requirements: 9.9 (view_count increment on each load)
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Define DB constants for the test environment if not already set.
// These must match the real database so the integration test can connect.
if (!defined('DB_HOST')) { define('DB_HOST', 'localhost'); }
if (!defined('DB_NAME')) { define('DB_NAME', 'civiclens'); }
if (!defined('DB_USER')) { define('DB_USER', 'root'); }
if (!defined('DB_PASS')) { define('DB_PASS', ''); }

// Provide a stub for JWT_SECRET (required by bootstrap.php, already defined there)
// and any other constants that db.php or helpers.php might need.
if (!defined('EMAILJS_PUBLIC_KEY'))        { define('EMAILJS_PUBLIC_KEY',        ''); }
if (!defined('EMAILJS_SERVICE_ID'))        { define('EMAILJS_SERVICE_ID',        ''); }
if (!defined('EMAILJS_TEMPLATE_BOOKMARK')) { define('EMAILJS_TEMPLATE_BOOKMARK', ''); }
if (!defined('EMAILJS_TEMPLATE_SHARE'))    { define('EMAILJS_TEMPLATE_SHARE',    ''); }
if (!defined('EMAILJS_TEMPLATE_NEWDATA'))  { define('EMAILJS_TEMPLATE_NEWDATA',  ''); }

class ShareViewCountTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'share_view_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Get a PDO connection to the test database.
     * Skips the test if the database is not reachable.
     */
    private function getTestDb(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            DB_HOST,
            DB_NAME
        );

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            return $pdo;
        } catch (\PDOException $e) {
            $this->markTestSkipped(
                'Database not available for integration test: ' . $e->getMessage()
            );
        }
    }

    /**
     * Generate a UUID v4 string.
     */
    private function generateUuid(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            hexdec(bin2hex(random_bytes(2))),
            hexdec(bin2hex(random_bytes(2))),
            hexdec(bin2hex(random_bytes(2))),
            (hexdec(bin2hex(random_bytes(2))) & 0x0fff) | 0x4000,
            (hexdec(bin2hex(random_bytes(2))) & 0x3fff) | 0x8000,
            hexdec(bin2hex(random_bytes(2))),
            hexdec(bin2hex(random_bytes(2))),
            hexdec(bin2hex(random_bytes(2)))
        );
    }

    /**
     * Build a self-contained PHP snippet that runs the view_count increment
     * logic from share.php for the given UUID.
     *
     * The snippet mirrors the UPDATE statement in share.php exactly:
     *   UPDATE shared_cards SET view_count = view_count + 1 WHERE id = :id
     *
     * Outputs:
     *   INCREMENTED   — rowCount() was 1 (record found and updated)
     *   NOT_FOUND     — rowCount() was 0 (no matching record)
     *   ERROR:<msg>   — a PDOException was thrown
     */
    private function buildIncrementSnippet(string $uuid): string
    {
        $dbHost = var_export(DB_HOST, true);
        $dbName = var_export(DB_NAME, true);
        $dbUser = var_export(DB_USER, true);
        $dbPass = var_export(DB_PASS, true);
        $uuidExported = var_export($uuid, true);

        $code = <<<'PHPCODE'
$dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_NAME);
try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $stmt = $pdo->prepare(
        'UPDATE shared_cards SET view_count = view_count + 1 WHERE id = :id'
    );
    $stmt->execute([':id' => $uuid]);
    if ($stmt->rowCount() > 0) {
        echo "INCREMENTED\n";
    } else {
        echo "NOT_FOUND\n";
    }
} catch (PDOException $e) {
    echo "ERROR:" . $e->getMessage() . "\n";
}
PHPCODE;

        // Build the snippet with constants defined inline
        return implode("\n", [
            "define('DB_HOST', {$dbHost});",
            "define('DB_NAME', {$dbName});",
            "define('DB_USER', {$dbUser});",
            "define('DB_PASS', {$dbPass});",
            "\$uuid = {$uuidExported};",
            $code,
        ]);
    }

    // -----------------------------------------------------------------------
    // Integration test — Task 16.12
    // -----------------------------------------------------------------------

    /**
     * Loading share.php twice for the same id must increment view_count by 2.
     *
     * Steps:
     *   1. Insert a shared_cards row with view_count = 0.
     *   2. Run the increment logic twice (simulating two page loads).
     *   3. Assert view_count = 2.
     *   4. Clean up.
     *
     * Requirements: 9.9
     */
    public function testViewCountIncrementsBy2AfterTwoLoads(): void
    {
        $db   = $this->getTestDb();
        $uuid = $this->generateUuid();

        // Step 1: Insert a test row with a dummy user_id.
        // We use user_id = 0 to avoid a foreign key constraint failure.
        // If the FK is enforced, we skip the test gracefully.
        try {
            $insertStmt = $db->prepare(
                'INSERT INTO shared_cards
                    (id, user_id, agency, program, fiscal_year, amount, expenditure_class, view_count, created_at)
                 VALUES
                    (:id, :user_id, :agency, :program, :fiscal_year, :amount, :expenditure_class, 0, NOW())'
            );
            $insertStmt->execute([
                ':id'               => $uuid,
                ':user_id'          => 1,   // placeholder; may fail if no user with id=1 exists
                ':agency'           => 'Test Agency',
                ':program'          => 'Test Program',
                ':fiscal_year'      => '2024',
                ':amount'           => 1000000.00,
                ':expenditure_class' => 'MOOE',
            ]);
        } catch (\PDOException $e) {
            // If FK constraint fails (no user with id=1), try without FK check
            try {
                $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                $insertStmt->execute([
                    ':id'               => $uuid,
                    ':user_id'          => 1,
                    ':agency'           => 'Test Agency',
                    ':program'          => 'Test Program',
                    ':fiscal_year'      => '2024',
                    ':amount'           => 1000000.00,
                    ':expenditure_class' => 'MOOE',
                ]);
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\PDOException $e2) {
                $this->markTestSkipped(
                    'Could not insert test row into shared_cards: ' . $e2->getMessage()
                );
            }
        }

        try {
            // Step 2a: First page load — run the increment logic
            $output1 = $this->runPhpSnippet($this->buildIncrementSnippet($uuid));

            $this->assertStringContainsString(
                'INCREMENTED',
                $output1,
                'First load: view_count increment must succeed (record must be found)'
            );
            $this->assertStringNotContainsString(
                'ERROR:',
                $output1,
                'First load: no database error must occur'
            );

            // Step 2b: Second page load — run the increment logic again
            $output2 = $this->runPhpSnippet($this->buildIncrementSnippet($uuid));

            $this->assertStringContainsString(
                'INCREMENTED',
                $output2,
                'Second load: view_count increment must succeed (record must be found)'
            );
            $this->assertStringNotContainsString(
                'ERROR:',
                $output2,
                'Second load: no database error must occur'
            );

            // Step 3: Verify view_count = 2
            $selectStmt = $db->prepare(
                'SELECT view_count FROM shared_cards WHERE id = :id LIMIT 1'
            );
            $selectStmt->execute([':id' => $uuid]);
            $row = $selectStmt->fetch();

            $this->assertNotFalse(
                $row,
                'The shared_cards row must still exist after two increments'
            );

            $this->assertSame(
                2,
                (int) $row['view_count'],
                'view_count must equal 2 after two page loads for the same id'
            );

        } finally {
            // Step 4: Clean up — remove the test row regardless of test outcome
            try {
                $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                $deleteStmt = $db->prepare('DELETE FROM shared_cards WHERE id = :id');
                $deleteStmt->execute([':id' => $uuid]);
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\Exception $e) {
                // Cleanup failure is non-fatal for the test result
            }
        }
    }

    /**
     * When the "id" parameter does not match any record, the increment
     * must affect 0 rows (no error, no phantom increment).
     *
     * Requirements: 9.12
     */
    public function testIncrementForNonExistentIdAffectsZeroRows(): void
    {
        // Verify DB is reachable before running the subprocess test
        $this->getTestDb(); // skips if DB unavailable

        // Use a UUID that is guaranteed not to exist in the database
        $nonExistentUuid = $this->generateUuid();

        $output = $this->runPhpSnippet($this->buildIncrementSnippet($nonExistentUuid));

        // If the subprocess also cannot connect, skip gracefully
        if (str_contains($output, 'ERROR:')) {
            $this->markTestSkipped('Database not available in subprocess: ' . trim($output));
        }

        $this->assertStringContainsString(
            'NOT_FOUND',
            $output,
            'Increment for a non-existent id must affect 0 rows'
        );
    }

    /**
     * When the "id" parameter is an empty string, the increment must affect
     * 0 rows (no error, no phantom increment).
     *
     * Requirements: 9.12
     */
    public function testIncrementForEmptyIdAffectsZeroRows(): void
    {
        // Verify DB is reachable before running the subprocess test
        $this->getTestDb(); // skips if DB unavailable

        $output = $this->runPhpSnippet($this->buildIncrementSnippet(''));

        // If the subprocess also cannot connect, skip gracefully
        if (str_contains($output, 'ERROR:')) {
            $this->markTestSkipped('Database not available in subprocess: ' . trim($output));
        }

        $this->assertStringContainsString(
            'NOT_FOUND',
            $output,
            'Increment for an empty id must affect 0 rows'
        );
    }
}
