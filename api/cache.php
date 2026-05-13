<?php
/**
 * Cache Refresh API — api/cache.php
 *
 * Handles POST requests to force-refresh the cache for a given slug.
 * Verifies JWT (admin role) and CSRF token, then fetches fresh data
 * from the CKAN API and updates the cache file and data_sources table.
 *
 * Requirements: 11.7, 13.6, 13.7
 */

// First two executable statements as required by the spec
session_start();
require_once '../.env.php';

require_once __DIR__ . '/../includes/jwt.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/db.php';

// All responses from this endpoint are JSON
header('Content-Type: application/json; charset=utf-8');

// -------------------------------------------------------------------------
// Only accept POST requests
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// -------------------------------------------------------------------------
// JWT authentication guard — verify admin role
// -------------------------------------------------------------------------
$token   = $_COOKIE['civiclens_token'] ?? null;
$payload = verifyJWT($token);

if ($payload === false) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

if (($payload['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden — admin access required']);
    exit;
}

// -------------------------------------------------------------------------
// CSRF token validation (Requirements 13.6, 13.7)
// -------------------------------------------------------------------------
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

// -------------------------------------------------------------------------
// Read the slug from the request body
// -------------------------------------------------------------------------
$input = json_decode(file_get_contents('php://input'), true);
$slug  = trim($input['slug'] ?? '');

if ($slug === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Slug is required']);
    exit;
}

// Validate the slug exists in data_sources
try {
    $db   = getDb();
    $stmt = $db->prepare('SELECT id, slug FROM data_sources WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    $source = $stmt->fetch();

    if (!$source) {
        http_response_code(404);
        echo json_encode(['error' => 'Data source not found']);
        exit;
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
    exit;
}

// -------------------------------------------------------------------------
// Force-refresh: Fetch from CKAN API (replicates proxy fetch logic)
// -------------------------------------------------------------------------

$cacheFile = __DIR__ . '/../cache/' . $slug . '.json';

// Build the CKAN package_show URL
$ckanMetaUrl = 'https://data.gov.ph/api/3/action/package_show?id=' . $slug;

// Stream context: 30-second timeout, follow redirects
$streamCtx = stream_context_create([
    'http' => [
        'timeout'         => 30,
        'follow_location' => 1,
    ],
]);

// Fetch CKAN metadata
$metaRaw = @file_get_contents($ckanMetaUrl, false, $streamCtx);

if ($metaRaw === false) {
    // Update status to failed
    updateSourceStatus($slug, 'failed');
    http_response_code(502);
    echo json_encode(['error' => 'Failed to fetch CKAN metadata']);
    exit;
}

$metaJson = json_decode($metaRaw, true);

if (!is_array($metaJson) || ($metaJson['success'] ?? false) !== true) {
    updateSourceStatus($slug, 'failed');
    http_response_code(502);
    echo json_encode(['error' => 'CKAN API returned an error']);
    exit;
}

// Find the first CSV resource
$resources = $metaJson['result']['resources'] ?? [];
$csvUrl    = null;

foreach ($resources as $resource) {
    $format = $resource['format'] ?? '';
    if (strcasecmp($format, 'CSV') === 0) {
        $csvUrl = $resource['url'] ?? null;
        break;
    }
}

if ($csvUrl === null) {
    updateSourceStatus($slug, 'failed');
    http_response_code(503);
    echo json_encode(['error' => 'No CSV resource found for this slug']);
    exit;
}

// Fetch the CSV file
$csvRaw = @file_get_contents($csvUrl, false, $streamCtx);

if ($csvRaw === false) {
    updateSourceStatus($slug, 'failed');
    http_response_code(502);
    echo json_encode(['error' => 'Failed to fetch CSV data']);
    exit;
}

// Parse CSV into structured records (same logic as proxy.php)
$lines   = preg_split('/\r?\n/', trim($csvRaw));
$records = [];

if (!empty($lines)) {
    $rawHeaders = str_getcsv(array_shift($lines));
    $headers = array_map(function (string $h): string {
        return preg_replace('/[\s\-]+/', '_', strtolower(trim($h)));
    }, $rawHeaders);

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

    $numericFields = ['appropriation', 'obligations', 'disbursements', 'unobligated_balance'];

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $values = str_getcsv($line);

        $row = [];
        foreach ($headers as $i => $normalizedHeader) {
            $row[$normalizedHeader] = $values[$i] ?? '';
        }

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
                    $record[$canonicalField] = (float) str_replace(',', '', $value);
                } else {
                    $record[$canonicalField] = $value;
                }
            }
        }

        $records[] = $record;
    }
}

// Write to cache file
$cachePayload = json_encode([
    'fetched_at' => date('c'),
    'records'    => $records,
]);

$writeSuccess = @file_put_contents($cacheFile, $cachePayload, LOCK_EX);

// Update data_sources table with success status
updateSourceStatus($slug, 'ok');

echo json_encode([
    'success'      => true,
    'slug'         => $slug,
    'records_count' => count($records),
    'fetched_at'   => date('c'),
]);

// -------------------------------------------------------------------------
// Helper: Update last_fetched and last_status in data_sources
// -------------------------------------------------------------------------
function updateSourceStatus(string $slug, string $status): void
{
    try {
        $db   = getDb();
        $stmt = $db->prepare(
            'UPDATE data_sources SET last_fetched = NOW(), last_status = :status WHERE slug = :slug'
        );
        $stmt->execute([':status' => $status, ':slug' => $slug]);
    } catch (\Exception $e) {
        // DB update failure is non-fatal
    }
}
