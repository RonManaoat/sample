<?php
/**
 * Users API — api/users.php
 *
 * Handles GET (return current user preferences) and PUT (update notification
 * preference columns).
 *
 * Requirements: 10.3, 10.4, 13.1, 13.6, 13.7
 */

// Task 17.5: session_start() and require_once as first executable statements
session_start();
require_once '../.env.php';

require_once __DIR__ . '/../includes/jwt.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/db.php';

// All responses are JSON
header('Content-Type: application/json; charset=utf-8');

// -------------------------------------------------------------------------
// JWT authentication guard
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
// CSRF validation on PUT (Requirements 13.6, 13.7)
// -------------------------------------------------------------------------

if ($method === 'PUT') {
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfHeader)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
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
    case 'PUT':
        handlePut($userId);
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}

// -------------------------------------------------------------------------
// GET — return current user preferences
// -------------------------------------------------------------------------

/**
 * Return the authenticated user's notification preferences.
 *
 * @param int $userId
 */
function handleGet(int $userId): void
{
    try {
        $db   = getDb();
        $stmt = $db->prepare(
            'SELECT notify_bookmarks, notify_new_data FROM users WHERE id = :id'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();

        if (!$row) {
            http_response_code(404);
            echo json_encode(['error' => 'User not found']);
            return;
        }

        echo json_encode([
            'notify_bookmarks' => (bool) $row['notify_bookmarks'],
            'notify_new_data'  => (bool) $row['notify_new_data'],
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}

// -------------------------------------------------------------------------
// PUT — update notification preferences
// -------------------------------------------------------------------------

/**
 * Update the notify_bookmarks and notify_new_data columns for the
 * authenticated user.
 *
 * @param int $userId
 */
function handlePut(int $userId): void
{
    $body = json_decode(file_get_contents('php://input'), true);

    if (!is_array($body)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid request body']);
        return;
    }

    // Coerce to boolean integers (0 or 1)
    $notifyBookmarks = !empty($body['notify_bookmarks']) ? 1 : 0;
    $notifyNewData   = !empty($body['notify_new_data']) ? 1 : 0;

    try {
        $db   = getDb();
        $stmt = $db->prepare(
            'UPDATE users
             SET notify_bookmarks = :notify_bookmarks,
                 notify_new_data  = :notify_new_data
             WHERE id = :id'
        );
        $stmt->execute([
            ':notify_bookmarks' => $notifyBookmarks,
            ':notify_new_data'  => $notifyNewData,
            ':id'               => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            // Row may not have changed or user doesn't exist
            // Check if user exists
            $checkStmt = $db->prepare('SELECT id FROM users WHERE id = :id');
            $checkStmt->execute([':id' => $userId]);
            if (!$checkStmt->fetch()) {
                http_response_code(404);
                echo json_encode(['error' => 'User not found']);
                return;
            }
        }

        echo json_encode([
            'success'          => true,
            'notify_bookmarks' => (bool) $notifyBookmarks,
            'notify_new_data'  => (bool) $notifyNewData,
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}
