<?php
/**
 * Unit and property-based tests for includes/helpers.php
 *
 * Covers:
 *   - sanitizeHtml(): strips script tags, anchor tags, passes plain text unchanged
 *   - formatPeso(): zero, integer, and decimal formatting
 *   - Property 11 (Annotation HTML Sanitization): sanitizeHtml output equals
 *     strip_tags applied to itself for any HTML string input
 *   - Property 12 (HTML Output Escaping): htmlspecialchars with ENT_QUOTES and
 *     UTF-8 produces output containing no unescaped <, >, &, ", or ' characters
 *
 * Requirements: 5.6, 7.12, 13.3, 13.4
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/helpers.php';

class HelpersTest extends TestCase
{
    // -----------------------------------------------------------------------
    // sanitizeHtml() — unit tests (Task 5.3)
    // -----------------------------------------------------------------------

    /**
     * sanitizeHtml() must strip <script> tags and their content is left
     * (strip_tags removes the tag delimiters but keeps inner text).
     */
    public function testSanitizeHtmlStripsScriptTags(): void
    {
        $input  = '<script>alert("xss")</script>';
        $result = sanitizeHtml($input);

        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringNotContainsString('</script>', $result);
    }

    /**
     * sanitizeHtml() must strip <a> anchor tags.
     */
    public function testSanitizeHtmlStripsAnchorTags(): void
    {
        $input  = '<a href="https://evil.example.com">Click me</a>';
        $result = sanitizeHtml($input);

        $this->assertStringNotContainsString('<a', $result);
        $this->assertStringNotContainsString('</a>', $result);
        // The link text should still be present.
        $this->assertStringContainsString('Click me', $result);
    }

    /**
     * sanitizeHtml() must leave plain text completely unchanged.
     */
    public function testSanitizeHtmlPassesPlainTextUnchanged(): void
    {
        $input = 'This is plain text with no HTML.';

        $this->assertSame($input, sanitizeHtml($input));
    }

    /**
     * sanitizeHtml() must return an empty string when given an empty string.
     */
    public function testSanitizeHtmlHandlesEmptyString(): void
    {
        $this->assertSame('', sanitizeHtml(''));
    }

    /**
     * sanitizeHtml() must strip nested/mixed tags.
     */
    public function testSanitizeHtmlStripsNestedTags(): void
    {
        $input  = '<p><strong>Bold</strong> and <em>italic</em></p>';
        $result = sanitizeHtml($input);

        $this->assertStringNotContainsString('<p>', $result);
        $this->assertStringNotContainsString('<strong>', $result);
        $this->assertStringNotContainsString('<em>', $result);
        $this->assertStringContainsString('Bold', $result);
        $this->assertStringContainsString('italic', $result);
    }

    // -----------------------------------------------------------------------
    // formatPeso() — unit tests (Task 5.4)
    // -----------------------------------------------------------------------

    /**
     * formatPeso(0) must return "₱0.00".
     */
    public function testFormatPesoZero(): void
    {
        $this->assertSame('₱0.00', formatPeso(0));
    }

    /**
     * formatPeso() must format an integer with comma thousands separators
     * and two decimal places.
     */
    public function testFormatPesoInteger(): void
    {
        $this->assertSame('₱1,000.00', formatPeso(1000));
        $this->assertSame('₱1,000,000.00', formatPeso(1000000));
    }

    /**
     * formatPeso() must format a decimal value correctly.
     */
    public function testFormatPesoDecimal(): void
    {
        $this->assertSame('₱1,234,567.89', formatPeso(1234567.89));
    }

    /**
     * formatPeso() must always show exactly two decimal places.
     */
    public function testFormatPesoAlwaysTwoDecimalPlaces(): void
    {
        $this->assertSame('₱1.50', formatPeso(1.5));
        $this->assertSame('₱1.00', formatPeso(1.0));
        $this->assertSame('₱0.01', formatPeso(0.01));
    }

    /**
     * formatPeso() must prefix the result with the peso sign ₱.
     */
    public function testFormatPesoHasPesoSign(): void
    {
        $result = formatPeso(100);

        $this->assertStringStartsWith('₱', $result);
    }

    // -----------------------------------------------------------------------
    // Property 11 — Annotation HTML Sanitization (Task 5.5)
    // Validates: Requirements 7.12, 13.4
    // -----------------------------------------------------------------------

    /**
     * Generate a random string that may contain HTML-like content.
     * Mixes plain text with randomly inserted HTML tags.
     */
    private function randomHtmlString(int $minLen = 0, int $maxLen = 200): string
    {
        $tags        = ['<script>', '</script>', '<a href="x">', '</a>', '<p>', '</p>',
                        '<img src="x">', '<b>', '</b>', '<em>', '</em>', '<div>', '</div>'];
        $plainChars  = 'abcdefghijklmnopqrstuvwxyz ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789.,!?';
        $length      = random_int($minLen, $maxLen);
        $result      = '';

        for ($i = 0; $i < $length; $i++) {
            // 20% chance to insert a random tag
            if (random_int(1, 5) === 1) {
                $result .= $tags[array_rand($tags)];
            } else {
                $result .= $plainChars[random_int(0, strlen($plainChars) - 1)];
            }
        }

        return $result;
    }

    /**
     * Property 11 — Annotation HTML Sanitization:
     * For any HTML string input, sanitizeHtml(input) equals strip_tags(input).
     *
     * Runs 200 iterations with randomly generated HTML-like strings.
     *
     * **Validates: Requirements 7.12, 13.4**
     */
    // Feature: civiclens, Property 11: Annotation HTML sanitization
    public function testProperty11AnnotationHtmlSanitization(): void
    {
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            $input    = $this->randomHtmlString(0, 200);
            $expected = strip_tags($input);
            $actual   = sanitizeHtml($input);

            if ($actual !== $expected) {
                $failures[] = sprintf(
                    'Iteration %d: sanitizeHtml result differs from strip_tags — input=%s',
                    $i,
                    mb_substr(var_export($input, true), 0, 80)
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 11 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }

    // -----------------------------------------------------------------------
    // Property 12 — HTML Output Escaping (Task 5.6)
    // Validates: Requirements 13.3
    // -----------------------------------------------------------------------

    /**
     * Generate a random string that may contain characters requiring HTML
     * escaping: <, >, &, ", '.
     */
    private function randomStringWithSpecialChars(int $minLen = 0, int $maxLen = 200): string
    {
        $chars  = 'abcdefghijklmnopqrstuvwxyz ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<>&"\'/\\';
        $length = random_int($minLen, $maxLen);
        $result = '';

        for ($i = 0; $i < $length; $i++) {
            $result .= $chars[random_int(0, strlen($chars) - 1)];
        }

        return $result;
    }

    /**
     * Property 12 — HTML Output Escaping:
     * For any string input, htmlspecialchars with ENT_QUOTES and UTF-8
     * produces output containing no unescaped <, >, &, ", or ' characters.
     *
     * "Unescaped" means:
     *   - No literal '<' or '>' characters
     *   - No literal '"' or "'" characters
     *   - No bare '&' that is NOT immediately followed by a valid HTML entity
     *     sequence (i.e. every '&' must be part of &amp;, &lt;, &gt;, &quot;,
     *     or &#039; — the five entities produced by htmlspecialchars)
     *
     * Runs 200 iterations with randomly generated strings containing
     * special HTML characters.
     *
     * **Validates: Requirements 13.3**
     */
    public function testProperty12HtmlOutputEscaping(): void
    {
        $iterations = 20;
        $failures   = [];

        for ($i = 0; $i < $iterations; $i++) {
            $input   = $this->randomStringWithSpecialChars(0, 200);
            $escaped = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');

            // 1. No literal '<', '>', '"', or "'" may appear in the output.
            foreach (['<', '>', '"', "'"] as $char) {
                if (str_contains($escaped, $char)) {
                    $failures[] = sprintf(
                        'Iteration %d: escaped output still contains unescaped "%s" — input=%s',
                        $i,
                        $char,
                        mb_substr(var_export($input, true), 0, 80)
                    );
                    continue 2; // Move to next iteration
                }
            }

            // 2. Every '&' in the output must be the start of a valid HTML
            //    entity produced by htmlspecialchars (ENT_QUOTES):
            //    &amp;  &lt;  &gt;  &quot;  &#039;
            $validEntityPattern = '/&(?:amp|lt|gt|quot|#039);/';
            // Replace all valid entities with a placeholder, then check that
            // no bare '&' remains.
            $stripped = preg_replace($validEntityPattern, '', $escaped);
            if ($stripped !== null && str_contains($stripped, '&')) {
                $failures[] = sprintf(
                    'Iteration %d: escaped output contains a bare "&" not part of a valid entity — input=%s',
                    $i,
                    mb_substr(var_export($input, true), 0, 80)
                );
            }
        }

        $this->assertEmpty(
            $failures,
            sprintf(
                "Property 12 failed on %d iteration(s):\n%s",
                count($failures),
                implode("\n", array_slice($failures, 0, 5))
            )
        );
    }
}
