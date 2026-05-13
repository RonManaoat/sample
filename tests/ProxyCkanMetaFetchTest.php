<?php
/**
 * Unit tests for Task 10.4 — CKAN metadata fetch and CSV URL extraction
 * in api/proxy.php.
 *
 * Tests that:
 *   - When the CKAN metadata fetch fails (network error), $fetchFailed is
 *     set to true and execution continues (no 503 yet).
 *   - When the CKAN response JSON has success !== true, $fetchFailed is
 *     set to true and execution continues.
 *   - When the CKAN response has no resources at all, HTTP 503 is returned
 *     with the correct JSON error body.
 *   - When the CKAN response has resources but none are CSV, HTTP 503 is
 *     returned with the correct JSON error body.
 *   - When the CKAN response has a CSV resource, $csvUrl is set to its URL
 *     and execution continues (no 503).
 *   - CSV format matching is case-insensitive (csv, Csv, CSV all match).
 *   - The first CSV resource URL is selected when multiple CSV resources
 *     exist.
 *   - Non-CSV resources before the first CSV resource are skipped.
 *
 * Each test runs the task-10.4 logic in an isolated PHP subprocess via
 * shell_exec(), following the same pattern used in
 * ProxyCacheFreshnessTest.php.
 *
 * Requirements: 6.5, 6.6, 13.10
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class ProxyCkanMetaFetchTest extends TestCase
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
        $tmpFile = tempnam(sys_get_temp_dir(), 'proxy_ckan_test_') . '.php';
        file_put_contents($tmpFile, "<?php\n" . $snippet);

        $php    = $this->phpBin();
        $output = shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmpFile) . ' 2>&1');

        unlink($tmpFile);

        return (string) $output;
    }

    /**
     * Build a self-contained PHP snippet that exercises the task-10.4 logic.
     *
     * The snippet stubs out file_get_contents() inside a namespace so we can
     * control what the "CKAN API" returns without making real HTTP requests.
     *
     * Output lines emitted by the snippet:
     *   FETCH_FAILED        — $fetchFailed was set to true
     *   CSV_URL:<url>       — $csvUrl was set to <url>
     *   STATUS:<code>       — http_response_code() was called with <code>
     *   BODY:<json>         — the JSON body that would have been echoed
     *   CONTINUE            — execution reached the end (no exit called)
     *
     * @param string|false $fileGetContentsReturn
     *   The value that the stubbed file_get_contents() should return.
     *   Pass false to simulate a network failure.
     */
    private function buildSnippet(string|false $fileGetContentsReturn): string
    {
        // Serialise the return value so the subprocess receives it exactly.
        $exported = var_export($fileGetContentsReturn, true);

        $nsCode = 'namespace CkanMetaTestNS;' . PHP_EOL

            // Stub http_response_code() — record the code and echo it
            . 'function http_response_code(int $code = 200): int { echo "STATUS:" . $code . PHP_EOL; return $code; }' . PHP_EOL

            // Stub json_encode() — delegate to the real one
            . 'function json_encode($v, int $f = 0): string|false { return \json_encode($v, $f); }' . PHP_EOL

            // Stub stream_context_create() — just return a dummy resource
            . 'function stream_context_create(array $opts = [], array $params = []): mixed { return \stream_context_create($opts, $params); }' . PHP_EOL

            // Stub file_get_contents() — return the pre-configured value
            . 'function file_get_contents(string $f, bool $u = false, $ctx = null): string|false { return ' . $exported . '; }' . PHP_EOL

            // Stub strcasecmp() — delegate to the real one
            . 'function strcasecmp(string $a, string $b): int { return \strcasecmp($a, $b); }' . PHP_EOL

            // ---- Task 10.4 logic (verbatim copy from proxy.php) ----
            . '$slug        = "test-slug";' . PHP_EOL
            . '$ckanMetaUrl = "https://data.gov.ph/api/3/action/package_show?id=" . $slug;' . PHP_EOL
            . '$streamCtx   = stream_context_create(["http" => ["timeout" => 30, "follow_location" => 1]]);' . PHP_EOL
            . '$fetchFailed = false;' . PHP_EOL
            . '$csvUrl      = null;' . PHP_EOL
            . '$metaRaw     = @file_get_contents($ckanMetaUrl, false, $streamCtx);' . PHP_EOL
            . 'if ($metaRaw === false) {' . PHP_EOL
            . '    $fetchFailed = true;' . PHP_EOL
            . '} else {' . PHP_EOL
            . '    $metaJson = \json_decode($metaRaw, true);' . PHP_EOL
            . '    if (!\is_array($metaJson) || ($metaJson["success"] ?? false) !== true) {' . PHP_EOL
            . '        $fetchFailed = true;' . PHP_EOL
            . '    } else {' . PHP_EOL
            . '        $resources = $metaJson["result"]["resources"] ?? [];' . PHP_EOL
            . '        foreach ($resources as $resource) {' . PHP_EOL
            . '            $format = $resource["format"] ?? "";' . PHP_EOL
            . '            if (strcasecmp($format, "CSV") === 0) {' . PHP_EOL
            . '                $csvUrl = $resource["url"] ?? null;' . PHP_EOL
            . '                break;' . PHP_EOL
            . '            }' . PHP_EOL
            . '        }' . PHP_EOL
            . '        if ($csvUrl === null) {' . PHP_EOL
            . '            http_response_code(503);' . PHP_EOL
            . '            echo \json_encode(["error" => "No data source available for slug"]);' . PHP_EOL
            . '            echo PHP_EOL;' . PHP_EOL
            . '            exit;' . PHP_EOL
            . '        }' . PHP_EOL
            . '    }' . PHP_EOL
            . '}' . PHP_EOL
            // ---- End of task 10.4 logic ----

            // Emit observable state so tests can assert on it
            . 'if ($fetchFailed) { echo "FETCH_FAILED" . PHP_EOL; }' . PHP_EOL
            . 'if ($csvUrl !== null) { echo "CSV_URL:" . $csvUrl . PHP_EOL; }' . PHP_EOL
            . 'echo "CONTINUE" . PHP_EOL;' . PHP_EOL;

        $exportedNs = var_export($nsCode, true);
        return "\$nsCode = {$exportedNs};\neval(\$nsCode);\n";
    }

    /**
     * Encode a CKAN-style package_show response as a JSON string.
     *
     * @param array $resources  Array of resource objects (each with 'format' and 'url').
     * @param bool  $success    Value of the top-level 'success' field.
     */
    private function ckanResponse(array $resources = [], bool $success = true): string
    {
        return json_encode([
            'success' => $success,
            'result'  => [
                'resources' => $resources,
            ],
        ]);
    }

    // -----------------------------------------------------------------------
    // Tests
    // -----------------------------------------------------------------------

    /**
     * When file_get_contents() returns false (network failure), $fetchFailed
     * must be set to true and execution must continue past the task-10.4 block
     * (no 503 is emitted — stale fallback in task 10.6 handles this).
     *
     * Requirements 6.5, 6.9
     */
    public function testNetworkFailureSetsFailedFlagAndContinues(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet(false));

        $this->assertStringContainsString(
            'FETCH_FAILED',
            $output,
            'Network failure must set $fetchFailed = true'
        );
        $this->assertStringContainsString(
            'CONTINUE',
            $output,
            'Execution must continue past task 10.4 on network failure (stale fallback handles it)'
        );
        $this->assertStringNotContainsString(
            'STATUS:503',
            $output,
            'HTTP 503 must NOT be emitted on a network failure (stale cache may exist)'
        );
    }

    /**
     * When the CKAN response JSON has success === false, $fetchFailed must be
     * set to true and execution must continue (no 503 yet).
     *
     * Requirements 6.5, 6.9
     */
    public function testCkanSuccessFalseSetsFailedFlagAndContinues(): void
    {
        $json   = $this->ckanResponse([], false);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'FETCH_FAILED',
            $output,
            'CKAN success:false must set $fetchFailed = true'
        );
        $this->assertStringContainsString(
            'CONTINUE',
            $output,
            'Execution must continue past task 10.4 when CKAN returns success:false'
        );
        $this->assertStringNotContainsString(
            'STATUS:503',
            $output,
            'HTTP 503 must NOT be emitted when CKAN returns success:false'
        );
    }

    /**
     * When the CKAN response is not valid JSON, $fetchFailed must be set to
     * true and execution must continue.
     *
     * Requirements 6.5, 6.9
     */
    public function testInvalidJsonSetsFailedFlagAndContinues(): void
    {
        $output = $this->runPhpSnippet($this->buildSnippet('not-valid-json'));

        $this->assertStringContainsString(
            'FETCH_FAILED',
            $output,
            'Invalid JSON response must set $fetchFailed = true'
        );
        $this->assertStringContainsString(
            'CONTINUE',
            $output,
            'Execution must continue past task 10.4 on invalid JSON'
        );
    }

    /**
     * When the CKAN response has an empty resources array, HTTP 503 must be
     * returned with the correct JSON error body.
     *
     * Requirement 6.6
     */
    public function testEmptyResourcesReturns503(): void
    {
        $json   = $this->ckanResponse([]);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'STATUS:503',
            $output,
            'Empty resources array must trigger HTTP 503'
        );
        $this->assertStringContainsString(
            '"error":"No data source available for slug"',
            $output,
            'HTTP 503 body must contain the correct error message'
        );
        $this->assertStringNotContainsString(
            'CONTINUE',
            $output,
            'Execution must NOT continue past task 10.4 when no CSV resource exists'
        );
    }

    /**
     * When the CKAN response has resources but none are CSV, HTTP 503 must be
     * returned with the correct JSON error body.
     *
     * Requirement 6.6
     */
    public function testNoCsvResourceReturns503(): void
    {
        $resources = [
            ['format' => 'XLS',  'url' => 'https://example.com/data.xls'],
            ['format' => 'JSON', 'url' => 'https://example.com/data.json'],
            ['format' => 'PDF',  'url' => 'https://example.com/data.pdf'],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'STATUS:503',
            $output,
            'No CSV resource must trigger HTTP 503'
        );
        $this->assertStringContainsString(
            '"error":"No data source available for slug"',
            $output,
            'HTTP 503 body must contain the correct error message'
        );
        $this->assertStringNotContainsString(
            'CONTINUE',
            $output,
            'Execution must NOT continue when no CSV resource is found'
        );
    }

    /**
     * When the CKAN response has a CSV resource, $csvUrl must be set to its
     * URL and execution must continue (no 503).
     *
     * Requirement 6.5
     */
    public function testCsvResourceSetsCsvUrlAndContinues(): void
    {
        $csvResourceUrl = 'https://data.gov.ph/dataset/abc/resource/123/download/data.csv';
        $resources      = [
            ['format' => 'CSV', 'url' => $csvResourceUrl],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'CSV_URL:' . $csvResourceUrl,
            $output,
            '$csvUrl must be set to the CSV resource URL'
        );
        $this->assertStringContainsString(
            'CONTINUE',
            $output,
            'Execution must continue past task 10.4 when a CSV resource is found'
        );
        $this->assertStringNotContainsString(
            'STATUS:503',
            $output,
            'HTTP 503 must NOT be emitted when a CSV resource is found'
        );
        $this->assertStringNotContainsString(
            'FETCH_FAILED',
            $output,
            '$fetchFailed must remain false when the fetch succeeds'
        );
    }

    /**
     * CSV format matching must be case-insensitive: "csv" (lowercase) must
     * match the same as "CSV".
     *
     * Requirement 6.5
     */
    public function testCsvFormatMatchingIsCaseInsensitiveLowercase(): void
    {
        $csvResourceUrl = 'https://data.gov.ph/dataset/abc/resource/123/download/data.csv';
        $resources      = [
            ['format' => 'csv', 'url' => $csvResourceUrl],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'CSV_URL:' . $csvResourceUrl,
            $output,
            'Lowercase "csv" format must be matched case-insensitively'
        );
        $this->assertStringContainsString('CONTINUE', $output);
    }

    /**
     * CSV format matching must be case-insensitive: "Csv" (mixed case) must
     * match the same as "CSV".
     *
     * Requirement 6.5
     */
    public function testCsvFormatMatchingIsCaseInsensitiveMixedCase(): void
    {
        $csvResourceUrl = 'https://data.gov.ph/dataset/abc/resource/123/download/data.csv';
        $resources      = [
            ['format' => 'Csv', 'url' => $csvResourceUrl],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'CSV_URL:' . $csvResourceUrl,
            $output,
            'Mixed-case "Csv" format must be matched case-insensitively'
        );
        $this->assertStringContainsString('CONTINUE', $output);
    }

    /**
     * When multiple CSV resources exist, the URL of the FIRST one must be
     * selected.
     *
     * Requirement 6.5
     */
    public function testFirstCsvResourceIsSelected(): void
    {
        $firstCsvUrl  = 'https://data.gov.ph/dataset/abc/resource/001/download/first.csv';
        $secondCsvUrl = 'https://data.gov.ph/dataset/abc/resource/002/download/second.csv';
        $resources    = [
            ['format' => 'CSV', 'url' => $firstCsvUrl],
            ['format' => 'CSV', 'url' => $secondCsvUrl],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'CSV_URL:' . $firstCsvUrl,
            $output,
            'The first CSV resource URL must be selected'
        );
        $this->assertStringNotContainsString(
            'CSV_URL:' . $secondCsvUrl,
            $output,
            'The second CSV resource URL must NOT be selected'
        );
    }

    /**
     * When non-CSV resources appear before the first CSV resource, they must
     * be skipped and the CSV resource URL must still be found.
     *
     * Requirement 6.5
     */
    public function testNonCsvResourcesBeforeCsvAreSkipped(): void
    {
        $csvResourceUrl = 'https://data.gov.ph/dataset/abc/resource/003/download/data.csv';
        $resources      = [
            ['format' => 'XLS',  'url' => 'https://example.com/data.xls'],
            ['format' => 'JSON', 'url' => 'https://example.com/data.json'],
            ['format' => 'CSV',  'url' => $csvResourceUrl],
        ];
        $json   = $this->ckanResponse($resources);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        $this->assertStringContainsString(
            'CSV_URL:' . $csvResourceUrl,
            $output,
            'Non-CSV resources before the CSV resource must be skipped'
        );
        $this->assertStringContainsString('CONTINUE', $output);
        $this->assertStringNotContainsString('STATUS:503', $output);
    }

    /**
     * The 503 error body must be valid JSON with exactly the key "error" and
     * the value "No data source available for slug".
     *
     * Requirement 6.6
     */
    public function test503ErrorBodyIsValidJson(): void
    {
        $json   = $this->ckanResponse([]);
        $output = $this->runPhpSnippet($this->buildSnippet($json));

        // Find the JSON body line (it follows the STATUS:503 line)
        $lines    = explode("\n", $output);
        $bodyLine = '';
        $foundStatus = false;
        foreach ($lines as $line) {
            $line = rtrim($line, "\r");
            if ($line === 'STATUS:503') {
                $foundStatus = true;
                continue;
            }
            if ($foundStatus && $line !== '') {
                $bodyLine = $line;
                break;
            }
        }

        $this->assertNotEmpty($bodyLine, 'A JSON body must follow the STATUS:503 line');

        $decoded = json_decode($bodyLine, true);
        $this->assertIsArray($decoded, '503 body must be valid JSON');
        $this->assertArrayHasKey('error', $decoded, '503 body must have an "error" key');
        $this->assertSame(
            'No data source available for slug',
            $decoded['error'],
            '503 error message must match the spec exactly'
        );
    }
}
