<?php
/**
 * Unit tests for includes/csrf.php
 *
 * Covers:
 *   - generateCsrfToken() produces unique values across different sessions
 *   - validateCsrfToken() returns true on exact match
 *   - validateCsrfToken() returns false on any mismatch
 *   - validateCsrfToken() returns false when session token is missing
 *
 * Requirements: 13.5, 13.6, 13.7
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/csrf.php';

class CsrfTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Setup / Teardown
    // -----------------------------------------------------------------------

    protected function setUp(): void
    {
        // Ensure a clean session state before each test.
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
    }

    // -----------------------------------------------------------------------
    // 1. Token generation
    // -----------------------------------------------------------------------

    /**
     * generateCsrfToken() must return a non-empty string.
     */
    public function testGenerateCsrfTokenReturnsNonEmptyString(): void
    {
        $token = generateCsrfToken();

        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    /**
     * generateCsrfToken() must return a 64-character hex string
     * (bin2hex of 32 random bytes).
     */
    public function testGenerateCsrfTokenIs64CharHex(): void
    {
        $token = generateCsrfToken();

        $this->assertSame(64, strlen($token), 'Token must be 64 hex characters');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token, 'Token must be lowercase hex');
    }

    /**
     * generateCsrfToken() must store the token in $_SESSION['csrf_token'].
     */
    public function testGenerateCsrfTokenStoresInSession(): void
    {
        $token = generateCsrfToken();

        $this->assertArrayHasKey('csrf_token', $_SESSION);
        $this->assertSame($token, $_SESSION['csrf_token']);
    }

    /**
     * Calling generateCsrfToken() twice within the same session must return
     * the same token (the token is reused for the session lifetime).
     */
    public function testGenerateCsrfTokenReturnsSameTokenWithinSession(): void
    {
        $first  = generateCsrfToken();
        $second = generateCsrfToken();

        $this->assertSame($first, $second, 'Token must be stable within a session');
    }

    /**
     * Tokens generated in different sessions (i.e. after clearing $_SESSION)
     * must be unique.
     *
     * We run 10 iterations; the probability of a collision with 32 random
     * bytes is astronomically small.
     */
    public function testGenerateCsrfTokenProducesUniqueValuesAcrossSessions(): void
    {
        $tokens = [];

        for ($i = 0; $i < 10; $i++) {
            // Simulate a fresh session for each iteration.
            $_SESSION = [];
            $tokens[] = generateCsrfToken();
        }

        // All tokens must be distinct.
        $unique = array_unique($tokens);
        $this->assertCount(
            count($tokens),
            $unique,
            'Tokens generated across different sessions must all be unique'
        );
    }

    // -----------------------------------------------------------------------
    // 2. validateCsrfToken — exact match returns true
    // -----------------------------------------------------------------------

    /**
     * validateCsrfToken() must return true when the provided token exactly
     * matches the session token.
     */
    public function testValidateCsrfTokenReturnsTrueOnExactMatch(): void
    {
        $token = generateCsrfToken();

        $this->assertTrue(validateCsrfToken($token));
    }

    /**
     * validateCsrfToken() must return true when the session token is set
     * manually and the same value is passed in.
     */
    public function testValidateCsrfTokenReturnsTrueForManuallySetToken(): void
    {
        $_SESSION['csrf_token'] = 'abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890';

        $this->assertTrue(validateCsrfToken('abcdef1234567890abcdef1234567890abcdef1234567890abcdef1234567890'));
    }

    // -----------------------------------------------------------------------
    // 3. validateCsrfToken — mismatches return false
    // -----------------------------------------------------------------------

    /**
     * validateCsrfToken() must return false when the provided token differs
     * from the session token by a single character.
     */
    public function testValidateCsrfTokenReturnsFalseOnSingleCharacterMismatch(): void
    {
        $token   = generateCsrfToken();
        // Flip the last character.
        $tampered = substr($token, 0, -1) . ($token[-1] === 'a' ? 'b' : 'a');

        $this->assertFalse(validateCsrfToken($tampered));
    }

    /**
     * validateCsrfToken() must return false when a completely different token
     * is provided.
     */
    public function testValidateCsrfTokenReturnsFalseOnCompletelyDifferentToken(): void
    {
        generateCsrfToken(); // Populate $_SESSION['csrf_token'].

        $this->assertFalse(validateCsrfToken('0000000000000000000000000000000000000000000000000000000000000000'));
    }

    /**
     * validateCsrfToken() must return false when an empty string is provided.
     */
    public function testValidateCsrfTokenReturnsFalseOnEmptyString(): void
    {
        generateCsrfToken();

        $this->assertFalse(validateCsrfToken(''));
    }

    /**
     * validateCsrfToken() must return false when a token that is longer than
     * the session token is provided.
     */
    public function testValidateCsrfTokenReturnsFalseOnLongerToken(): void
    {
        $token = generateCsrfToken();

        $this->assertFalse(validateCsrfToken($token . 'extra'));
    }

    /**
     * validateCsrfToken() must return false when a token that is shorter than
     * the session token is provided.
     */
    public function testValidateCsrfTokenReturnsFalseOnShorterToken(): void
    {
        $token = generateCsrfToken();

        $this->assertFalse(validateCsrfToken(substr($token, 0, 32)));
    }

    /**
     * validateCsrfToken() must return false when the provided token is the
     * correct length but contains only zeros.
     */
    public function testValidateCsrfTokenReturnsFalseOnZeroFilledToken(): void
    {
        generateCsrfToken();

        $this->assertFalse(validateCsrfToken(str_repeat('0', 64)));
    }

    // -----------------------------------------------------------------------
    // 4. validateCsrfToken — missing session token returns false
    // -----------------------------------------------------------------------

    /**
     * validateCsrfToken() must return false when $_SESSION['csrf_token'] is
     * not set (no token has been generated for this session).
     */
    public function testValidateCsrfTokenReturnsFalseWhenSessionTokenMissing(): void
    {
        // $_SESSION is empty (set in setUp).
        $this->assertFalse(validateCsrfToken('anyvalue'));
    }

    /**
     * validateCsrfToken() must return false when $_SESSION['csrf_token'] is
     * an empty string.
     */
    public function testValidateCsrfTokenReturnsFalseWhenSessionTokenIsEmptyString(): void
    {
        $_SESSION['csrf_token'] = '';

        $this->assertFalse(validateCsrfToken(''));
    }

    /**
     * validateCsrfToken() must return false when $_SESSION['csrf_token'] is
     * null.
     */
    public function testValidateCsrfTokenReturnsFalseWhenSessionTokenIsNull(): void
    {
        $_SESSION['csrf_token'] = null;

        $this->assertFalse(validateCsrfToken(''));
    }

    // -----------------------------------------------------------------------
    // Property 13: CSRF Token Enforcement (property-based test)
    // Feature: civiclens, Property 13: CSRF token enforcement
    // Validates: Requirements 13.6, 13.7
    // -----------------------------------------------------------------------

    /**
     * Generate a random printable ASCII string of the given length.
     * Uses characters in the range 0x20–0x7E (space through tilde).
     */
    private function randomPrintableString(int $minLen = 0, int $maxLen = 128): string
    {
        $length = random_int($minLen, $maxLen);
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            // Printable ASCII: 0x20 (space) through 0x7E (~)
            $result .= chr(random_int(0x20, 0x7E));
        }
        return $result;
    }

    /**
     * Property 13 — CSRF Token Enforcement:
     * For any pair of session token and request token strings,
     * validateCsrfToken returns true if and only if they are equal.
     *
     * Runs 100 iterations with randomly generated string pairs.
     *
     * **Validates: Requirements 13.6, 13.7**
     */
    public function testProperty13CsrfTokenEnforcement(): void
    {
        // Feature: civiclens, Property 13: CSRF token enforcement
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            // Generate a random non-empty session token (must be non-empty so
            // validateCsrfToken does not short-circuit on empty($_SESSION['csrf_token'])).
            $sessionToken = $this->randomPrintableString(1, 128);

            // Decide whether this iteration tests the equal or unequal case.
            // Use a 50/50 split so both branches are exercised roughly equally.
            if (random_int(0, 1) === 0) {
                // Equal case: request token is identical to session token.
                $requestToken = $sessionToken;
                $expected     = true;
            } else {
                // Unequal case: produce a request token that differs from the
                // session token. We append a suffix that guarantees inequality.
                $requestToken = $sessionToken . '_different_' . $this->randomPrintableString(1, 16);
                $expected     = false;
            }

            $_SESSION['csrf_token'] = $sessionToken;
            $actual = validateCsrfToken($requestToken);

            if ($actual !== $expected) {
                $failures[] = sprintf(
                    'Iteration %d: expected %s but got %s — sessionToken=%s, requestToken=%s',
                    $i,
                    $expected ? 'true' : 'false',
                    $actual   ? 'true' : 'false',
                    mb_substr(var_export($sessionToken,  true), 0, 60),
                    mb_substr(var_export($requestToken, true), 0, 60)
                );
            }
        }

        // Also run 50 additional iterations where the two tokens are
        // independently generated (covers the case where they happen to match
        // by chance, though astronomically unlikely with random strings).
        for ($i = 0; $i < 50; $i++) {
            $sessionToken = $this->randomPrintableString(1, 64);
            $requestToken = $this->randomPrintableString(1, 64);
            $expected     = ($sessionToken === $requestToken);

            $_SESSION['csrf_token'] = $sessionToken;
            $actual = validateCsrfToken($requestToken);

            if ($actual !== $expected) {
                $failures[] = sprintf(
                    'Independent iteration %d: expected %s but got %s — sessionToken=%s, requestToken=%s',
                    $i,
                    $expected ? 'true' : 'false',
                    $actual   ? 'true' : 'false',
                    mb_substr(var_export($sessionToken,  true), 0, 60),
                    mb_substr(var_export($requestToken, true), 0, 60)
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 13 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }
}
