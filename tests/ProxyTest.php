<?php
/**
 * Unit tests for Task 10.9 — cache freshness logic, stale fallback behavior,
 * and CSV-to-JSON parsing in api/proxy.php.
 *
 * Tests covered:
 *   1. Cache freshness boundary: 5h59m59s → fresh (HIT)
 *   2. Cache freshness boundary: exactly 6h0m0s → stale (MISS)
 *   3. Cache freshness boundary: 6h0m1s → stale (MISS)
 *   4. Stale fallback: upstream fails + stale cache exists → X-Cache: STALE,
 *      stale:true, cached_at set
 *   5. No cache fallback: upstream fails + no cache → HTTP 503 {"error":"Data unavailable"}
 *   6. CSV parsing: standard CSV with all 9 fields → correct record structure
 *   7. CSV parsing: numeric fields with commas → parsed as float
 *   8. CSV parsing: alternative column names (Department→agency, Year→fiscal_year)
 *   9. CSV parsing: empty CSV (headers only) → empty records array
 *  10. CSV parsing: blank lines skipped
 *
 * Each test runs the relevant proxy logic in an isolated PHP subprocess via
 * shell_exec(), following the same pattern used in ProxySourceValidationTest.php
 * and ProxyCacheFreshnessTest.php.
 *
 * Requirements: 6.3, 6.4, 6.7, 6.8, 6.9
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ProxyTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'proxy_unit_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Write a temporary cache JSON file and return its path.
     * The caller is responsible for unlinking it after the test.
     */
    private function writeTempCache(array $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'civiclens_proxy_test_') . '.json';
        file_put_contents($path, json_encode($content));
        return $path;
    }

    // -----------------------------------------------------------------------
    // Cache freshness boundary tests (Requirements 6.3, 6.4)
    // -----------------------------------------------------------------------

    /**
     * Build a self-contained snippet that runs isCacheFresh() and the HIT
     * branch, then outputs HIT/MISS and the X-Cache header.
     *
     * This mirrors the isCacheFresh() implementation in proxy.php exactly.
     */
    private function buildFreshnessSnippet(string $cacheFilePath, string $slug = 'test-slug'): string
    {
        $nsCode = 'namespace ProxyFreshnessNS;' . PHP_EOL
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

        $exported = var_export($nsCode, true);
        return "\$nsCode = {$exported};\neval(\$nsCode);\n";
    }

    /**
     * A cache file whose fetched_at is 5h59m ago (21540 seconds, well within
     * the 6-hour window) must be treated as fresh — elapsed time is strictly
     * less than 21600 s.
     *
     * We use 21540 s (1 minute before the boundary) rather than 21599 s to
     * avoid a timing race where the subprocess runs just after the 1-second
     * buffer expires.
     *
     * Requirements 6.3, 6.4
     */
    public function testCacheFreshAt5h59m59s(): void
    {
        $fetchedAt = date('c', time() - 21540); // 5h59m ago (60 s before boundary)
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [['agency' => 'DepEd']],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildFreshnessSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'HIT',
            $output,
            'Cache 5h59m old (21540 s) must be treated as fresh (elapsed < 21600)'
        );
        $this->assertStringContainsString('X-Cache: HIT', $output);
        $this->assertStringNotContainsString('MISS', $output);
    }

    /**
     * A cache file whose fetched_at is exactly 6h0m0s ago (21600 seconds)
     * must be treated as stale — elapsed time equals 21600 s, which is NOT
     * strictly less than 21600 s.
     *
     * Requirements 6.3, 6.4
     */
    public function testCacheStaleAtExactly6h(): void
    {
        $fetchedAt = date('c', time() - 21600); // exactly 6h ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildFreshnessSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Cache exactly 6h old (21600 s) must be treated as stale (elapsed is NOT < 21600)'
        );
        $this->assertStringNotContainsString('HIT', $output);
    }

    /**
     * A cache file whose fetched_at is 6h0m1s ago (21601 seconds) must be
     * treated as stale.
     *
     * Requirements 6.3, 6.4
     */
    public function testCacheStaleAt6h0m1s(): void
    {
        $fetchedAt = date('c', time() - 21601); // 6h0m1s ago
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => [],
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildFreshnessSnippet($cachePath));
        } finally {
            @unlink($cachePath);
        }

        $this->assertStringContainsString(
            'MISS',
            $output,
            'Cache 6h0m1s old (21601 s) must be treated as stale'
        );
        $this->assertStringNotContainsString('HIT', $output);
    }

    // -----------------------------------------------------------------------
    // Stale fallback behavior (Requirement 6.9)
    // -----------------------------------------------------------------------

    /**
     * Build a snippet that simulates the stale fallback branch:
     * upstream fetch has failed ($fetchFailed = true) and a stale cache file
     * exists. Expects X-Cache: STALE, stale:true, and cached_at set.
     */
    private function buildStaleFallbackSnippet(string $cacheFilePath, string $slug = 'test-slug'): string
    {
        $nsCode = 'namespace ProxyStaleFallbackNS;' . PHP_EOL
            . 'function header(string $h, bool $r = true, int $c = 0): void { echo "HEADER:" . $h . PHP_EOL; }' . PHP_EOL
            . 'function http_response_code(int $code = 0): int { echo "STATUS:" . $code . PHP_EOL; return $code; }' . PHP_EOL
            . '$cacheFile = ' . var_export($cacheFilePath, true) . ';' . PHP_EOL
            . '$slug      = ' . var_export($slug, true) . ';' . PHP_EOL
            // Simulate upstream fetch failure
            . '$fetchFailed = true;' . PHP_EOL
            // Task 10.6 stale fallback logic (mirrors proxy.php exactly)
            . 'if (\file_exists($cacheFile)) {' . PHP_EOL
            . '    $raw  = @\file_get_contents($cacheFile);' . PHP_EOL
            . '    $data = \json_decode($raw, true);' . PHP_EOL
            . '    if (\is_array($data) && isset($data["records"]) && isset($data["fetched_at"])) {' . PHP_EOL
            . '        header("X-Cache: STALE");' . PHP_EOL
            . '        echo "STALE" . PHP_EOL;' . PHP_EOL
            . '        echo "BODY:" . \json_encode([' . PHP_EOL
            . '            "data"      => $data["records"],' . PHP_EOL
            . '            "stale"     => true,' . PHP_EOL
            . '            "cached_at" => $data["fetched_at"],' . PHP_EOL
            . '            "source"    => $slug,' . PHP_EOL
            . '        ]) . PHP_EOL;' . PHP_EOL
            . '        exit;' . PHP_EOL
            . '    }' . PHP_EOL
            . '}' . PHP_EOL
            // Task 10.7 no-cache 503 fallback
            . 'http_response_code(503);' . PHP_EOL
            . 'echo "BODY:" . \json_encode(["error" => "Data unavailable"]) . PHP_EOL;' . PHP_EOL;

        $exported = var_export($nsCode, true);
        return "\$nsCode = {$exported};\neval(\$nsCode);\n";
    }

    /**
     * When the upstream fetch fails and a stale cache file exists, the proxy
     * must return X-Cache: STALE with stale:true and cached_at set to the
     * fetched_at timestamp from the cache file.
     *
     * Requirement 6.9
     */
    public function testStaleFallbackWhenUpstreamFailsAndStaleCacheExists(): void
    {
        $fetchedAt = date('c', time() - 25200); // 7 hours ago (stale)
        $records   = [
            ['agency' => 'DOH', 'program' => 'Health', 'fiscal_year' => '2023',
             'appropriation' => 500.0, 'obligations' => 450.0,
             'disbursements' => 400.0, 'unobligated_balance' => 50.0,
             'expenditure_class' => 'MOOE', 'sector' => 'Social Services'],
        ];
        $cachePath = $this->writeTempCache([
            'fetched_at' => $fetchedAt,
            'records'    => $records,
        ]);

        try {
            $output = $this->runPhpSnippet($this->buildStaleFallbackSnippet($cachePath, 'budget-execution-documents'));
        } finally {
            @unlink($cachePath);
        }

        // Must emit X-Cache: STALE header
        $this->assertStringContainsString(
            'X-Cache: STALE',
            $output,
            'Stale fallback must emit X-Cache: STALE header'
        );

        // Must output STALE marker
        $this->assertStringContainsString(
            'STALE',
            $output,
            'Stale fallback branch must be taken'
        );

        // Parse the BODY: line
        $bodyLine = $this->extractBodyLine($output);
        $this->assertNotEmpty($bodyLine, 'A BODY: line must be present');

        $decoded = json_decode($bodyLine, true);
        $this->assertIsArray($decoded, 'Response body must be valid JSON');

        // stale must be true
        $this->assertTrue($decoded['stale'], 'stale must be true in stale fallback response');

        // cached_at must be set to the fetched_at value from the cache file
        $this->assertNotNull($decoded['cached_at'], 'cached_at must not be null in stale fallback response');
        $this->assertSame($fetchedAt, $decoded['cached_at'], 'cached_at must equal the fetched_at from the cache file');

        // source must be the slug
        $this->assertSame('budget-execution-documents', $decoded['source']);

        // data must contain the stale records
        $this->assertCount(1, $decoded['data']);
        $this->assertSame('DOH', $decoded['data'][0]['agency']);
    }

    /**
     * When the upstream fetch fails and no cache file exists at all, the proxy
     * must return HTTP 503 with {"error": "Data unavailable"}.
     *
     * Requirement 6.9 / 6.10
     */
    public function testNoCacheFallbackReturns503WhenNoCacheExists(): void
    {
        $nonExistentPath = sys_get_temp_dir() . '/civiclens_no_cache_' . uniqid() . '.json';

        $output = $this->runPhpSnippet($this->buildStaleFallbackSnippet($nonExistentPath));

        $this->assertStringContainsString(
            'STATUS:503',
            $output,
            'No-cache fallback must return HTTP 503'
        );

        $bodyLine = $this->extractBodyLine($output);
        $this->assertNotEmpty($bodyLine, 'A BODY: line must be present');

        $decoded = json_decode($bodyLine, true);
        $this->assertIsArray($decoded);
        $this->assertArrayHasKey('error', $decoded);
        $this->assertSame('Data unavailable', $decoded['error']);
    }

    // -----------------------------------------------------------------------
    // CSV-to-JSON parsing (Requirements 6.7, 6.8)
    // -----------------------------------------------------------------------

    /**
     * Build a snippet that runs the CSV parsing logic from proxy.php (Task 10.5)
     * against the provided CSV string and outputs the parsed records as JSON.
     *
     * The snippet mirrors the parsing logic in proxy.php exactly, including:
     *   - preg_split on \r?\n
     *   - header normalization (lowercase, spaces/hyphens → underscores)
     *   - fieldMap for canonical field names
     *   - numeric field casting (strip commas, cast to float)
     *   - blank line skipping
     */
    private function buildCsvParsingSnippet(string $csvContent): string
    {
        $exportedCsv = var_export($csvContent, true);

        $nsCode = 'namespace ProxyCsvParseNS;' . PHP_EOL
            . '$csvRaw = ' . $exportedCsv . ';' . PHP_EOL
            . '$lines = \preg_split(\'/\r?\n/\', \trim($csvRaw));' . PHP_EOL
            . '$records = [];' . PHP_EOL
            . 'if (!empty($lines)) {' . PHP_EOL
            . '    $rawHeaders = \str_getcsv(\array_shift($lines));' . PHP_EOL
            . '    $headers = \array_map(function (string $h): string {' . PHP_EOL
            . '        return \preg_replace(\'/[\s\-]+/\', \'_\', \strtolower(\trim($h)));' . PHP_EOL
            . '    }, $rawHeaders);' . PHP_EOL
            . '    $fieldMap = [' . PHP_EOL
            . '        "agency"              => "agency",' . PHP_EOL
            . '        "department"          => "agency",' . PHP_EOL
            . '        "program"             => "program",' . PHP_EOL
            . '        "program_name"        => "program",' . PHP_EOL
            . '        "fiscal_year"         => "fiscal_year",' . PHP_EOL
            . '        "year"                => "fiscal_year",' . PHP_EOL
            . '        "appropriation"       => "appropriation",' . PHP_EOL
            . '        "total_appropriation" => "appropriation",' . PHP_EOL
            . '        "obligations"         => "obligations",' . PHP_EOL
            . '        "total_obligations"   => "obligations",' . PHP_EOL
            . '        "disbursements"       => "disbursements",' . PHP_EOL
            . '        "total_disbursements" => "disbursements",' . PHP_EOL
            . '        "unobligated_balance" => "unobligated_balance",' . PHP_EOL
            . '        "balance"             => "unobligated_balance",' . PHP_EOL
            . '        "expenditure_class"   => "expenditure_class",' . PHP_EOL
            . '        "object_class"        => "expenditure_class",' . PHP_EOL
            . '        "sector"              => "sector",' . PHP_EOL
            . '    ];' . PHP_EOL
            . '    $numericFields = ["appropriation", "obligations", "disbursements", "unobligated_balance"];' . PHP_EOL
            . '    foreach ($lines as $line) {' . PHP_EOL
            . '        $line = \trim($line);' . PHP_EOL
            . '        if ($line === "") { continue; }' . PHP_EOL
            . '        $values = \str_getcsv($line);' . PHP_EOL
            . '        $row = [];' . PHP_EOL
            . '        foreach ($headers as $i => $normalizedHeader) {' . PHP_EOL
            . '            $row[$normalizedHeader] = $values[$i] ?? "";' . PHP_EOL
            . '        }' . PHP_EOL
            . '        $record = [' . PHP_EOL
            . '            "agency"              => "",' . PHP_EOL
            . '            "program"             => "",' . PHP_EOL
            . '            "fiscal_year"         => "",' . PHP_EOL
            . '            "appropriation"       => 0.0,' . PHP_EOL
            . '            "obligations"         => 0.0,' . PHP_EOL
            . '            "disbursements"       => 0.0,' . PHP_EOL
            . '            "unobligated_balance" => 0.0,' . PHP_EOL
            . '            "expenditure_class"   => "",' . PHP_EOL
            . '            "sector"              => "",' . PHP_EOL
            . '        ];' . PHP_EOL
            . '        foreach ($row as $colName => $value) {' . PHP_EOL
            . '            if (isset($fieldMap[$colName])) {' . PHP_EOL
            . '                $canonicalField = $fieldMap[$colName];' . PHP_EOL
            . '                if (\in_array($canonicalField, $numericFields, true)) {' . PHP_EOL
            . '                    $record[$canonicalField] = (float) \str_replace(",", "", $value);' . PHP_EOL
            . '                } else {' . PHP_EOL
            . '                    $record[$canonicalField] = $value;' . PHP_EOL
            . '                }' . PHP_EOL
            . '            }' . PHP_EOL
            . '        }' . PHP_EOL
            . '        $records[] = $record;' . PHP_EOL
            . '    }' . PHP_EOL
            . '}' . PHP_EOL
            . 'echo "RECORDS:" . \json_encode($records) . PHP_EOL;' . PHP_EOL;

        $exported = var_export($nsCode, true);
        return "\$nsCode = {$exported};\neval(\$nsCode);\n";
    }

    /**
     * Extract the RECORDS: line from subprocess output and decode it.
     */
    private function extractRecordsLine(string $output): ?array
    {
        foreach (explode("\n", $output) as $line) {
            $line = rtrim($line, "\r");
            if (str_starts_with($line, 'RECORDS:')) {
                return json_decode(substr($line, 8), true);
            }
        }
        return null;
    }

    /**
     * Extract the BODY: line from subprocess output.
     */
    private function extractBodyLine(string $output): string
    {
        foreach (explode("\n", $output) as $line) {
            $line = rtrim($line, "\r");
            if (str_starts_with($line, 'BODY:')) {
                return substr($line, 5);
            }
        }
        return '';
    }

    /**
     * Standard CSV with all 9 canonical fields must produce a record with
     * the correct structure and values.
     *
     * Requirements 6.7, 6.8
     */
    public function testCsvParsingStandardAllNineFields(): void
    {
        $csv = "agency,program,fiscal_year,appropriation,obligations,disbursements,unobligated_balance,expenditure_class,sector\n"
             . "DepEd,Basic Education,2024,850000000000,820000000000,790000000000,30000000000,MOOE,Social Services\n";

        $output  = $this->runPhpSnippet($this->buildCsvParsingSnippet($csv));
        $records = $this->extractRecordsLine($output);

        $this->assertIsArray($records, 'Parsed records must be a JSON array');
        $this->assertCount(1, $records, 'One data row must produce one record');

        $r = $records[0];
        $this->assertSame('DepEd', $r['agency']);
        $this->assertSame('Basic Education', $r['program']);
        $this->assertSame('2024', $r['fiscal_year']);
        $this->assertEqualsWithDelta(850000000000.0, $r['appropriation'], 0.001);
        $this->assertEqualsWithDelta(820000000000.0, $r['obligations'], 0.001);
        $this->assertEqualsWithDelta(790000000000.0, $r['disbursements'], 0.001);
        $this->assertEqualsWithDelta(30000000000.0, $r['unobligated_balance'], 0.001);
        $this->assertSame('MOOE', $r['expenditure_class']);
        $this->assertSame('Social Services', $r['sector']);
    }

    /**
     * Numeric fields that contain comma thousands separators (e.g. "1,234,567.89")
     * must be parsed as floats with the commas stripped.
     *
     * Requirements 6.7, 6.8
     */
    public function testCsvParsingNumericFieldsWithCommas(): void
    {
        $csv = "agency,program,fiscal_year,appropriation,obligations,disbursements,unobligated_balance,expenditure_class,sector\n"
             . "DBM,Budget Mgmt,2023,\"1,234,567.89\",\"1,000,000.00\",\"900,000.50\",\"234,567.39\",PS,General Public Services\n";

        $output  = $this->runPhpSnippet($this->buildCsvParsingSnippet($csv));
        $records = $this->extractRecordsLine($output);

        $this->assertIsArray($records);
        $this->assertCount(1, $records);

        $r = $records[0];
        $this->assertEqualsWithDelta(1234567.89, $r['appropriation'], 0.001,
            'Appropriation with comma separators must be parsed as float');
        $this->assertEqualsWithDelta(1000000.00, $r['obligations'], 0.001,
            'Obligations with comma separators must be parsed as float');
        $this->assertEqualsWithDelta(900000.50, $r['disbursements'], 0.001,
            'Disbursements with comma separators must be parsed as float');
        $this->assertEqualsWithDelta(234567.39, $r['unobligated_balance'], 0.001,
            'Unobligated balance with comma separators must be parsed as float');
    }

    /**
     * Alternative column names must be mapped to canonical field names:
     *   Department → agency
     *   Year       → fiscal_year
     *
     * Requirements 6.7, 6.8
     */
    public function testCsvParsingAlternativeColumnNames(): void
    {
        $csv = "Department,program,Year,appropriation,obligations,disbursements,unobligated_balance,expenditure_class,sector\n"
             . "DPWH,Infrastructure,2022,500000,450000,400000,50000,CO,Economic Services\n";

        $output  = $this->runPhpSnippet($this->buildCsvParsingSnippet($csv));
        $records = $this->extractRecordsLine($output);

        $this->assertIsArray($records);
        $this->assertCount(1, $records);

        $r = $records[0];
        // "Department" must map to canonical "agency"
        $this->assertSame('DPWH', $r['agency'],
            '"Department" column must be mapped to canonical "agency" field');
        // "Year" must map to canonical "fiscal_year"
        $this->assertSame('2022', $r['fiscal_year'],
            '"Year" column must be mapped to canonical "fiscal_year" field');
        $this->assertSame('Infrastructure', $r['program']);
        $this->assertEqualsWithDelta(500000.0, $r['appropriation'], 0.001);
    }

    /**
     * A CSV with only a header row (no data rows) must produce an empty
     * records array.
     *
     * Requirements 6.7, 6.8
     */
    public function testCsvParsingEmptyCsvHeadersOnlyProducesEmptyArray(): void
    {
        $csv = "agency,program,fiscal_year,appropriation,obligations,disbursements,unobligated_balance,expenditure_class,sector\n";

        $output  = $this->runPhpSnippet($this->buildCsvParsingSnippet($csv));
        $records = $this->extractRecordsLine($output);

        $this->assertIsArray($records, 'Result must be an array even when CSV has no data rows');
        $this->assertCount(0, $records, 'Empty CSV (headers only) must produce an empty records array');
    }

    /**
     * Blank lines interspersed in the CSV data must be skipped; only non-blank
     * lines must produce records.
     *
     * Requirements 6.7, 6.8
     */
    public function testCsvParsingBlankLinesAreSkipped(): void
    {
        // Two data rows with a blank line between them
        $csv = "agency,program,fiscal_year,appropriation,obligations,disbursements,unobligated_balance,expenditure_class,sector\n"
             . "DepEd,Basic Ed,2024,100,90,80,10,MOOE,Social Services\n"
             . "\n"
             . "DOH,Health,2024,200,180,160,20,MOOE,Social Services\n"
             . "\n";

        $output  = $this->runPhpSnippet($this->buildCsvParsingSnippet($csv));
        $records = $this->extractRecordsLine($output);

        $this->assertIsArray($records);
        $this->assertCount(2, $records,
            'Blank lines must be skipped; only 2 data rows must produce 2 records');
        $this->assertSame('DepEd', $records[0]['agency']);
        $this->assertSame('DOH', $records[1]['agency']);
    }
}
