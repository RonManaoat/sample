<?php
/**
 * JWT utility — pure HS256 implementation.
 *
 * Provides:
 *   base64url_encode(string $data): string
 *   signJWT(array $payload): string
 *
 * verifyJWT() is added in task 2.2 (auth.php / jwt.php extension).
 *
 * Requires the JWT_SECRET constant to be defined (see .env.php).
 */

/**
 * Encode binary data using the URL-safe Base64 variant (RFC 4648 §5).
 * Replaces '+' with '-', '/' with '_', and strips trailing '=' padding.
 *
 * @param string $data Raw binary or ASCII string to encode.
 * @return string Base64url-encoded string.
 */
function base64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Sign a JWT using the HS256 algorithm.
 *
 * Builds the standard three-part dot-separated token:
 *   base64url(header) . base64url(payload) . base64url(signature)
 *
 * The header is always {"alg":"HS256","typ":"JWT"}.
 * The signature is an HMAC-SHA256 digest of "header.payload" keyed with
 * the JWT_SECRET constant.
 *
 * @param array $payload Associative array of JWT claims (e.g. id, email, role, iat, exp).
 * @return string The signed JWT token string.
 */
function signJWT(array $payload): string
{
    // Header — fixed for HS256
    $header = base64url_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES));

    // Payload
    $body = base64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    // Signing input
    $signingInput = $header . '.' . $body;

    // HMAC-SHA256 signature
    $signature = base64url_encode(hash_hmac('sha256', $signingInput, JWT_SECRET, true));

    return $signingInput . '.' . $signature;
}

/**
 * Decode a Base64url-encoded string back to raw binary/ASCII.
 * Reverses the URL-safe substitutions ('-' → '+', '_' → '/') and
 * restores the '=' padding before decoding.
 *
 * @param string $data Base64url-encoded string.
 * @return string Decoded raw string.
 */
function base64url_decode(string $data): string
{
    // Restore standard Base64 characters
    $base64 = strtr($data, '-_', '+/');

    // Re-add padding so that strlen is a multiple of 4
    $padded = str_pad($base64, strlen($base64) + (4 - strlen($base64) % 4) % 4, '=');

    return base64_decode($padded);
}

/**
 * Verify a JWT token and return its decoded payload on success.
 *
 * Verification steps:
 *   0. Reject non-string input (null, integers, arrays, etc.) immediately.
 *   1. Split the token by '.' — must have exactly 3 parts.
 *   2. Recompute the expected HMAC-SHA256 signature from "header.payload"
 *      using the JWT_SECRET constant.
 *   3. Compare the expected signature against the token's signature using
 *      hash_equals() (timing-safe comparison) — return false on mismatch.
 *   4. Base64url-decode and JSON-decode the payload segment.
 *   5. Verify the 'exp' claim exists and is in the future (time() < exp).
 *   6. Return the decoded payload array on success, or false on any failure.
 *
 * @param mixed $token The JWT token string to verify. Non-string values return false.
 * @return array|false Decoded payload array on success, false on any failure.
 */
function verifyJWT(mixed $token): array|false
{
    // Step 0: Reject non-string input gracefully (null, integers, arrays, etc.)
    if (!is_string($token) || $token === '') {
        return false;
    }

    // Step 1: Split into exactly 3 parts
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return false;
    }

    [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;

    // Step 2: Recompute the expected signature
    $signingInput   = $encodedHeader . '.' . $encodedPayload;
    $expectedSig    = base64url_encode(hash_hmac('sha256', $signingInput, JWT_SECRET, true));

    // Step 3: Timing-safe comparison
    if (!hash_equals($expectedSig, $encodedSignature)) {
        return false;
    }

    // Step 4: Decode the payload
    $payloadJson = base64url_decode($encodedPayload);
    $payload     = json_decode($payloadJson, true);

    if (!is_array($payload)) {
        return false;
    }

    // Step 5: Check expiry
    if (!isset($payload['exp']) || time() >= $payload['exp']) {
        return false;
    }

    // Step 6: Return decoded payload
    return $payload;
}
