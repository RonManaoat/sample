<?php
/**
 * Database connection factory.
 *
 * Provides:
 *   getDb(): PDO
 *
 * Returns a singleton PDO instance configured with:
 *   - charset=utf8mb4 in the DSN
 *   - ERRMODE_EXCEPTION for error handling
 *   - FETCH_ASSOC as the default fetch mode
 *
 * Requires DB_HOST, DB_NAME, DB_USER, and DB_PASS constants
 * to be defined (see .env.php). No credentials or PDO error
 * details are exposed in any output.
 */

/**
 * Return a singleton PDO database connection.
 *
 * On the first call, a new PDO instance is created using the
 * DB_HOST, DB_NAME, DB_USER, and DB_PASS constants. Subsequent
 * calls return the same instance without reconnecting.
 *
 * Error handling: any PDOException thrown during connection is
 * caught and re-thrown as a generic RuntimeException so that
 * credentials and driver-level details are never leaked to the
 * caller or to output buffers.
 *
 * @return PDO Configured PDO instance.
 * @throws RuntimeException If the database connection cannot be established.
 */
function getDb(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            DB_HOST,
            DB_NAME
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Re-throw as a generic exception to avoid leaking
            // credentials, DSN details, or driver error messages.
            throw new RuntimeException('Database connection failed.');
        }
    }

    return $pdo;
}
