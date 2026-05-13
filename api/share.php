<?php
/**
 * Share Card API — api/share.php
 *
 * Handles POST requests to create a shared card record.
 * Verifies JWT and CSRF token, generates a UUID v4, inserts into shared_cards,
 * and returns the shareable URL.
 *
 * Requirements: 9.1, 9.2, 9.3, 9.4, 13.1, 13.6, 13.7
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
// Task 16.1 — Only accept POST requests
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

// -------------------------------------------------------------------------
// Task 16.1 — JWT authentication guard (Requirements 2.7, 2.8, 13.10)
// -------------------------------------------------------------------------
$token   = $_COOKIE['civiclens_token'] ?? null;
$payload = verifyJWT($token);

if ($payload === false) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = (int) ($payload['id'] ?? 0);
if ($userId === 0) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// -------------------------------------------------------------------------
// Task 16.1 — CSRF token validation (Requirements 13.6, 13.7)
// -------------------------------------------------------------------------
$csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!validateCsrfToken($csrfHeader)) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

// -------------------------------------------------------------------------
// Task 16.1 — Parse and validate request body
// -------------------------------------------------------------------------
$body = json_decode(file_get_contents('php://input'), true);

if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid request body']);
    exit;
}

$agency           = trim((string) ($body['agency']           ?? ''));
$program          = trim((string) ($body['program']          ?? ''));
$fiscalYear       = trim((string) ($body['fiscal_year']      ?? ''));
$amount           = isset($body['amount']) ? (float) $body['amount'] : null;
$expenditureClass = trim((string) ($body['expenditure_class'] ?? ''));

if ($agency === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Agency is required']);
    exit;
}

// -------------------------------------------------------------------------
// Task 16.1 — Generate UUID v4 (Requirements 9.2)
// -------------------------------------------------------------------------
$uuid = sprintf(
    '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
    // 32 bits for "time_low"
    hexdec(bin2hex(random_bytes(2))),
    hexdec(bin2hex(random_bytes(2))),
    // 16 bits for "time_mid"
    hexdec(bin2hex(random_bytes(2))),
    // 16 bits for "time_hi_and_version" — version 4
    (hexdec(bin2hex(random_bytes(2))) & 0x0fff) | 0x4000,
    // 16 bits for "clk_seq_hi_res" — variant bits 10
    (hexdec(bin2hex(random_bytes(2))) & 0x3fff) | 0x8000,
    // 48 bits for "node"
    hexdec(bin2hex(random_bytes(2))),
    hexdec(bin2hex(random_bytes(2))),
    hexdec(bin2hex(random_bytes(2)))
);

// -------------------------------------------------------------------------
// Task 16.1, 16.2 — Insert into shared_cards using parameterized PDO queries
// -------------------------------------------------------------------------
try {
    $db   = getDb();
    $stmt = $db->prepare(
        'INSERT INTO shared_cards (id, user_id, agency, program, fiscal_year, amount, expenditure_class, view_count, created_at)
         VALUES (:id, :user_id, :agency, :program, :fiscal_year, :amount, :expenditure_class, 0, NOW())'
    );
    $stmt->execute([
        ':id'               => $uuid,
        ':user_id'          => $userId,
        ':agency'           => $agency,
        ':program'          => $program,
        ':fiscal_year'      => $fiscalYear,
        ':amount'           => $amount,
        ':expenditure_class' => $expenditureClass,
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
    exit;
}

// -------------------------------------------------------------------------
// Task 16.1 — Build and return the shareable URL
// -------------------------------------------------------------------------
$host        = $_SERVER['HTTP_HOST'] ?? 'localhost';
$shareableUrl = "https://{$host}/share.php?id={$uuid}";

http_response_code(201);
echo json_encode([
    'url' => $shareableUrl,
    'id'  => $uuid,
]);
