<?php
/**
 * Shared utility functions for CivicLens.
 *
 * Provides:
 *   sanitizeHtml(string $input): string
 *   formatPeso(float|int $amount): string
 *
 * Requirements: 5.6, 7.12, 13.3, 13.4
 */

/**
 * Strip all HTML and PHP tags from the given input string.
 *
 * Used to sanitize user-supplied annotation text before it is stored in the
 * database, preventing stored XSS via the bookmarks annotation field.
 *
 * @param string $input Raw user-supplied string that may contain HTML tags.
 * @return string The input with all HTML/PHP tags removed.
 */
function sanitizeHtml(string $input): string
{
    return strip_tags($input);
}

/**
 * Format a numeric value as Philippine Peso currency.
 *
 * Produces a string with:
 *   - The peso sign (₱) as a prefix
 *   - Comma thousands separators
 *   - Exactly two decimal places
 *
 * Examples:
 *   formatPeso(0)           → "₱0.00"
 *   formatPeso(1234567.89)  → "₱1,234,567.89"
 *   formatPeso(1000)        → "₱1,000.00"
 *
 * @param float|int $amount Numeric monetary value to format.
 * @return string Formatted peso string.
 */
function formatPeso(float|int $amount): string
{
    return '₱' . number_format((float) $amount, 2, '.', ',');
}
