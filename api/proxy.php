<?php
/**
 * Data Proxy — api/proxy.php
 *
 * Server-side proxy that fetches, caches, and serves CKAN budget data.
 * Requires a valid JWT cookie for all requests.
 *
 * Requirements: 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 6.7, 6.8, 6.9, 6.10, 13.10
 */

// First two executable statements as required by the spec
session_start();
require_once '../.env.php';

require_once __DIR__ . '/../includes/jwt.php';
require_once __DIR__ . '/../includes/db.php';

// All responses from this endpoint are JSON
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// -------------------------------------------------------------------------
// Task 10.1 — JWT authentication guard (Requirements 6.1, 6.2, 2.7, 2.8)
// -------------------------------------------------------------------------

// Read the civiclens_token cookie and verify it
$token   = $_COOKIE['civiclens_token'] ?? null;
$payload = verifyJWT($token);

if ($payload === false) {
    // Missing, expired, or invalid token → HTTP 401 (Requirement 6.2, 2.8)
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// $payload is now available for subsequent tasks (10.2–10.8)
// It contains: id, email, role, iat, exp

// -------------------------------------------------------------------------
// Task 10.2 — Source parameter validation (Requirements 6.3, 6.4, 6.5)
// -------------------------------------------------------------------------

// Read the ?source= query parameter
$sourceParam = $_GET['source'] ?? null;

// Query the data_sources table for all active slugs using a parameterized query
$slug = null;

// Hardcoded fallback slugs in case DB is unavailable
$fallbackSlugs = [
    'national-expenditure-program',
    'general-appropriations-act',
    'budget-execution-documents',
    'saob',
    'allotment-release-orders',
];

if ($sourceParam !== null && $sourceParam !== '') {
    try {
        $db   = getDb();
        $stmt = $db->prepare(
            'SELECT slug FROM data_sources WHERE slug = :slug AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([':slug' => $sourceParam]);
        $row = $stmt->fetch();

        if ($row !== false) {
            $slug = $row['slug'];
        }
    } catch (RuntimeException $e) {
        // DB connection failed — fall back to hardcoded slug list
        if (in_array($sourceParam, $fallbackSlugs, true)) {
            $slug = $sourceParam;
        }
    } catch (\PDOException $e) {
        // Query error — fall back to hardcoded slug list
        if (in_array($sourceParam, $fallbackSlugs, true)) {
            $slug = $sourceParam;
        }
    }
}

// If the source parameter is missing, empty, or not found in active slugs → HTTP 400
if ($slug === null) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid or inactive data source']);
    exit;
}

// $slug is now a validated, active slug available for tasks 10.3–10.8

// -------------------------------------------------------------------------
// Task 10.3 — Cache freshness check (Requirements 6.3, 6.4, 13.10)
// -------------------------------------------------------------------------

// Build the cache file path; stored in $cacheFile for use by tasks 10.4–10.8
$cacheFile = __DIR__ . '/../cache/' . $slug . '.json';

/**
 * Determine whether a cache file is fresh (written within the past 6 hours).
 *
 * Freshness is determined by the `fetched_at` field inside the JSON file
 * (not the file's mtime), so that the check is immune to file-system
 * timestamp manipulation.
 *
 * @param  string $path  Absolute path to the cache JSON file.
 * @return bool          true if the file exists and fetched_at < 6 hours ago.
 */
function isCacheFresh(string $path): bool
{
    if (!file_exists($path)) {
        return false;
    }

    $raw = file_get_contents($path);
    if ($raw === false) {
        return false;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['fetched_at'])) {
        return false;
    }

    // Parse the ISO 8601 timestamp stored in the cache file
    $fetchedAt = strtotime($data['fetched_at']);
    if ($fetchedAt === false) {
        return false;
    }

    // Cache is fresh if elapsed time is strictly less than 6 hours (21600 s)
    return (time() - $fetchedAt) < 21600;
}

