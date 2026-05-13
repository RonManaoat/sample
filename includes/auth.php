<?php
/**
 * Authentication guards for CivicLens.
 *
 * Provides:
 *   requireAuth(): array   — verifies the civiclens_token cookie and returns the decoded payload
 *   requireAdmin(): array  — calls requireAuth() then enforces role === 'admin'
 *
 * Also makes verifyJWT() available to API endpoints by including jwt.php.
 *
 * Requirements: 2.1, 2.2, 2.3, 2.4, 2.5, 2.7, 2.8, 6.1, 6.2
 */

require_once __DIR__ . '/jwt.php';

/**
 * Verify the civiclens_token cookie and return the decoded JWT payload.
 *
 * Steps:
 *   1. Read the civiclens_token cookie.
 *   2. If the cookie is absent, redirect to index.php immediately (Requirement 2.2).
 *   3. Call verifyJWT() on the cookie value.
 *   4. If verifyJWT() returns false (expired or invalid signature), delete the cookie
 *      by setting it to an expired value and redirect to index.php (Requirement 2.3).
 *   5. On success, return the decoded payload array (Requirement 2.1).
 *
 * This function never returns on failure — it always redirects.
 *
 * @return array Decoded JWT payload containing at minimum: id, email, role, iat, exp.
 */
function requireAuth(): array
{
    // Step 1: Read the cookie
    $token = $_COOKIE['civiclens_token'] ?? null;

    // Step 2: Missing cookie → redirect immediately
    if ($token === null) {
        header('Location: /index.php');
        exit;
    }

    // Step 3: Verify the JWT
    $payload = verifyJWT($token);

    // Step 4: Invalid or expired token → delete cookie and redirect
    if ($payload === false) {
        // Delete the cookie by setting its expiry to the past
        setcookie(
            'civiclens_token',
            '',
            [
                'expires'  => time() - 3600,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Strict',
                'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            ]
        );

        header('Location: /index.php');
        exit;
    }

    // Step 5: Return the decoded payload
    return $payload;
}

/**
 * Verify authentication and enforce admin role.
 *
 * Steps:
 *   1. Call requireAuth() to verify the JWT (redirects to index.php on auth failure).
 *   2. Check that the decoded payload's role equals 'admin' (Requirement 2.4).
 *   3. If the role is not 'admin', store a permission message in the session and
 *      redirect to dashboard.php (Requirement 2.5).
 *   4. On success, return the decoded payload array.
 *
 * This function never returns on failure — it always redirects.
 *
 * @return array Decoded JWT payload for the authenticated admin user.
 */
function requireAdmin(): array
{
    // Step 1: Ensure the user is authenticated
    $payload = requireAuth();

    // Step 2: Check admin role
    if (($payload['role'] ?? '') !== 'admin') {
        // Step 3: Store permission message in session and redirect to dashboard
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $_SESSION['permission_message'] = 'You do not have permission to access the requested resource.';

        header('Location: /dashboard.php');
        exit;
    }

    // Step 4: Return the decoded payload
    return $payload;
}
