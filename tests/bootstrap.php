<?php
/**
 * PHPUnit bootstrap file.
 *
 * Defines the JWT_SECRET constant used by jwt.php so the file can be
 * included in tests without requiring the real .env.php to be present.
 */

if (!defined('JWT_SECRET')) {
    define('JWT_SECRET', 'test-secret-key-for-phpunit');
}
