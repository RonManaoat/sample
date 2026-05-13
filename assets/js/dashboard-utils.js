/**
 * dashboard-utils.js — Pure utility functions extracted from dashboard.js for testing.
 *
 * These functions have no browser-global dependencies (no window, document, fetch)
 * and can be required directly by Jest.
 *
 * Requirements: 4.3, 4.4, 4.5, 4.9, 4.10
 */

'use strict';

// ─────────────────────────────────────────────────────────────────────────────
// parseNumeric — shared helper
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Parse a value that may be a string with commas, a number, or null/undefined.
 *
 * @param {*} val
 * @returns {number}
 */
function parseNumeric(val) {
    if (val === null || val === undefined || val === '') { return 0; }
    if (typeof val === 'number') { return isNaN(val) ? 0 : val; }
    var cleaned = String(val).replace(/,/g, '').trim();
    var parsed = parseFloat(cleaned);
    return isNaN(parsed) ? 0 : parsed;
}

// ─────────────────────────────────────────────────────────────────────────────
// mergeProxyResults — data merge logic (Requirements 4.3, 4.4)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Merge records from successful proxy fetch results into a flat array.
 *
 * A result is considered successful when it has a `records` array and no
 * `error` property.  Failed results (those with an `error` property) are
 * ignored entirely.
 *
 * This mirrors the reduce used in the civicDataReady handler in dashboard.js:
 *   window.civicData = successes.reduce((acc, r) => acc.concat(r.records), []);
 *
 * @param {Array<{slug: string, records: Array, stale?: boolean, cached_at?: string|null}>} successResults
 *   Results that resolved without an error field.
 * @param {Array<{slug: string, error: string}>} failedResults
 *   Results that resolved with an error field (ignored — included only so
 *   callers can pass the full results array split into two parts).
 * @returns {Array<Object>}
 */
function mergeProxyResults(successResults, failedResults) {
    // failedResults are intentionally unused — their records must NOT appear
    // in the merged output.
    void failedResults;

    if (!Array.isArray(successResults)) { return []; }

    return successResults.reduce(function (acc, r) {
        if (r && Array.isArray(r.records)) {
            return acc.concat(r.records);
        }
        return acc;
    }, []);
}

// ─────────────────────────────────────────────────────────────────────────────
// computeKPIs — KPI summation (Requirement 4.5)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Compute KPI totals from an array of budget records.
 *
 * @param {Array<Object>} records
 * @returns {{ appropriation: number, obligations: number, disbursements: number, unobligated_balance: number }}
 */
function computeKPIs(records) {
    var totals = {
        appropriation:       0,
        obligations:         0,
        disbursements:       0,
        unobligated_balance: 0,
    };

    if (!Array.isArray(records)) { return totals; }

    for (var i = 0; i < records.length; i++) {
        var r = records[i];
        totals.appropriation       += parseNumeric(r.appropriation);
        totals.obligations         += parseNumeric(r.obligations);
        totals.disbursements       += parseNumeric(r.disbursements);
        totals.unobligated_balance += parseNumeric(r.unobligated_balance);
    }

    return totals;
}

// ─────────────────────────────────────────────────────────────────────────────
// applyFilters — filter application (Requirements 4.9, 8.4)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Apply sidebar filters to a records array using AND semantics.
 *
 * A dimension is "active" when its value is truthy and not equal to 'All'.
 *
 * @param {Array<Object>} records
 * @param {{ sector?: string, fiscalYear?: string, agency?: string, expenditureClass?: string }} filters
 * @returns {Array<Object>}
 */
function applyFilters(records, filters) {
    if (!Array.isArray(records)) { return []; }
    if (!filters || typeof filters !== 'object') { return records.slice(); }

    return records.filter(function (r) {
        // Sector
        if (filters.sector && filters.sector !== 'All') {
            if (String(r.sector || '').trim() !== filters.sector) { return false; }
        }
        // Fiscal Year
        if (filters.fiscalYear && filters.fiscalYear !== 'All') {
            if (String(r.fiscal_year || '').trim() !== filters.fiscalYear) { return false; }
        }
        // Agency
        if (filters.agency && filters.agency !== 'All') {
            if (String(r.agency || '').trim() !== filters.agency) { return false; }
        }
        // Expenditure Class
        if (filters.expenditureClass && filters.expenditureClass !== 'All') {
            if (String(r.expenditure_class || '').trim() !== filters.expenditureClass) { return false; }
        }
        return true;
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// applySearch — search filtering (Requirements 4.10, 8.3)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Filter records by a search term against agency, program, and fiscal_year fields.
 * Matching is case-insensitive substring search.
 *
 * @param {Array<Object>} records
 * @param {string}        term
 * @returns {Array<Object>}
 */
function applySearch(records, term) {
    if (!Array.isArray(records)) { return []; }
    if (!term || !term.trim()) { return records.slice(); }

    var lower = term.trim().toLowerCase();

    return records.filter(function (r) {
        var agency      = String(r.agency      || '').toLowerCase();
        var program     = String(r.program     || '').toLowerCase();
        var fiscal_year = String(r.fiscal_year || '').toLowerCase();
        return agency.indexOf(lower) !== -1 ||
               program.indexOf(lower) !== -1 ||
               fiscal_year.indexOf(lower) !== -1;
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// formatPeso — currency formatting (Requirement 4.5, 5.6)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Format a numeric amount as Philippine Peso currency.
 * e.g. 1234567.89 → "₱1,234,567.89"
 *
 * @param {number} amount
 * @returns {string}
 */
function formatPeso(amount) {
    var num = typeof amount === 'number' ? amount : parseNumeric(amount);
    return '₱' + num.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Exports
// ─────────────────────────────────────────────────────────────────────────────

module.exports = {
    parseNumeric,
    mergeProxyResults,
    computeKPIs,
    applyFilters,
    applySearch,
    formatPeso,
};
