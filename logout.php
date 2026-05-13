<?php
/**
 * Logout handler for CivicLens.
 *
 * Steps:
 *   1. Start the session and load environment constants.
 *   2. Require authentication (redirects to index.php if not logged in).
 *   3. Delete the civiclens_token cookie by setting it to an expired value.
 *   4. Destroy the PHP session.
 *   5. Redirect to index.php.
 *
 * Requirements: 2.9
 */

// Task 9.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

// Task 9.1: Require authentication — only logged-in users can reach the logout logic
require_once 'includes/auth.php';
requireAuth();

// Task 9.2: Delete the civiclens_token cookie by setting its expiry to the past
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';

setcookie('civiclens_token', '', [
    'expires'  => time() - 3600,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Strict',
    'secure'   => $isHttps,
]);

// Task 9.3: Destroy the PHP session
session_destroy();

// Task 9.4: Redirect to index.php
header('Location: index.php');
exit;
