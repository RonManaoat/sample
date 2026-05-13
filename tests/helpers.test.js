/**
 * tests/helpers.test.js
 *
 * Jest unit tests (Task 22.2) and property-based test (Task 22.3)
 * for the formatPeso() function in assets/js/dashboard-utils.js.
 *
 * Requirements: 5.6, 14.8
 * Testing framework: Jest + fast-check
 */

'use strict';

const fc = require('fast-check');
const { formatPeso } = require('../assets/js/dashboard-utils');

// ─────────────────────────────────────────────────────────────────────────────
// Task 22.2 — Unit tests for formatPeso
// Validates: Requirements 5.6
// ─────────────────────────────────────────────────────────────────────────────

describe('formatPeso — unit tests', () => {
    // formatPeso(0) returns the peso sign followed by 0.00
    test('formatPeso(0) returns ₱0.00', () => {
        expect(formatPeso(0)).toBe('₱0.00');
    });

    // formatPeso(1234567.89) returns the correct formatted string
    test('formatPeso(1234567.89) returns ₱1,234,567.89', () => {
        expect(formatPeso(1234567.89)).toBe('₱1,234,567.89');
    });

    test('output starts with the peso sign ₱', () => {
        expect(formatPeso(42)).toMatch(/^₱/);
    });

    test('output ends with exactly two decimal digits', () => {
        expect(formatPeso(100)).toMatch(/\.\d{2}$/);
    });

    test('whole numbers are formatted with .00 suffix', () => {
        expect(formatPeso(500)).toMatch(/\.00$/);
    });

    test('thousands are separated by commas', () => {
        const result = formatPeso(1000);
        // Should contain a comma separator for thousands
        expect(result).toMatch(/₱1,000\.00/);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 22.3 — Property 8: Peso Currency Formatting (PBT)
// Feature: civiclens, Property 8: Peso currency formatting
// Validates: Requirements 5.6
// ─────────────────────────────────────────────────────────────────────────────

describe('Property 8 — Peso Currency Formatting (PBT)', () => {
    // Feature: civiclens, Property 8: Peso currency formatting
    // For any non-negative float, the formatted output starts with the peso sign,
    // matches the pattern for comma-separated digits, and ends with exactly two
    // decimal digits.

    test('for any non-negative float: starts with ₱, uses comma separators, ends with exactly two decimal digits', () => {
        fc.assert(
            fc.property(
                fc.double({ min: 0, max: 1e15, noNaN: true, noDefaultInfinity: true }),
                (amount) => {
                    const formatted = formatPeso(amount);

                    // Must start with the peso sign ₱ (U+20B1)
                    if (!formatted.startsWith('₱')) { return false; }

                    // Must match: ₱ followed by digits with optional comma separators,
                    // then a period and exactly two decimal digits
                    if (!/^₱[\d,]+\.\d{2}$/.test(formatted)) { return false; }

                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('formatted value always starts with ₱ for any non-negative integer', () => {
        fc.assert(
            fc.property(
                fc.integer({ min: 0, max: 1e12 }),
                (amount) => {
                    return formatPeso(amount).startsWith('₱');
                }
            ),
            { numRuns: 20 }
        );
    });

    test('formatted value always ends with exactly two decimal digits', () => {
        fc.assert(
            fc.property(
                fc.double({ min: 0, max: 1e12, noNaN: true, noDefaultInfinity: true }),
                (amount) => {
                    return /\.\d{2}$/.test(formatPeso(amount));
                }
            ),
            { numRuns: 20 }
        );
    });
});
