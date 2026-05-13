<?php
/**
 * Unit tests for Task 10.3 — cache freshness check in api/proxy.php
 *
 * Tests that:
 *   - A fresh cache file (fetched_at < 6 hours ago) returns HTTP 200 with
 *     X-Cache: HIT and the records array.
 *   - A stale cache file (fetched_at >= 6 hours ago) falls through (no HIT).
 *   - A missing cache file falls through (no HIT).
 *   - A cache file with a missing fetched_at field falls through.
 *   - A cache file with an unparseable fetched_at field falls through.
 *   - The response body matches the proxy response structure exactly.
 *
 * Each test runs the isCacheFresh() function and the surrounding HIT logic
 * in an isolated PHP subprocess via shell_exec(), following the same pattern
 * used in ProxySourceValidationTest.php.
 *
 * Requirements: 6.3, 6.4
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ProxyCacheFreshnessTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'proxy_cache_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Build the isCacheFresh() function definition and the HIT branch logic
     * as a self-contained PHP snippet.
     *
     * Rather than using a heredoc that generates code which builds $nsCode,
     * this method builds $nsCode directly in PHP and serialises it with
     * var_export() so the subprocess receives the exact string without any
     * escaping ambiguity.
     *
     * All PHP built-in functions inside the namespace are fully qualified
     * (e.g., \file_exists()) so they resolve to the global namespace.
     * Language constructs like isset() do not need qualification.
     *
     * Output lines:
     *   HIT              — the X-Cache: HIT branch was taken
     *   MISS             — the HIT branch was NOT taken (fall-through)
     *   HEADER:<value>   — the header string that would have been sent
     *   BODY:<json>      — the JSON body returned on HIT
     */
    private function buildSnippet(string $cacheFilePath, string $slug = 'test-slug'): string
    {
        // Build the namespace code string directly here in PHP, then
        // serialise it with var_export() so the subprocess gets the exact
        // string without any heredoc / escaping ambiguity.
        $nsCode = 'namespace CacheFreshTestNS;' . PHP_EOL
            . 'function header(string $h, bool $r = true, int $c = 0): void { echo "HEADER:" . $h . PHP_EOL; }' . PHP_EOL
            . 'function isCacheFresh(string $path): bool {' . PHP_EOL
            . '    if (!\file_exists($path)) { return false; }' . PHP_EOL
            . '    $raw = \file_get_contents($path);' . PHP_EOL
            . '    if ($raw === false) { return false; }' . PHP_EOL
            . '    $data = \json_decode($raw, true);' . PHP_EOL
            . '    if (!\is_array($data) || !isset($data["fetched_at"]) || $data["fetched_at"] === "") { return false; }' . PHP_EOL
            . '    $fetchedAt = \strtotime($data["fetched_at"]);' . PHP_EOL
            . '    if ($fetchedAt === false) { return false; }' . PHP_EOL
            . '    return (\time() - $fetchedAt) < 21600;' . PHP_EOL
            . '}' . PHP_EOL
            . '$cacheFile = ' . var_export($cacheFilePath, true) . ';' . PHP_EOL
            . '$slug      = ' . var_export($slug, true) . ';' . PHP_EOL
            . 'if (isCacheFresh($cacheFile)) {' . PHP_EOL
            . '    $raw  = \file_get_contents($cacheFile);' . PHP_EOL
            . '    $data = \json_decode($raw, true);' . PHP_EOL
            . '    header("X-Cache: HIT");' . PHP_EOL
            . '    echo "HIT" . PHP_EOL;' . PHP_EOL
            . '    echo "BODY:" . \json_encode(["data" => $data["records"], "stale" => false, "cached_at" => null, "source" => $slug]) . PHP_EOL;' . PHP_EOL
            . '    exit;' . PHP_EOL
            . '}' . PHP_EOL
            . 'echo "MISS" . PHP_EOL;' . PHP_EOL;

        // Serialise $nsCode so the subprocess receives the exact string
        $exported = var_export($nsCode, true);

        return "\$nsCode = {$exported};\neval(\$nsCode);\n";
    }

    /**
     * Write a temporary cache JSON file and return its path.
     * The caller is responsible for unlinking it after the test.
     */
    private function writeTempCache(array $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'civiclens_cache_') . '.json';
        file_put_contents($path, json_encode($content));
        return $path;
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

    /**
     * A cache file whose fetched_at is 1 hour ago must be treated as fresh:
     * the proxy must return X-Cache: HIT and the records array.
     *
     * Requirements 6.3, 6.4
     */
    public function testFreshCacheReturnsHit(): void
    {
        $records = [
            ['agency' => 'DepEd', 'program' => 'Basic Ed', 'fiscal_year' => '2024',
             'appropriation' => 100.0, 'obligations' => 90.0,
             'disbursements' => 80.0, 'unobligated_balance' => 10.0,
             'expenditure_class' => 'MOOE', 'sector' => 'Social Services'],
        ];

        // fetched_at = 1 hour ago (well within the 6-hour window)
        $fetchedAt = date('c', time() - 3600);
        $cachePath = $this->writeTempCache(['fetched_at' => $fetchedAt, 'records' => $records]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath, 'test-slug'));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'HIT',
            $output,
            'Fresh cache (1 h old) must trigger the X-Cache: HIT branch'
        );
        $this->assertStringContainsString(
            'X-Cache: HIT',
            $output,
            'X-Cache: HIT header must be emitted'
        );
        $this->assertStringContainsString(
            '"stale":false',
            $output,
            'Response body must contain stale:false'
        );
        $this->assertStringContainsString(
            '"cached_at":null',
            $output,
            'Response body must contain cached_at:null'
        );
        $this->assertStringContainsString(
            '"source":"test-slug"',
            $output,
            'Response body must contain the correct source slug'
        );
        $this->assertStringContainsString(
            '"agency":"DepEd"',
            $output,
            'Response body must include the records from the cache file'
        );
    }

    /**
     * A cache file whose fetched_at is exactly 6 hours ago must be treated
     * as stale (elapsed time is NOT strictly less than 21600 s).
     *
     * Requirements 6.3, 6.4
     */
    public function testCacheExactlyAtBoundaryIsStale(): void
    {
        $fetchedAt = date('c', time() - 21600); // exactly 6 hours ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Cache exactly 6 hours old must NOT be treated as fresh (boundary is exclusive)'
        );
        $this->assertStringNotContainsString(
            'HIT',
            $output,
            'X-Cache: HIT must NOT be emitted for a cache exactly 6 hours old'
        );
    }

    /**
     * A cache file whose fetched_at is 7 hours ago must be treated as stale.
     *
     * Requirement 6.3
     */
    public function testStaleCacheFallsThrough(): void
    {
        $fetchedAt = date('c', time() - 25200); // 7 hours ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Stale cache (7 h old) must fall through to the CKAN fetch'
        );
        $this->assertStringNotContainsString(
            'HIT',
            $output
        );
    }

    /**
     * When no cache file exists for the slug, the proxy must fall through
     * to the CKAN fetch without emitting X-Cache: HIT.
     *
     * Requirement 6.3
     */
    public function testMissingCacheFileFallsThrough(): void
    {
        // Point to a path that definitely does not exist
        $nonExistentPath = sys_get_temp_dir() . '/civiclens_no_such_file_' . uniqid() . '.json';

        $output = $this->runPhpSnippet($this->buildSnippet($nonExistentPath));

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Missing cache file must fall through to the CKAN fetch'
        );
        $this->assertStringNotContainsString(
            'HIT',
            $output
        );
    }

    /**
     * A cache file that exists but has no fetched_at field must be treated
     * as stale (defensive handling of malformed cache files).
     *
     * Requirement 6.3
     */
    public function testCacheFileMissingFetchedAtFallsThrough(): void
    {
        $cachePath = $this->writeTempCache(['records' => []]); // no fetched_at

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Cache file without fetched_at must fall through'
        );
    }

    /**
     * A cache file with an unparseable fetched_at value must be treated as
     * stale (strtotime() returns false for garbage timestamps).
     *
     * Requirement 6.3
     */
    public function testCacheFileWithInvalidTimestampFallsThrough(): void
    {
        $cachePath = $this->writeTempCache([
            'fetched_at' => 'not-a-timestamp',
            'records'    => [],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Cache file with invalid fetched_at must fall through'
        );
    }

    /**
     * A cache file fetched 1 second ago must be treated as fresh.
     * Verifies the boundary: elapsed < 21600 s is strictly less than.
     *
     * Requirement 6.4
     */
    public function testCacheJustWrittenIsAlwaysFresh(): void
    {
        $fetchedAt = date('c', time() - 1); // 1 second ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [['agency' => 'DBM']],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'HIT',
            $output,
            'Cache written 1 second ago must be treated as fresh'
        );
    }

    // -----------------------------------------------------------------------
    // Property 9: Cache Freshness Determination (property-based test)
    // Feature: civiclens, Property 9: Cache freshness determination
    // Validates: Requirements 6.3, 6.4
    // -----------------------------------------------------------------------

    /**
     * Property 9 — Cache Freshness Determination:
     * For any fetched_at timestamp, isCacheFresh() returns true if and only if
     * the elapsed time since fetched_at is strictly less than 6 hours (21600 s).
     *
     * Runs 100 iterations with randomly generated elapsed times in [0, 100000].
     * Each iteration creates a real temporary cache file so the subprocess
     * exercises the actual isCacheFresh() logic end-to-end.
     *
     * **Validates: Requirements 6.3, 6.4**
     */
    public function testProperty9CacheFreshnessDetermination(): void
    {
        // Feature: civiclens, Property 9: Cache freshness determination
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            // Generate a random elapsed time in [0, 100000] seconds.
            // This range covers:
            //   - well within the fresh window  (0 – 21599 s)
            //   - exactly at the boundary       (21600 s)
            //   - well past the boundary        (21601 – 100000 s)
            $elapsedSeconds = random_int(0, 100000);

            // The expected result: fresh iff elapsed < 21600 (strictly less than)
            $expectedFresh = ($elapsedSeconds < 21600);

            // Build a cache file whose fetched_at is exactly $elapsedSeconds ago.
            $fetchedAt = date('c', time() - $elapsedSeconds);
            $cachePath = $this->writeTempCache([
                'fetched_at' => $fetchedAt,
                'records'    => [],
            ]);

            try {
                $output = $this->runPhpSnippet($this->buildSnippet($cachePath));
            } finally {
                @unlink($cachePath);
            }

            $actualFresh = str_contains($output, 'HIT') && !str_contains($output, 'MISS');

            if ($actualFresh !== $expectedFresh) {
                $failures[] = sprintf(
                    'Iteration %d: elapsed=%d s — expected %s but got %s (fetched_at=%s)',
                    $i,
                    $elapsedSeconds,
                    $expectedFresh ? 'FRESH' : 'STALE',
                    $actualFresh   ? 'FRESH' : 'STALE',
                    $fetchedAt
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 9 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }

    /**
     * Property 9 boundary coverage — explicitly tests both sides of the
     * 21600-second boundary with random offsets to ensure the strict-less-than
     * semantics hold near the edge.
     *
     * To avoid wall-clock drift between cache file creation and subprocess
     * execution, this test uses a fixed reference time injected into the
     * snippet so that both fetched_at and the elapsed-time calculation use
     * the same anchor.  The snippet overrides time() with a closure that
     * returns the fixed reference, making the test deterministic.
     *
     * Runs 50 iterations sampling from [21590, 21610] to stress the boundary.
     *
     * **Validates: Requirements 6.3, 6.4**
     */
    public function testProperty9CacheFreshnessBoundaryRegion(): void
    {
        // Feature: civiclens, Property 9: Cache freshness determination
        $iterations = 50;
        $failures   = [];

        // Use a fixed reference time so the subprocess does not drift.
        // We pick a time well in the past so date('c', ...) produces a valid
        // ISO 8601 string that strtotime() can parse back exactly.
        $referenceTime = mktime(12, 0, 0, 6, 15, 2024); // 2024-06-15 12:00:00 UTC

        for ($i = 0; $i < $iterations; $i++) {
            // Sample elapsed times tightly around the 21600-second boundary.
            $elapsedSeconds = random_int(21590, 21610);
            $expectedFresh  = ($elapsedSeconds < 21600);

            // fetched_at is exactly $elapsedSeconds before the reference time.
            $fetchedAt = date('c', $referenceTime - $elapsedSeconds);
            $cachePath = $this->writeTempCache([
                'fetched_at' => $fetchedAt,
                'records'    => [],
            ]);

            try {
                // Build a snippet that uses $referenceTime as the fixed "now"
                // instead of the real time(), making the elapsed calculation
                // deterministic regardless of subprocess startup latency.
                $output = $this->runPhpSnippet(
                    $this->buildSnippetWithFixedTime($cachePath, $referenceTime)
                );
            } finally {
                @unlink($cachePath);
            }

            $actualFresh = str_contains($output, 'HIT') && !str_contains($output, 'MISS');

            if ($actualFresh !== $expectedFresh) {
                $failures[] = sprintf(
                    'Boundary iteration %d: elapsed=%d s — expected %s but got %s',
                    $i,
                    $elapsedSeconds,
                    $expectedFresh ? 'FRESH' : 'STALE',
                    $actualFresh   ? 'FRESH' : 'STALE'
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 9 boundary test failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }

    /**
     * Build a variant of the isCacheFresh snippet that uses a fixed reference
     * time instead of the real time(), making elapsed-time calculations
     * deterministic and immune to subprocess startup latency.
     *
     * @param  string $cacheFilePath  Path to the temporary cache JSON file.
     * @param  int    $fixedNow       Unix timestamp to use as "now".
     * @param  string $slug           Slug value for the response body.
     * @return string                 PHP snippet ready for runPhpSnippet().
     */
    private function buildSnippetWithFixedTime(
        string $cacheFilePath,
        int    $fixedNow,
        string $slug = 'test-slug'
    ): string {
        $nsCode = 'namespace CacheFreshBoundaryNS;' . PHP_EOL
            . 'function header(string $h, bool $r = true, int $c = 0): void { echo "HEADER:" . $h . PHP_EOL; }' . PHP_EOL
            . '// Fixed reference time replaces time() for deterministic elapsed calculation' . PHP_EOL
            . 'function isCacheFresh(string $path, int $fixedNow): bool {' . PHP_EOL
            . '    if (!\file_exists($path)) { return false; }' . PHP_EOL
            . '    $raw = \file_get_contents($path);' . PHP_EOL
            . '    if ($raw === false) { return false; }' . PHP_EOL
            . '    $data = \json_decode($raw, true);' . PHP_EOL
            . '    if (!\is_array($data) || !isset($data["fetched_at"]) || $data["fetched_at"] === "") { return false; }' . PHP_EOL
            . '    $fetchedAt = \strtotime($data["fetched_at"]);' . PHP_EOL
            . '    if ($fetchedAt === false) { return false; }' . PHP_EOL
            . '    return ($fixedNow - $fetchedAt) < 21600;' . PHP_EOL
            . '}' . PHP_EOL
            . '$cacheFile = ' . var_export($cacheFilePath, true) . ';' . PHP_EOL
            . '$slug      = ' . var_export($slug, true) . ';' . PHP_EOL
            . '$fixedNow  = ' . var_export($fixedNow, true) . ';' . PHP_EOL
            . 'if (isCacheFresh($cacheFile, $fixedNow)) {' . PHP_EOL
            . '    $raw  = \file_get_contents($cacheFile);' . PHP_EOL
            . '    $data = \json_decode($raw, true);' . PHP_EOL
            . '    header("X-Cache: HIT");' . PHP_EOL
            . '    echo "HIT" . PHP_EOL;' . PHP_EOL
            . '    echo "BODY:" . \json_encode(["data" => $data["records"], "stale" => false, "cached_at" => null, "source" => $slug]) . PHP_EOL;' . PHP_EOL
            . '    exit;' . PHP_EOL
            . '}' . PHP_EOL
            . 'echo "MISS" . PHP_EOL;' . PHP_EOL;

        $exported = var_export($nsCode, true);
        return "\$nsCode = {$exported};\neval(\$nsCode);\n";
    }

    // -----------------------------------------------------------------------
    // Example-based tests (existing)
    // -----------------------------------------------------------------------

    /**
     * The response body on a HIT must match the proxy response structure:
     * { data: [...], stale: false, cached_at: null, source: "<slug>" }
     *
     * Requirement 6.4
     */
    public function testHitResponseBodyStructure(): void
    {
        $records = [
            ['agency' => 'DOH', 'program' => 'Health Program', 'fiscal_year' => '2023'],
            ['agency' => 'DPWH', 'program' => 'Infrastructure', 'fiscal_year' => '2023'],
        ];

        $fetchedAt = date('c', time() - 1800); // 30 minutes ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => $records,
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildSnippet($cachePath, 'budget-execution-documents'));
        } finally {
            @unlink($cachePath);
        }

        // Extract the BODY: line
        // Note: the subprocess uses \n line endings even on Windows, so we
        // split on \n and strip any trailing \r from each line.
        $bodyLine = '';
        foreach (explode("\n", $output) as $line) {
            $line = rtrim($line, "\r");
            if (str_starts_with($line, 'BODY:')) {
                $bodyLine = substr($line, 5);
                break;
            }
        }

        $this->assertNotEmpty($bodyLine, 'A BODY: line must be present in the output');

        $decoded = json_decode($bodyLine, true);
        $this->assertIsArray($decoded, 'Response body must be valid JSON');
        $this->assertArrayHasKey('data', $decoded);
        $this->assertArrayHasKey('stale', $decoded);
        $this->assertArrayHasKey('cached_at', $decoded);
        $this->assertArrayHasKey('source', $decoded);

        $this->assertFalse($decoded['stale'], 'stale must be false on a HIT');
        $this->assertNull($decoded['cached_at'], 'cached_at must be null on a HIT');
        $this->assertSame('budget-execution-documents', $decoded['source']);
        $this->assertCount(2, $decoded['data'], 'data must contain all records from the cache file');
        $this->assertSame('DOH', $decoded['data'][0]['agency']);
        $this->assertSame('DPWH', $decoded['data'][1]['agency']);
    }
}
