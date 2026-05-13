<?php
/**
 * Bookmarks API — api/bookmarks.php
 *
 * Handles GET (list), POST (create), PUT (update annotation), DELETE (delete)
 * for the authenticated user's bookmarks.
 *
 * Requirements: 7.1, 7.2, 7.3, 7.7, 7.8, 7.9, 7.12, 13.1, 13.4, 13.11
 */

// Task 15.12: session_start() and require_once as first executable statements
session_start();
require_once '../.env.php';

require_once __DIR__ . '/../includes/jwt.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

// All responses are JSON
header('Content-Type: application/json; charset=utf-8');

// -------------------------------------------------------------------------
// Task 15.12 — JWT authentication guard (Requirements 2.7, 2.8, 13.10)
// -------------------------------------------------------------------------

$token   = $_COOKIE['civiclens_token'] ?? null;
$payload = verifyJWT($token);

if ($payload === false) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$userId = (int) ($payload['id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// -------------------------------------------------------------------------
// Task 15.11 — CSRF validation on POST, PUT, DELETE (Requirements 13.6, 13.7)
// -------------------------------------------------------------------------

if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfHeader)) {
        http_response_code(403);
        echo json_encode(['error' => 'CSRF token mismatch']);
        exit;
    }
}

// -------------------------------------------------------------------------
// Route to the appropriate handler
// -------------------------------------------------------------------------

switch ($method) {
    case 'GET':
        handleGet($userId);
        break;
    case 'POST':
        handlePost($userId);
        break;
    case 'PUT':
        handlePut($userId);
        break;
    case 'DELETE':
        handleDelete($userId);
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}

// -------------------------------------------------------------------------
// GET — list user bookmarks
// -------------------------------------------------------------------------

/**
 * Return all bookmarks for the authenticated user, ordered newest first.
 *
 * @param int $userId
 */
function handleGet(int $userId): void
{
    try {
        $db   = getDb();
        // Task 15.10: parameterized PDO query
        $stmt = $db->prepare(
            'SELECT id, agency, program, fiscal_year, amount, expenditure_class, annotation, created_at
             FROM bookmarks
             WHERE user_id = :user_id
             ORDER BY created_at DESC'
        );
        $stmt->execute([':user_id' => $userId]);
        $bookmarks = $stmt->fetchAll();

        echo json_encode(['bookmarks' => $bookmarks]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to retrieve bookmarks']);
    }
}

// -------------------------------------------------------------------------
// POST — create a new bookmark
// -------------------------------------------------------------------------

/**
 * Create a bookmark for the authenticated user.
 * Enforces rate limit: max 30 bookmarks per 60-minute rolling window.
 *
 * @param int $userId
 */
function handlePost(int $userId): void
{
    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request body']);
        return;
    }

    try {
        $db = getDb();

        // Task 15.8 — Rate limit check (Requirement 7.3, 13.11)
        // Count bookmarks created by this user in the past 60 minutes
        $rateStmt = $db->prepare(
            'SELECT COUNT(*) AS cnt
             FROM bookmarks
             WHERE user_id = :user_id
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 MINUTE)'
        );
        $rateStmt->execute([':user_id' => $userId]);
        $rateRow = $rateStmt->fetch();
        $count   = (int) ($rateRow['cnt'] ?? 0);

        if ($count >= 30) {
            http_response_code(429);
            echo json_encode(['error' => 'Rate limit reached. You may create at most 30 bookmarks per hour.']);
            return;
        }

        // Task 15.9 — Sanitize annotation text (Requirements 7.12, 13.4)
        $annotation = isset($body['annotation']) ? sanitizeHtml((string) $body['annotation']) : '';

        // Task 15.10 — Parameterized insert
        $insertStmt = $db->prepare(
            'INSERT INTO bookmarks (user_id, agency, program, fiscal_year, amount, expenditure_class, annotation)
             VALUES (:user_id, :agency, :program, :fiscal_year, :amount, :expenditure_class, :annotation)'
        );
        $insertStmt->execute([
            ':user_id'          => $userId,
            ':agency'           => sanitizeHtml((string) ($body['agency'] ?? '')),
            ':program'          => sanitizeHtml((string) ($body['program'] ?? '')),
            ':fiscal_year'      => sanitizeHtml((string) ($body['fiscal_year'] ?? '')),
            ':amount'           => isset($body['amount']) ? (float) $body['amount'] : null,
            ':expenditure_class'=> sanitizeHtml((string) ($body['expenditure_class'] ?? '')),
            ':annotation'       => $annotation,
        ]);

        $newId = (int) $db->lastInsertId();

        // Fetch the newly created bookmark to return it
        $fetchStmt = $db->prepare(
            'SELECT id, agency, program, fiscal_year, amount, expenditure_class, annotation, created_at
             FROM bookmarks WHERE id = :id'
        );
        $fetchStmt->execute([':id' => $newId]);
        $bookmark = $fetchStmt->fetch();

        http_response_code(201);
        echo json_encode(['bookmark' => $bookmark]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create bookmark']);
    }
}

// -------------------------------------------------------------------------
// PUT — update annotation
// -------------------------------------------------------------------------

/**
 * Update the annotation text for a bookmark owned by the authenticated user.
 *
 * @param int $userId
 */
function handlePut(int $userId): void
{
    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body) || empty($body['id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing bookmark id']);
        return;
    }

    $bookmarkId = (int) $body['id'];

    // Task 15.9 — Sanitize annotation text (Requirements 7.12, 13.4)
    $annotation = isset($body['annotation']) ? sanitizeHtml((string) $body['annotation']) : '';

    try {
        $db = getDb();

        // Task 15.10 — Parameterized update; also verifies ownership
        $stmt = $db->prepare(
            'UPDATE bookmarks
             SET annotation = :annotation
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':annotation' => $annotation,
            ':id'         => $bookmarkId,
            ':user_id'    => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Bookmark not found or not owned by user']);
            return;
        }

        echo json_encode(['success' => true, 'annotation' => $annotation]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update annotation']);
    }
}

// -------------------------------------------------------------------------
// DELETE — delete a bookmark
// -------------------------------------------------------------------------

/**
 * Delete a bookmark owned by the authenticated user.
 *
 * @param int $userId
 */
function handleDelete(int $userId): void
{
    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body) || empty($body['id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing bookmark id']);
        return;
    }

    $bookmarkId = (int) $body['id'];

    try {
        $db = getDb();

        // Task 15.10 — Parameterized delete; also verifies ownership
        $stmt = $db->prepare(
            'DELETE FROM bookmarks WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':id'      => $bookmarkId,
            ':user_id' => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Bookmark not found or not owned by user']);
            return;
        }

        echo json_encode(['success' => true]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to delete bookmark']);
    }
}