if (isCacheFresh($cacheFile)) {
    // Fresh cache hit — return records with X-Cache: HIT header
    $raw  = file_get_contents($cacheFile);
    $data = json_decode($raw, true);

    header('X-Cache: HIT');
    echo json_encode([
        'data'      => $data['records'],
        'stale'     => false,
        'cached_at' => null,
        'source'    => $slug,
    ]);
    exit;
}

// Cache is missing or stale — fall through to CKAN fetch (tasks 10.4–10.8)

// -------------------------------------------------------------------------
// Task 10.4 — Fetch CKAN package metadata and extract CSV resource URL
//             (Requirements 6.5, 6.6, 13.10)
// -------------------------------------------------------------------------

// Build the CKAN package_show URL for this slug
$ckanMetaUrl = 'https://data.gov.ph/api/3/action/package_show?id=' . $slug;

// Stream context: 30-second timeout, follow redirects
$streamCtx = stream_context_create([
    'http' => [
        'timeout'         => 30,
        'follow_location' => 1,
    ],
]);

// Attempt to fetch the CKAN metadata
$fetchFailed = false;
$csvUrl      = null;

$metaRaw = @file_get_contents($ckanMetaUrl, false, $streamCtx);

if ($metaRaw === false) {
    // Network-level failure (DNS, timeout, connection refused, etc.)
    $fetchFailed = true;
} else {
    $metaJson = json_decode($metaRaw, true);

    if (!is_array($metaJson) || ($metaJson['success'] ?? false) !== true) {
        // CKAN returned a non-success response or unparseable JSON
        $fetchFailed = true;
    } else {
        // Walk the resources array looking for the first CSV resource
        $resources = $metaJson['result']['resources'] ?? [];
        foreach ($resources as $resource) {
            $format = $resource['format'] ?? '';
            if (strcasecmp($format, 'CSV') === 0) {
                $csvUrl = $resource['url'] ?? null;
                break;
            }
        }

        if ($csvUrl === null) {
            // Metadata fetched successfully but no CSV resource exists
            http_response_code(503);
            echo json_encode(['error' => 'No data source available for slug']);
            exit;
        }
    }
}

// $fetchFailed — true when the CKAN metadata fetch failed (network or non-success JSON)
// $csvUrl      — the URL of the first CSV resource (null only when $fetchFailed is true)
// Both variables are available for tasks 10.5–10.8

// -------------------------------------------------------------------------
// Task 10.5 — Fetch CSV, parse into records, write cache, return X-Cache: MISS
//             (Requirements 6.7, 6.8, 13.10)
// -------------------------------------------------------------------------

