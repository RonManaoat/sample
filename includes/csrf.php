<?php
/**
 * CSRF token utility.
 *
 * Provides:
 *   generateCsrfToken(): string
 *   validateCsrfToken(string $token): bool
 *
 * Requirements: 13.5, 13.6, 13.7
 */

/**
 * Generate a cryptographically random CSRF token, store it in the session,
 * and return it.
 *
 * Uses bin2hex(random_bytes(32)) to produce a 64-character hex string.
 * The token is stored in $_SESSION['csrf_token'] and is reused for the
 * lifetime of the session (i.e. calling this function multiple times
 * returns the same token once one has been generated).
 *
 * Requires an active PHP session (session_start() must have been called
 * before invoking this function).
 *
 * @return string The per-session CSRF token (64-character hex string).
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Validate a CSRF token provided by the client against the session token.
 *
 * Uses hash_equals() for a timing-safe comparison to prevent timing attacks.
 *
 * @param string $token The token value from the request (e.g. X-CSRF-Token header or hidden form field).
 * @return bool True if the token matches the session token, false if absent or mismatched.
 */
function validateCsrfToken(string $token): bool
{
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}
