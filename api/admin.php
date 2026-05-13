<?php
/**
 * Admin API — api/admin.php
 *
 * Handles admin operations for user and data source management.
 * Methods: GET (list), POST (add source), PUT (toggle active), DELETE (remove source)
 *
 * Requirements: 11.3, 11.4, 11.5, 11.6, 11.7, 11.8, 11.9, 13.1, 13.6, 13.7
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
// JWT authentication guard — verify admin role (Requirements 2.7, 2.8, 11.1, 11.2)
// -------------------------------------------------------------------------
$token   = $_COOKIE['civiclens_token'] ?? null;
$payload = verifyJWT($token);

if ($payload === false) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Verify admin role
if (($payload['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden — admin access required']);
    exit;
}

// -------------------------------------------------------------------------
// Route by HTTP method
// -------------------------------------------------------------------------
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGet();
        break;
    case 'POST':
        handlePost();
        break;
    case 'PUT':
        handlePut();
        break;
    case 'DELETE':
        handleDelete();
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}

// -------------------------------------------------------------------------
// GET — List users and data sources (Requirements 11.3, 11.4, 11.8, 11.9)
// -------------------------------------------------------------------------
function handleGet(): void
{
    try {
        $db = getDb();

        // Fetch all users
        $usersStmt = $db->query('SELECT id, name, email, role, is_active, last_login FROM users ORDER BY name ASC');
        $users = $usersStmt->fetchAll();

        // Fetch all data sources
        $sourcesStmt = $db->query('SELECT id, label, slug, is_active, last_fetched, last_status FROM data_sources ORDER BY label ASC');
        $sources = $sourcesStmt->fetchAll();

        echo json_encode([
            'users'   => $users,
            'sources' => $sources,
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}

// -------------------------------------------------------------------------
// POST — Add a new data source (Requirement 11.5)
// -------------------------------------------------------------------------
function handlePost(): void
{
    // Validate CSRF token (Requirements 13.6, 13.7)
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        return;
    }

    // Read request body
    $input = json_decode(file_get_contents('php://input'), true);
    $label = trim($input['label'] ?? '');
    $slug  = trim($input['slug'] ?? '');

    if ($label === '' || $slug === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Label and slug are required']);
        return;
    }

    try {
        $db = getDb();

        // Check for duplicate slug
        $checkStmt = $db->prepare('SELECT id FROM data_sources WHERE slug = :slug LIMIT 1');
        $checkStmt->execute([':slug' => $slug]);
        if ($checkStmt->fetch()) {
            http_response_code(409);
            echo json_encode(['error' => 'A data source with this slug already exists']);
            return;
        }

        // Insert the new data source using parameterized query (Requirement 13.1)
        $stmt = $db->prepare(
            'INSERT INTO data_sources (label, slug, is_active, last_status) VALUES (:label, :slug, 1, :status)'
        );
        $stmt->execute([
            ':label'  => $label,
            ':slug'   => $slug,
            ':status' => 'never',
        ]);

        $newId = (int) $db->lastInsertId();

        echo json_encode([
            'success' => true,
            'source'  => [
                'id'           => $newId,
                'label'        => $label,
                'slug'         => $slug,
                'is_active'    => 1,
                'last_fetched' => null,
                'last_status'  => 'never',
            ],
        ]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}

// -------------------------------------------------------------------------
// PUT — Toggle user active status or data source active status
// -------------------------------------------------------------------------
function handlePut(): void
{
    // Validate CSRF token (Requirements 13.6, 13.7)
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        return;
    }

    // Read request body
    $input = json_decode(file_get_contents('php://input'), true);
    $type  = $input['type'] ?? '';

    try {
        $db = getDb();

        if ($type === 'user') {
            // Toggle user active status
            $userId   = (int) ($input['id'] ?? 0);
            $isActive = (int) ($input['is_active'] ?? 0);

            if ($userId <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid user ID']);
                return;
            }

            $stmt = $db->prepare('UPDATE users SET is_active = :active WHERE id = :id');
            $stmt->execute([':active' => $isActive, ':id' => $userId]);

            echo json_encode(['success' => true, 'id' => $userId, 'is_active' => $isActive]);

        } elseif ($type === 'source') {
            // Toggle data source active status
            $sourceId = (int) ($input['id'] ?? 0);
            $isActive = (int) ($input['is_active'] ?? 0);

            if ($sourceId <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid source ID']);
                return;
            }

            $stmt = $db->prepare('UPDATE data_sources SET is_active = :active WHERE id = :id');
            $stmt->execute([':active' => $isActive, ':id' => $sourceId]);

            echo json_encode(['success' => true, 'id' => $sourceId, 'is_active' => $isActive]);

        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid type — must be "user" or "source"']);
        }
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}

// -------------------------------------------------------------------------
// DELETE — Remove a data source (Requirement 11.6)
// -------------------------------------------------------------------------
function handleDelete(): void
{
    // Validate CSRF token (Requirements 13.6, 13.7)
    $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!validateCsrfToken($csrfToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid CSRF token']);
        return;
    }

    // Read request body
    $input    = json_decode(file_get_contents('php://input'), true);
    $sourceId = (int) ($input['id'] ?? 0);

    if ($sourceId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid source ID']);
        return;
    }

    try {
        $db = getDb();

        // Delete the data source using parameterized query (Requirement 13.1)
        $stmt = $db->prepare('DELETE FROM data_sources WHERE id = :id');
        $stmt->execute([':id' => $sourceId]);

        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['error' => 'Data source not found']);
            return;
        }

        echo json_encode(['success' => true, 'id' => $sourceId]);
    } catch (\Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}