if ($fetchFailed === false && $csvUrl !== null) {
    // Fetch the CSV file using the same stream context (30-second timeout)
    $csvRaw = @file_get_contents($csvUrl, false, $streamCtx);

    if ($csvRaw === false) {
        // CSV fetch failed — fall through to stale/503 handling in tasks 10.6–10.7
        $fetchFailed = true;
    } else {
        // Parse the CSV using PHP's built-in str_getcsv()
        // Split into lines, treating both \r\n and \n as line endings
        $lines = preg_split('/\r?\n/', trim($csvRaw));

        $records = [];

        if (!empty($lines)) {
            // First line is the header row; normalize to lowercase with underscores
            $rawHeaders = str_getcsv(array_shift($lines));
            $headers = array_map(function (string $h): string {
                // Trim whitespace, lowercase, replace spaces/hyphens with underscores
                return preg_replace('/[\s\-]+/', '_', strtolower(trim($h)));
            }, $rawHeaders);

            // Map normalized header names to the canonical record field names
            // Handles common variations in CKAN CSV column naming
            $fieldMap = [
                'agency'              => 'agency',
                'department'          => 'agency',
                'program'             => 'program',
                'program_name'        => 'program',
                'fiscal_year'         => 'fiscal_year',
                'year'                => 'fiscal_year',
                'appropriation'       => 'appropriation',
                'total_appropriation' => 'appropriation',
                'obligations'         => 'obligations',
                'total_obligations'   => 'obligations',
                'disbursements'       => 'disbursements',
                'total_disbursements' => 'disbursements',
                'unobligated_balance' => 'unobligated_balance',
                'balance'             => 'unobligated_balance',
                'expenditure_class'   => 'expenditure_class',
                'object_class'        => 'expenditure_class',
                'sector'              => 'sector',
            ];

            // Numeric fields that should be cast to float
            $numericFields = ['appropriation', 'obligations', 'disbursements', 'unobligated_balance'];

            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue; // skip blank lines
                }

                $values = str_getcsv($line);

                // Build an associative array keyed by normalized header
                $row = [];
                foreach ($headers as $i => $normalizedHeader) {
                    $row[$normalizedHeader] = $values[$i] ?? '';
                }

                // Map to canonical record fields
                $record = [
                    'agency'              => '',
                    'program'             => '',
                    'fiscal_year'         => '',
                    'appropriation'       => 0.0,
                    'obligations'         => 0.0,
                    'disbursements'       => 0.0,
                    'unobligated_balance' => 0.0,
                    'expenditure_class'   => '',
                    'sector'              => '',
                ];

                foreach ($row as $colName => $value) {
                    if (isset($fieldMap[$colName])) {
                        $canonicalField = $fieldMap[$colName];
                        if (in_array($canonicalField, $numericFields, true)) {
                            // Strip commas and cast to float
                            $record[$canonicalField] = (float) str_replace(',', '', $value);
                        } else {
                            $record[$canonicalField] = $value;
                        }
                    }
                }

                $records[] = $record;
            }
        }

        // Write the parsed records to the cache file as JSON
        $cachePayload = json_encode([
            'fetched_at' => date('c'),
            'records'    => $records,
        ]);

        // Write failure is non-fatal — we still return the records
        @file_put_contents($cacheFile, $cachePayload, LOCK_EX);

        // -------------------------------------------------------------------------
        // Task 10.8 — Update data_sources on successful fetch (Requirement 13.10)
        // -------------------------------------------------------------------------
        try {
            $db   = getDb();
            $stmt = $db->prepare(
                'UPDATE data_sources SET last_fetched = NOW(), last_status = :status WHERE slug = :slug'
            );
            $stmt->execute([':status' => 'ok', ':slug' => $slug]);
        } catch (\Exception $e) {
            // DB update failure must not prevent the response from being sent
        }

        // Return the records with X-Cache: MISS
        header('X-Cache: MISS');
        echo json_encode([
            'data'      => $records,
            'stale'     => false,
            'cached_at' => null,
            'source'    => $slug,
        ]);
        exit;
    }
}

// -------------------------------------------------------------------------
// Task 10.8 — Update data_sources on failed fetch (Requirement 13.10)
// -------------------------------------------------------------------------
try {
    $db   = getDb();
    $stmt = $db->prepare(
        'UPDATE data_sources SET last_fetched = NOW(), last_status = :status WHERE slug = :slug'
    );
    $stmt->execute([':status' => 'failed', ':slug' => $slug]);
} catch (\Exception $e) {
    // DB update failure must not prevent the response from being sent
}

// -------------------------------------------------------------------------
// Task 10.6 — Stale cache fallback (Requirements 6.9)
// -------------------------------------------------------------------------
if (file_exists($cacheFile)) {
    $raw  = @file_get_contents($cacheFile);
    $data = json_decode($raw, true);

    if (is_array($data) && isset($data['records']) && isset($data['fetched_at'])) {
        header('X-Cache: STALE');
        echo json_encode([
            'data'      => $data['records'],
            'stale'     => true,
            'cached_at' => $data['fetched_at'],
            'source'    => $slug,
        ]);
        exit;
    }
}

// -------------------------------------------------------------------------
// Task 10.7 — No cache at all: return HTTP 503 (Requirement 6.10)
// -------------------------------------------------------------------------
http_response_code(503);
echo json_encode(['error' => 'Data unavailable']);
