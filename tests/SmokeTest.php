<?php
/**
 * Smoke Tests for CivicLens
 *
 * Validates critical deployment-level behaviors:
 * - .env.php is not accessible via HTTP (Requirement 13.8)
 * - /cache/ directory is not accessible via HTTP (Requirement 13.9)
 * - 404.php is served for non-existent routes with HTTP 404 (Requirement 15.5)
 * - All five priority CKAN slugs are seeded in data_sources table (Requirement 15.5)
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class SmokeTest extends TestCase
{
    /**
     * Base URL for the CivicLens application on the local Apache server.
     * Uses 127.0.0.1 instead of localhost to avoid IPv6 resolution issues on Windows.
     */
    private const BASE_URL = 'http://127.0.0.1/civiclens';

    /**
     * The five priority CKAN slugs that must be seeded on fresh install.
     */
    private const PRIORITY_SLUGS = [
        'national-expenditure-program',
        'general-appropriations-act',
        'budget-execution-documents',
        'saob',
        'allotment-release-orders',
    ];

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Make an HTTP request and return the status code.
     * Returns null if the server is not reachable.
     */
    private function getHttpStatusCode(string $url): ?int
    {
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY         => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
            curl_close($ch);
            return null;
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $statusCode;
    }

    /**
     * Skip the test if the local Apache server is not reachable.
     */
    private function requireServer(): void
    {
        $status = $this->getHttpStatusCode(self::BASE_URL . '/index.php');
        if ($status === null) {
            $this->markTestSkipped(
                'Local Apache server is not reachable at ' . self::BASE_URL .
                '. Start Apache to run HTTP smoke tests.'
            );
        }
    }

    /**
     * Get a PDO connection to the database using .env.php constants.
     * Skips the test if the database is not configured or reachable.
     */
    private function getDbConnection(): \PDO
    {
        $envPath = __DIR__ . '/../.env.php';
        if (!file_exists($envPath)) {
            $this->markTestSkipped('.env.php not found. Cannot run database smoke test.');
        }

        // Load .env.php constants if DB_HOST is not yet defined.
        // Use include (not require_once) with error suppression to handle
        // constants that may already be defined by the test bootstrap.
        if (!defined('DB_HOST')) {
            @include $envPath;
        }

        if (empty(DB_HOST) || empty(DB_NAME)) {
            $this->markTestSkipped(
                'Database credentials not configured in .env.php. ' .
                'Set DB_HOST, DB_NAME, DB_USER, and DB_PASS to run this test.'
            );
        }

        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $pdo = new \PDO($dsn, DB_USER, DB_PASS, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            return $pdo;
        } catch (\PDOException $e) {
            $this->markTestSkipped(
                'Cannot connect to database: ' . $e->getMessage()
            );
        }
    }

    // -----------------------------------------------------------------------
    // 25.1: .env.php is not accessible via HTTP (returns HTTP 403)
    // Validates: Requirement 13.8
    // -----------------------------------------------------------------------

    public function testEnvPhpReturnsHttp403(): void
    {
        $this->requireServer();

        $status = $this->getHttpStatusCode(self::BASE_URL . '/.env.php');

        $this->assertSame(
            403,
            $status,
            '.env.php must return HTTP 403 Forbidden when accessed via HTTP'
        );
    }

    // -----------------------------------------------------------------------
    // 25.2: /cache/ directory is not accessible via HTTP (returns 403 or 404)
    // Validates: Requirement 13.9
    // -----------------------------------------------------------------------

    public function testCacheDirectoryReturnsHttp403Or404(): void
    {
        $this->requireServer();

        $status = $this->getHttpStatusCode(self::BASE_URL . '/cache/');

        $this->assertContains(
            $status,
            [403, 404],
            '/cache/ directory must return HTTP 403 or 404 when accessed via HTTP, got ' . $status
        );
    }

    public function testCacheFileReturnsHttp403Or404(): void
    {
        $this->requireServer();

        $status = $this->getHttpStatusCode(self::BASE_URL . '/cache/.gitkeep');

        $this->assertContains(
            $status,
            [403, 404],
            '/cache/.gitkeep must return HTTP 403 or 404 when accessed via HTTP, got ' . $status
        );
    }

    // -----------------------------------------------------------------------
    // 25.3: 404.php is served for non-existent routes with HTTP 404 status
    // Validates: Requirement 15.5
    // -----------------------------------------------------------------------

    public function testNonExistentRouteReturnsHttp404(): void
    {
        $this->requireServer();

        $status = $this->getHttpStatusCode(self::BASE_URL . '/this-page-does-not-exist');

        $this->assertSame(
            404,
            $status,
            'Non-existent routes must return HTTP 404 status'
        );
    }

    public function testNonExistentRouteServesCustom404Page(): void
    {
        $this->requireServer();

        $url = self::BASE_URL . '/this-page-does-not-exist-either';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);

        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $this->assertSame(404, $status);
        $this->assertStringContainsString(
            'Page Not Found',
            (string) $body,
            '404.php content should be served for non-existent routes'
        );
    }

    // -----------------------------------------------------------------------
    // 25.4: All five priority CKAN slugs are registered in data_sources table
    // Validates: Requirement 15.5
    // -----------------------------------------------------------------------

    public function testAllPrioritySlugsAreRegisteredInDataSources(): void
    {
        $pdo = $this->getDbConnection();

        $stmt = $pdo->query('SELECT slug FROM data_sources ORDER BY slug');
        $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        foreach (self::PRIORITY_SLUGS as $slug) {
            $this->assertContains(
                $slug,
                $rows,
                "Priority slug '{$slug}' must be registered in the data_sources table"
            );
        }
    }

    public function testDataSourcesTableHasAtLeastFiveEntries(): void
    {
        $pdo = $this->getDbConnection();

        $stmt = $pdo->query('SELECT COUNT(*) FROM data_sources');
        $count = (int) $stmt->fetchColumn();

        $this->assertGreaterThanOrEqual(
            5,
            $count,
            'data_sources table must have at least 5 entries (the priority slugs)'
        );
    }
}
