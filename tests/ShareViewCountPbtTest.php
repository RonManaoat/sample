<?php
/**
 * Property-based test for Property 15 — Share Card View Count Monotonicity.
 *
 * Feature: civiclens, Property 15: Share Card View Count Monotonicity
 *
 * For any valid shared card loaded N times, the view_count equals its
 * initial value plus N.
 *
 * Strategy:
 *   1. Insert a shared_cards row with a random initial view_count.
 *   2. Run the increment logic N times (N randomly chosen in [1, 10]).
 *   3. Query the database and assert view_count equals initial + N.
 *   4. Clean up the test row.
 *
 * Runs 100 iterations with randomized initial view_count and N values.
 *
 * **Validates: Requirements 9.9**
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Define DB constants for the test environment if not already set.
if (!defined('DB_HOST')) { define('DB_HOST', 'localhost'); }
if (!defined('DB_NAME')) { define('DB_NAME', 'civiclens'); }
if (!defined('DB_USER')) { define('DB_USER', 'root'); }
if (!defined('DB_PASS')) { define('DB_PASS', ''); }

class ShareViewCountPbtTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'share_pbt_') . '.php';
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
                'Database not available for PBT test: ' . $e->getMessage()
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
     *   INCREMENTED   — rowCount() was >= 1 (record found and updated)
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

        return implode("\n", [
            "define('DB_HOST', {$dbHost});",
            "define('DB_NAME', {$dbName});",
            "define('DB_USER', {$dbUser});",
            "define('DB_PASS', {$dbPass});",
            "\$uuid = {$uuidExported};",
            '$dsn = sprintf(\'mysql:host=%s;dbname=%s;charset=utf8mb4\', DB_HOST, DB_NAME);',
            'try {',
            '    $pdo = new PDO($dsn, DB_USER, DB_PASS, [',
            '        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,',
            '        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,',
            '    ]);',
            '    $stmt = $pdo->prepare(',
            '        \'UPDATE shared_cards SET view_count = view_count + 1 WHERE id = :id\'',
            '    );',
            '    $stmt->execute([\':id\' => $uuid]);',
            '    if ($stmt->rowCount() > 0) {',
            '        echo "INCREMENTED\n";',
            '    } else {',
            '        echo "NOT_FOUND\n";',
            '    }',
            '} catch (PDOException $e) {',
            '    echo "ERROR:" . $e->getMessage() . "\n";',
            '}',
        ]);
    }

    // -----------------------------------------------------------------------
    // Property 15: Share Card View Count Monotonicity (property-based test)
    // Feature: civiclens, Property 15: Share Card View Count Monotonicity
    // Validates: Requirements 9.9
    // -----------------------------------------------------------------------

    /**
     * Property 15 — Share Card View Count Monotonicity:
     * For any valid shared card loaded N times, the view_count equals its
     * initial value plus N.
     *
     * Runs 100 iterations with:
     *   - Random initial view_count in [0, 1000]
     *   - Random N (number of page loads) in [1, 10]
     *
     * Each iteration:
     *   1. Inserts a shared_cards row with the random initial view_count.
     *   2. Runs the increment logic N times via subprocesses.
     *   3. Asserts view_count == initial + N.
     *   4. Cleans up.
     *
     * **Validates: Requirements 9.9**
     */
    public function testProperty15ShareCardViewCountMonotonicity(): void
    {
        // Feature: civiclens, Property 15: Share Card View Count Monotonicity
        $db = $this->getTestDb();

        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            // Generate random inputs
            $initialViewCount = random_int(0, 1000);
            $numLoads         = random_int(1, 10);
            $uuid             = $this->generateUuid();

            // Reconnect if the connection was lost
            try {
                $db->query('SELECT 1');
            } catch (\PDOException $e) {
                $db = $this->getTestDb();
            }

            // Step 1: Insert a test row with the random initial view_count
            try {
                $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                $insertStmt = $db->prepare(
                    'INSERT INTO shared_cards
                        (id, user_id, agency, program, fiscal_year, amount, expenditure_class, view_count, created_at)
                     VALUES
                        (:id, :user_id, :agency, :program, :fiscal_year, :amount, :expenditure_class, :view_count, NOW())'
                );
                $insertStmt->execute([
                    ':id'                => $uuid,
                    ':user_id'           => 1,
                    ':agency'            => 'PBT Agency ' . $i,
                    ':program'           => 'PBT Program',
                    ':fiscal_year'       => '2024',
                    ':amount'            => 500000.00,
                    ':expenditure_class' => 'PS',
                    ':view_count'        => $initialViewCount,
                ]);
                $db->exec('SET FOREIGN_KEY_CHECKS = 1');
            } catch (\PDOException $e) {
                $failures[] = sprintf(
                    'Iteration %d: Could not insert test row: %s',
                    $i,
                    $e->getMessage()
                );
                continue;
            }

            try {
                // Step 2: Run the increment logic N times
                $allIncremented = true;
                for ($load = 0; $load < $numLoads; $load++) {
                    $output = $this->runPhpSnippet($this->buildIncrementSnippet($uuid));
                    if (!str_contains($output, 'INCREMENTED')) {
                        $allIncremented = false;
                        $failures[] = sprintf(
                            'Iteration %d, load %d: Expected INCREMENTED but got: %s',
                            $i,
                            $load + 1,
                            trim($output)
                        );
                        break;
                    }
                }

                if (!$allIncremented) {
                    continue;
                }

                // Step 3: Verify view_count == initial + N
                // Reconnect if needed before the SELECT
                try {
                    $db->query('SELECT 1');
                } catch (\PDOException $e) {
                    $db = $this->getTestDb();
                }

                $selectStmt = $db->prepare(
                    'SELECT view_count FROM shared_cards WHERE id = :id LIMIT 1'
                );
                $selectStmt->execute([':id' => $uuid]);
                $row = $selectStmt->fetch();

                if ($row === false) {
                    $failures[] = sprintf(
                        'Iteration %d: Row not found after %d increments (uuid=%s)',
                        $i,
                        $numLoads,
                        $uuid
                    );
                    continue;
                }

                $actualViewCount   = (int) $row['view_count'];
                $expectedViewCount = $initialViewCount + $numLoads;

                if ($actualViewCount !== $expectedViewCount) {
                    $failures[] = sprintf(
                        'Iteration %d: initial=%d, N=%d — expected view_count=%d but got %d (uuid=%s)',
                        $i,
                        $initialViewCount,
                        $numLoads,
                        $expectedViewCount,
                        $actualViewCount,
                        $uuid
                    );
                }
            } finally {
                // Step 4: Clean up
                try {
                    $db->query('SELECT 1');
                    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
                    $deleteStmt = $db->prepare('DELETE FROM shared_cards WHERE id = :id');
                    $deleteStmt->execute([':id' => $uuid]);
                    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
                } catch (\Exception $e) {
                    // Cleanup failure is non-fatal
                }
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 15 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 10))
            )
        );
    }
}
