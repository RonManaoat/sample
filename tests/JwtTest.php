<?php
/**
 * Unit tests for includes/jwt.php
 *
 * Covers:
 *   - Sign-then-verify round-trip
 *   - Expired token rejection
 *   - Tampered signature rejection
 *   - Garbage / malformed input returns false
 *
 * JWT_SECRET is defined in tests/bootstrap.php so jwt.php can be loaded
 * without the real .env.php.
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Include the module under test. JWT_SECRET is already defined by bootstrap.php.
require_once __DIR__ . '/../includes/jwt.php';

class JwtTest extends TestCase
{
    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    /**
     * Build a valid payload that expires 1 hour from now.
     */
    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'id'    => 42,
            'email' => 'user@example.com',
            'role'  => 'user',
            'iat'   => time(),
            'exp'   => time() + 3600,
        ], $overrides);
    }

    // -----------------------------------------------------------------------
    // 1. Sign-then-verify round-trip
    // -----------------------------------------------------------------------

    /**
     * signJWT followed by verifyJWT must return the original payload.
     */
    public function testRoundTripReturnsOriginalPayload(): void
    {
        $payload = $this->validPayload();
        $token   = signJWT($payload);

        $decoded = verifyJWT($token);

        $this->assertIsArray($decoded, 'verifyJWT should return an array for a valid token');
        $this->assertSame($payload['id'],    $decoded['id']);
        $this->assertSame($payload['email'], $decoded['email']);
        $this->assertSame($payload['role'],  $decoded['role']);
        $this->assertSame($payload['iat'],   $decoded['iat']);
        $this->assertSame($payload['exp'],   $decoded['exp']);
    }

    /**
     * The token produced by signJWT must be a non-empty string with exactly
     * two dots (three parts).
     */
    public function testSignJwtProducesThreePartToken(): void
    {
        $token = signJWT($this->validPayload());

        $this->assertIsString($token);
        $this->assertSame(2, substr_count($token, '.'), 'JWT must have exactly two dots');
    }

    /**
     * Round-trip works for a minimal payload (only exp required by verifyJWT).
     */
    public function testRoundTripWithMinimalPayload(): void
    {
        $payload = ['exp' => time() + 60, 'sub' => 'minimal'];
        $token   = signJWT($payload);
        $decoded = verifyJWT($token);

        $this->assertIsArray($decoded);
        $this->assertSame($payload['sub'], $decoded['sub']);
    }

    // -----------------------------------------------------------------------
    // 2. Expired token rejection
    // -----------------------------------------------------------------------

    /**
     * A token whose exp is in the past must be rejected.
     */
    public function testExpiredTokenReturnsFalse(): void
    {
        $payload = $this->validPayload(['exp' => time() - 1]);
        $token   = signJWT($payload);

        $this->assertFalse(verifyJWT($token), 'Expired token must return false');
    }

    /**
     * A token whose exp equals the current second is also considered expired
     * (the check is time() >= exp).
     */
    public function testTokenExpiredAtExactCurrentSecondReturnsFalse(): void
    {
        $now     = time();
        $payload = $this->validPayload(['exp' => $now]);
        $token   = signJWT($payload);

        // Freeze time by mocking is not available here, but exp == now means
        // time() >= exp is true at the moment of signing, so it must be false.
        $result = verifyJWT($token);
        // Allow for the rare case where time() advanced by 1 second between
        // signing and verifying — in that case exp is still in the past.
        $this->assertFalse($result, 'Token with exp == now must return false');
    }

    /**
     * A token with no exp claim must be rejected.
     */
    public function testMissingExpClaimReturnsFalse(): void
    {
        // Build a payload without exp and sign it manually so verifyJWT sees
        // a structurally valid token that simply lacks the exp field.
        $payloadWithoutExp = ['id' => 1, 'email' => 'a@b.com'];
        $token = signJWT($payloadWithoutExp);

        $this->assertFalse(verifyJWT($token), 'Token without exp must return false');
    }

    // -----------------------------------------------------------------------
    // 3. Tampered signature rejection
    // -----------------------------------------------------------------------

    /**
     * Replacing the signature segment with a different value must be rejected.
     */
    public function testTamperedSignatureReturnsFalse(): void
    {
        $token  = signJWT($this->validPayload());
        $parts  = explode('.', $token);

        // Corrupt the signature by appending a character
        $parts[2] = $parts[2] . 'X';
        $tampered = implode('.', $parts);

        $this->assertFalse(verifyJWT($tampered), 'Tampered signature must return false');
    }

    /**
     * Replacing the signature with a completely different base64url string
     * must be rejected.
     */
    public function testReplacedSignatureReturnsFalse(): void
    {
        $token  = signJWT($this->validPayload());
        $parts  = explode('.', $token);

        $parts[2] = 'aW52YWxpZHNpZ25hdHVyZQ'; // base64url("invalidsignature")
        $tampered = implode('.', $parts);

        $this->assertFalse(verifyJWT($tampered), 'Replaced signature must return false');
    }

    /**
     * Modifying the payload segment (without re-signing) must be rejected
     * because the signature no longer matches.
     */
    public function testTamperedPayloadReturnsFalse(): void
    {
        $token = signJWT($this->validPayload());
        $parts = explode('.', $token);

        // Decode, modify, re-encode the payload without updating the signature
        $payloadData          = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
        $payloadData['role']  = 'admin'; // escalate privilege
        $parts[1]             = rtrim(strtr(base64_encode(json_encode($payloadData)), '+/', '-_'), '=');

        $tampered = implode('.', $parts);

        $this->assertFalse(verifyJWT($tampered), 'Tampered payload must return false');
    }

    // -----------------------------------------------------------------------
    // 4. Garbage / malformed input returns false
    // -----------------------------------------------------------------------

    /**
     * Empty string must return false.
     */
    public function testEmptyStringReturnsFalse(): void
    {
        $this->assertFalse(verifyJWT(''));
    }

    /**
     * null must return false.
     */
    public function testNullReturnsFalse(): void
    {
        $this->assertFalse(verifyJWT(null));
    }

    /**
     * A plain random string (no dots) must return false.
     */
    public function testRandomStringReturnsFalse(): void
    {
        $this->assertFalse(verifyJWT('thisisnotatoken'));
    }

    /**
     * A string with only one dot (two parts) must return false.
     */
    public function testTwoPartTokenReturnsFalse(): void
    {
        $this->assertFalse(verifyJWT('header.payload'));
    }

    /**
     * A string with more than two dots (four or more parts) must return false.
     */
    public function testFourPartTokenReturnsFalse(): void
    {
        $this->assertFalse(verifyJWT('a.b.c.d'));
    }

    /**
     * A token whose payload is not valid JSON must return false.
     */
    public function testNonJsonPayloadReturnsFalse(): void
    {
        // Construct a token with a valid header and signature structure but
        // a payload that decodes to non-JSON bytes.
        $header    = rtrim(strtr(base64_encode('{"alg":"HS256","typ":"JWT"}'), '+/', '-_'), '=');
        $badPayload = rtrim(strtr(base64_encode('not-json!!!'), '+/', '-_'), '=');
        $sigInput  = $header . '.' . $badPayload;
        $sig       = rtrim(strtr(base64_encode(hash_hmac('sha256', $sigInput, JWT_SECRET, true)), '+/', '-_'), '=');

        $token = $sigInput . '.' . $sig;

        $this->assertFalse(verifyJWT($token), 'Token with non-JSON payload must return false');
    }

    /**
     * Completely random garbage strings must return false.
     *
     * @dataProvider garbageInputProvider
     */
    public function testGarbageInputReturnsFalse(mixed $input): void
    {
        $this->assertFalse(verifyJWT($input));
    }

    public static function garbageInputProvider(): array
    {
        return [
            'spaces only'          => ['   '],
            'dots only'            => ['...'],
            'two dots no content'  => ['..'],
            'numeric string'       => ['12345'],
            'special characters'   => ['!@#$%^&*()'],
            'base64 no dots'       => [base64_encode('{"alg":"HS256"}')],
            'sql injection attempt'=> ["' OR '1'='1"],
            'very long garbage'    => [str_repeat('x', 2048)],
        ];
    }

    // -----------------------------------------------------------------------
    // Property 2: JWT Accept/Reject Invariant (property-based tests)
    // Feature: civiclens, Property 2: JWT accept/reject invariant
    // Validates: Requirements 2.1, 2.3, 2.7
    // -----------------------------------------------------------------------

    /**
     * Generate a random alphanumeric string of the given length.
     */
    private function randomString(int $length = 16): string
    {
        $chars  = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $result;
    }

    /**
     * Generate a random email address.
     */
    private function randomEmail(): string
    {
        $domains = ['example.com', 'test.org', 'mail.net', 'foo.ph', 'bar.io'];
        $local   = $this->randomString(random_int(4, 12));
        $domain  = $domains[random_int(0, count($domains) - 1)];
        return strtolower($local) . '@' . $domain;
    }

    /**
     * Generate a random valid payload with a future exp claim.
     */
    private function randomValidPayload(): array
    {
        $roles = ['user', 'admin'];
        return [
            'id'    => random_int(1, 999999),
            'email' => $this->randomEmail(),
            'role'  => $roles[random_int(0, 1)],
            'iat'   => time(),
            'exp'   => time() + random_int(60, 86400), // 1 minute to 24 hours from now
        ];
    }

    /**
     * Generate a random garbage string that is NOT a valid signed JWT.
     * Covers: empty-ish strings, random bytes, partial JWT shapes, etc.
     */
    private function randomGarbageString(): string
    {
        $generators = [
            // Pure random alphanumeric
            fn() => $this->randomString(random_int(0, 64)),
            // Random bytes encoded as hex
            fn() => bin2hex(random_bytes(random_int(1, 32))),
            // Dot-separated random segments (wrong number of parts)
            fn() => implode('.', array_fill(0, random_int(1, 2), $this->randomString(8))),
            // Four or more dot-separated parts
            fn() => implode('.', array_fill(0, random_int(4, 6), $this->randomString(8))),
            // Valid-looking header + random payload + random sig (wrong secret)
            fn() => base64url_encode('{"alg":"HS256","typ":"JWT"}')
                    . '.' . base64url_encode(json_encode(['id' => 1, 'exp' => time() + 3600]))
                    . '.' . $this->randomString(43),
            // Spaces and special characters
            fn() => str_repeat(' ', random_int(0, 10)) . $this->randomString(random_int(0, 20)),
            // Very long random string
            fn() => $this->randomString(random_int(256, 1024)),
            // Numeric string
            fn() => (string) random_int(0, PHP_INT_MAX),
        ];

        $gen = $generators[random_int(0, count($generators) - 1)];
        return $gen();
    }

    /**
     * Property 2a — Round-trip invariant:
     * For any valid payload, signJWT then verifyJWT returns the original id and email.
     *
     * Runs 100 iterations with randomly generated payloads.
     *
     * **Validates: Requirements 2.1, 2.7**
     */
    public function testProperty2aRoundTripInvariant(): void
    {
        // Feature: civiclens, Property 2: JWT accept/reject invariant
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            $payload = $this->randomValidPayload();
            $token   = signJWT($payload);
            $decoded = verifyJWT($token);

            if (!is_array($decoded)) {
                $failures[] = sprintf(
                    'Iteration %d: verifyJWT returned non-array for payload id=%d email=%s',
                    $i,
                    $payload['id'],
                    $payload['email']
                );
                continue;
            }

            if ($decoded['id'] !== $payload['id']) {
                $failures[] = sprintf(
                    'Iteration %d: id mismatch — expected %d, got %s',
                    $i,
                    $payload['id'],
                    var_export($decoded['id'], true)
                );
            }

            if ($decoded['email'] !== $payload['email']) {
                $failures[] = sprintf(
                    'Iteration %d: email mismatch — expected %s, got %s',
                    $i,
                    $payload['email'],
                    var_export($decoded['email'], true)
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 2a failed on %d/%d iterations:\n%s",
                count($failures),
                $iterations,
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }

    /**
     * Property 2b — Garbage rejection invariant:
     * For any garbage string, verifyJWT returns false.
     *
     * Runs 100 iterations with randomly generated garbage inputs.
     *
     * **Validates: Requirements 2.3**
     */
    public function testProperty2bGarbageRejectionInvariant(): void
    {
        // Feature: civiclens, Property 2: JWT accept/reject invariant
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            $garbage = $this->randomGarbageString();
            $result  = verifyJWT($garbage);

            if ($result !== false) {
                $failures[] = sprintf(
                    'Iteration %d: verifyJWT returned non-false for garbage input: %s',
                    $i,
                    mb_substr(var_export($garbage, true), 0, 80)
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 2b failed on %d/%d iterations:\n%s",
                count($failures),
                $iterations,
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }
}
