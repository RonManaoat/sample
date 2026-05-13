
/**
 * tests/dashboard.test.js
 *
 * Jest unit tests (Task 12.13) and property-based tests (Tasks 12.14–12.17)
 * for the pure utility functions in assets/js/dashboard-utils.js.
 *
 * Requirements: 4.3, 4.4, 4.5, 4.9, 4.10
 * Testing framework: Jest + fast-check
 */

'use strict';

const fc = require('fast-check');
const {
    parseNumeric,
    mergeProxyResults,
    computeKPIs,
    applyFilters,
    applySearch,
    formatPeso,
} = require('../assets/js/dashboard-utils');

// ─────────────────────────────────────────────────────────────────────────────
// Shared test-data helpers
// ─────────────────────────────────────────────────────────────────────────────

/** Build a minimal valid budget record with all four numeric KPI fields. */
function makeRecord(overrides) {
    return Object.assign(
        {
            agency:              'Test Agency',
            program:             'Test Program',
            fiscal_year:         '2024',
            appropriation:       1000,
            obligations:         800,
            disbursements:       600,
            unobligated_balance: 200,
            expenditure_class:   'MOOE',
            sector:              'Social Services',
        },
        overrides
    );
}

// ─────────────────────────────────────────────────────────────────────────────
// fast-check arbitraries
// ─────────────────────────────────────────────────────────────────────────────

/** Arbitrary for a non-negative finite number suitable for KPI fields. */
const kpiValue = () =>
    fc.double({ min: 0, max: 1e12, noNaN: true, noDefaultInfinity: true });

/** Arbitrary for a budget record with numeric KPI fields. */
const budgetRecord = () =>
    fc.record({
        agency:              fc.string({ minLength: 1, maxLength: 80 }),
        program:             fc.string({ minLength: 1, maxLength: 80 }),
        fiscal_year:         fc.oneof(
                                 fc.integer({ min: 2000, max: 2030 }).map(String),
                                 fc.constantFrom('2020', '2021', '2022', '2023', '2024')
                             ),
        appropriation:       kpiValue(),
        obligations:         kpiValue(),
        disbursements:       kpiValue(),
        unobligated_balance: kpiValue(),
        expenditure_class:   fc.constantFrom('PS', 'MOOE', 'CO', 'FinEx', ''),
        sector:              fc.constantFrom(
                                 'Social Services', 'Economic Services',
                                 'General Public Services', 'Defense', ''
                             ),
    });

/** Arbitrary for a filter state object. */
const filterState = () =>
    fc.record({
        sector:           fc.oneof(fc.constant('All'), fc.constantFrom('Social Services', 'Defense', 'Economic Services')),
        fiscalYear:       fc.oneof(fc.constant('All'), fc.constantFrom('2022', '2023', '2024')),
        agency:           fc.oneof(fc.constant('All'), fc.string({ minLength: 1, maxLength: 40 })),
        expenditureClass: fc.oneof(fc.constant('All'), fc.constantFrom('PS', 'MOOE', 'CO')),
    });

/** Arbitrary for a non-empty search term (printable ASCII, no leading/trailing spaces). */
const searchTerm = () =>
    fc.string({ minLength: 1, maxLength: 20 })
      .map(s => s.trim())
      .filter(s => s.length > 0);

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.13 — Unit tests
// ─────────────────────────────────────────────────────────────────────────────

describe('parseNumeric', () => {
    test('returns 0 for null', () => expect(parseNumeric(null)).toBe(0));
    test('returns 0 for undefined', () => expect(parseNumeric(undefined)).toBe(0));
    test('returns 0 for empty string', () => expect(parseNumeric('')).toBe(0));
    test('returns 0 for NaN number', () => expect(parseNumeric(NaN)).toBe(0));
    test('passes through a plain number', () => expect(parseNumeric(42.5)).toBe(42.5));
    test('strips commas from string numbers', () => expect(parseNumeric('1,234,567.89')).toBeCloseTo(1234567.89));
    test('returns 0 for non-numeric string', () => expect(parseNumeric('abc')).toBe(0));
});

// ── mergeProxyResults ────────────────────────────────────────────────────────

describe('mergeProxyResults — unit tests', () => {
    test('returns empty array when successResults is empty', () => {
        expect(mergeProxyResults([], [])).toEqual([]);
    });

    test('returns empty array when successResults is not an array', () => {
        expect(mergeProxyResults(null, [])).toEqual([]);
    });

    test('merges records from a single successful result', () => {
        const r1 = makeRecord({ agency: 'DepEd' });
        const r2 = makeRecord({ agency: 'DOH' });
        const successes = [{ slug: 'nep', records: [r1, r2] }];
        const merged = mergeProxyResults(successes, []);
        expect(merged).toHaveLength(2);
        expect(merged).toContainEqual(r1);
        expect(merged).toContainEqual(r2);
    });

    test('merges records from multiple successful results', () => {
        const r1 = makeRecord({ agency: 'DepEd' });
        const r2 = makeRecord({ agency: 'DOH' });
        const r3 = makeRecord({ agency: 'DPWH' });
        const successes = [
            { slug: 'nep',  records: [r1] },
            { slug: 'gaa',  records: [r2, r3] },
        ];
        const merged = mergeProxyResults(successes, []);
        expect(merged).toHaveLength(3);
    });

    test('excludes records from failed results (passed as failedResults)', () => {
        const r1 = makeRecord({ agency: 'DepEd' });
        const successes = [{ slug: 'nep', records: [r1] }];
        const failures  = [{ slug: 'gaa', error: 'HTTP 503' }];
        const merged = mergeProxyResults(successes, failures);
        expect(merged).toHaveLength(1);
        expect(merged[0].agency).toBe('DepEd');
    });

    test('handles a success result with an empty records array', () => {
        const successes = [{ slug: 'nep', records: [] }];
        expect(mergeProxyResults(successes, [])).toEqual([]);
    });

    test('skips success entries that have no records array', () => {
        const r1 = makeRecord({ agency: 'DepEd' });
        const successes = [
            { slug: 'nep', records: [r1] },
            { slug: 'bad' },                   // no records field
        ];
        expect(mergeProxyResults(successes, [])).toHaveLength(1);
    });
});

// ── computeKPIs ──────────────────────────────────────────────────────────────

describe('computeKPIs — unit tests', () => {
    test('returns all-zero totals for an empty array', () => {
        const kpis = computeKPIs([]);
        expect(kpis.appropriation).toBe(0);
        expect(kpis.obligations).toBe(0);
        expect(kpis.disbursements).toBe(0);
        expect(kpis.unobligated_balance).toBe(0);
    });

    test('returns all-zero totals for non-array input', () => {
        const kpis = computeKPIs(null);
        expect(kpis.appropriation).toBe(0);
    });

    test('sums a single record correctly', () => {
        const kpis = computeKPIs([makeRecord({
            appropriation: 1000, obligations: 800,
            disbursements: 600,  unobligated_balance: 200,
        })]);
        expect(kpis.appropriation).toBeCloseTo(1000);
        expect(kpis.obligations).toBeCloseTo(800);
        expect(kpis.disbursements).toBeCloseTo(600);
        expect(kpis.unobligated_balance).toBeCloseTo(200);
    });

    test('sums multiple records correctly', () => {
        const records = [
            makeRecord({ appropriation: 500, obligations: 400, disbursements: 300, unobligated_balance: 100 }),
            makeRecord({ appropriation: 500, obligations: 400, disbursements: 300, unobligated_balance: 100 }),
        ];
        const kpis = computeKPIs(records);
        expect(kpis.appropriation).toBeCloseTo(1000);
        expect(kpis.obligations).toBeCloseTo(800);
        expect(kpis.disbursements).toBeCloseTo(600);
        expect(kpis.unobligated_balance).toBeCloseTo(200);
    });

    test('treats missing numeric fields as 0', () => {
        const kpis = computeKPIs([{ agency: 'X' }]);
        expect(kpis.appropriation).toBe(0);
        expect(kpis.obligations).toBe(0);
        expect(kpis.disbursements).toBe(0);
        expect(kpis.unobligated_balance).toBe(0);
    });

    test('parses string-formatted numbers with commas', () => {
        const kpis = computeKPIs([makeRecord({ appropriation: '1,000,000' })]);
        expect(kpis.appropriation).toBeCloseTo(1000000);
    });
});

// ── applyFilters ─────────────────────────────────────────────────────────────

describe('applyFilters — unit tests', () => {
    const records = [
        makeRecord({ agency: 'DepEd', sector: 'Social Services', fiscal_year: '2024', expenditure_class: 'MOOE' }),
        makeRecord({ agency: 'DOH',   sector: 'Social Services', fiscal_year: '2023', expenditure_class: 'PS'   }),
        makeRecord({ agency: 'DPWH',  sector: 'Economic Services', fiscal_year: '2024', expenditure_class: 'CO' }),
    ];

    test('returns all records when all filters are "All"', () => {
        const result = applyFilters(records, { sector: 'All', fiscalYear: 'All', agency: 'All', expenditureClass: 'All' });
        expect(result).toHaveLength(3);
    });

    test('returns all records when filters object is empty', () => {
        expect(applyFilters(records, {})).toHaveLength(3);
    });

    test('filters by sector', () => {
        const result = applyFilters(records, { sector: 'Social Services' });
        expect(result).toHaveLength(2);
        result.forEach(r => expect(r.sector).toBe('Social Services'));
    });

    test('filters by fiscal year', () => {
        const result = applyFilters(records, { fiscalYear: '2024' });
        expect(result).toHaveLength(2);
        result.forEach(r => expect(r.fiscal_year).toBe('2024'));
    });

    test('filters by agency', () => {
        const result = applyFilters(records, { agency: 'DOH' });
        expect(result).toHaveLength(1);
        expect(result[0].agency).toBe('DOH');
    });

    test('filters by expenditure class', () => {
        const result = applyFilters(records, { expenditureClass: 'MOOE' });
        expect(result).toHaveLength(1);
        expect(result[0].expenditure_class).toBe('MOOE');
    });

    test('applies AND semantics across multiple active filters', () => {
        const result = applyFilters(records, { sector: 'Social Services', fiscalYear: '2024' });
        expect(result).toHaveLength(1);
        expect(result[0].agency).toBe('DepEd');
    });

    test('returns empty array when no records match', () => {
        const result = applyFilters(records, { agency: 'DOST' });
        expect(result).toHaveLength(0);
    });

    test('returns empty array for non-array input', () => {
        expect(applyFilters(null, {})).toEqual([]);
    });
});

// ── applySearch ──────────────────────────────────────────────────────────────

describe('applySearch — unit tests', () => {
    const records = [
        makeRecord({ agency: 'Department of Education', program: 'Basic Education', fiscal_year: '2024' }),
        makeRecord({ agency: 'Department of Health',    program: 'Universal Health Care', fiscal_year: '2023' }),
        makeRecord({ agency: 'DPWH',                   program: 'Road Infrastructure', fiscal_year: '2024' }),
    ];

    test('returns all records for empty search term', () => {
        expect(applySearch(records, '')).toHaveLength(3);
    });

    test('returns all records for whitespace-only term', () => {
        expect(applySearch(records, '   ')).toHaveLength(3);
    });

    test('returns all records for null term', () => {
        expect(applySearch(records, null)).toHaveLength(3);
    });

    test('matches by agency name (case-insensitive)', () => {
        const result = applySearch(records, 'education');
        expect(result).toHaveLength(1);
        expect(result[0].agency).toBe('Department of Education');
    });

    test('matches by program name (case-insensitive)', () => {
        const result = applySearch(records, 'health care');
        expect(result).toHaveLength(1);
        expect(result[0].program).toBe('Universal Health Care');
    });

    test('matches by fiscal year', () => {
        const result = applySearch(records, '2023');
        expect(result).toHaveLength(1);
        expect(result[0].fiscal_year).toBe('2023');
    });

    test('returns multiple matches when term appears in several records', () => {
        const result = applySearch(records, 'department');
        expect(result).toHaveLength(2);
    });

    test('returns empty array when no records match', () => {
        expect(applySearch(records, 'zzznomatch')).toHaveLength(0);
    });

    test('returns empty array for non-array input', () => {
        expect(applySearch(null, 'test')).toEqual([]);
    });
});

// ── formatPeso ───────────────────────────────────────────────────────────────

describe('formatPeso — unit tests', () => {
    test('formats zero as ₱0.00', () => {
        expect(formatPeso(0)).toBe('₱0.00');
    });

    test('formats a whole number with two decimal places', () => {
        expect(formatPeso(1000)).toMatch(/^₱1[,.]?000\.00$/);
    });

    test('formats a decimal number correctly', () => {
        const result = formatPeso(1234567.89);
        expect(result.startsWith('₱')).toBe(true);
        expect(result.endsWith('.89')).toBe(true);
    });

    test('output always starts with ₱', () => {
        expect(formatPeso(42)).toMatch(/^₱/);
    });

    test('output always ends with two decimal digits', () => {
        expect(formatPeso(100)).toMatch(/\.\d{2}$/);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.14 — Property 3: Data Merge Completeness
// Feature: civiclens, Property 3: Data merge completeness
// Validates: Requirements 4.3, 4.4
// ─────────────────────────────────────────────────────────────────────────────

describe('Property 3 — Data Merge Completeness (PBT)', () => {
    // Feature: civiclens, Property 3: for any set of successful and failed proxy
    // results, window.civicData contains exactly the union of records from
    // successful fetches and no records from failed fetches.

    test('merged output contains exactly the union of records from successful fetches', () => {
        // Arbitrary for a single proxy success result
        const successResult = fc.record({
            slug:    fc.string({ minLength: 1, maxLength: 30 }),
            records: fc.array(budgetRecord(), { minLength: 0, maxLength: 20 }),
        });

        // Arbitrary for a single proxy failure result
        const failureResult = fc.record({
            slug:  fc.string({ minLength: 1, maxLength: 30 }),
            error: fc.constantFrom('HTTP 503', 'HTTP 500', 'Network error', 'Timeout'),
        });

        fc.assert(
            fc.property(
                fc.array(successResult, { minLength: 0, maxLength: 5 }),
                fc.array(failureResult, { minLength: 0, maxLength: 5 }),
                (successes, failures) => {
                    const merged = mergeProxyResults(successes, failures);

                    // The total count must equal the sum of all records in successful results
                    const expectedCount = successes.reduce(
                        (n, s) => n + s.records.length,
                        0
                    );
                    if (merged.length !== expectedCount) { return false; }

                    // Every record in the merged output must come from a success result
                    const allSuccessRecords = successes.reduce(
                        (acc, s) => acc.concat(s.records),
                        []
                    );
                    // Each merged record must be reference-equal to one in allSuccessRecords
                    return merged.every(r => allSuccessRecords.includes(r));
                }
            ),
            { numRuns: 20 }
        );
    });

    test('merged output is empty when all results are failures', () => {
        const failureResult = fc.record({
            slug:  fc.string({ minLength: 1, maxLength: 30 }),
            error: fc.string({ minLength: 1 }),
        });

        fc.assert(
            fc.property(
                fc.array(failureResult, { minLength: 1, maxLength: 5 }),
                (failures) => {
                    const merged = mergeProxyResults([], failures);
                    return merged.length === 0;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('merged output contains all records when there are no failures', () => {
        const successResult = fc.record({
            slug:    fc.string({ minLength: 1, maxLength: 30 }),
            records: fc.array(budgetRecord(), { minLength: 1, maxLength: 10 }),
        });

        fc.assert(
            fc.property(
                fc.array(successResult, { minLength: 1, maxLength: 5 }),
                (successes) => {
                    const merged = mergeProxyResults(successes, []);
                    const expectedCount = successes.reduce((n, s) => n + s.records.length, 0);
                    return merged.length === expectedCount;
                }
            ),
            { numRuns: 20 }
        );
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.15 — Property 4: KPI Aggregation Correctness
// Feature: civiclens, Property 4: KPI aggregation correctness
// Validates: Requirements 4.5
// ─────────────────────────────────────────────────────────────────────────────

describe('Property 4 — KPI Aggregation Correctness (PBT)', () => {
    // Feature: civiclens, Property 4: for any collection of budget records,
    // each KPI card value equals the arithmetic sum of the corresponding
    // numeric field across all records in the collection.

    test('each KPI value equals the arithmetic sum of the corresponding field', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 500 }),
                (records) => {
                    const kpis = computeKPIs(records);

                    const expectedAppropriation     = records.reduce((s, r) => s + r.appropriation,       0);
                    const expectedObligations        = records.reduce((s, r) => s + r.obligations,         0);
                    const expectedDisbursements      = records.reduce((s, r) => s + r.disbursements,       0);
                    const expectedUnobligated        = records.reduce((s, r) => s + r.unobligated_balance, 0);

                    const eps = 0.01;
                    return (
                        Math.abs(kpis.appropriation       - expectedAppropriation)  < eps &&
                        Math.abs(kpis.obligations         - expectedObligations)    < eps &&
                        Math.abs(kpis.disbursements       - expectedDisbursements)  < eps &&
                        Math.abs(kpis.unobligated_balance - expectedUnobligated)    < eps
                    );
                }
            ),
            { numRuns: 20 }
        );
    });

    test('KPI totals are all zero for an empty records array', () => {
        fc.assert(
            fc.property(
                fc.constant([]),
                (records) => {
                    const kpis = computeKPIs(records);
                    return (
                        kpis.appropriation       === 0 &&
                        kpis.obligations         === 0 &&
                        kpis.disbursements       === 0 &&
                        kpis.unobligated_balance === 0
                    );
                }
            ),
            { numRuns: 20 }
        );
    });

    test('KPI totals are non-negative when all field values are non-negative', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 1, maxLength: 100 }),
                (records) => {
                    const kpis = computeKPIs(records);
                    return (
                        kpis.appropriation       >= 0 &&
                        kpis.obligations         >= 0 &&
                        kpis.disbursements       >= 0 &&
                        kpis.unobligated_balance >= 0
                    );
                }
            ),
            { numRuns: 20 }
        );
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.16 — Property 5: Filter Correctness
// Feature: civiclens, Property 5: Filter correctness
// Validates: Requirements 4.9, 8.4
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Reference implementation: does a single record satisfy all active filters?
 * Mirrors the logic in applyFilters so the property test can verify both
 * soundness (every result satisfies filters) and completeness (no match omitted).
 */
function matchesAllFilters(record, filters) {
    if (filters.sector && filters.sector !== 'All') {
        if (String(record.sector || '').trim() !== filters.sector) { return false; }
    }
    if (filters.fiscalYear && filters.fiscalYear !== 'All') {
        if (String(record.fiscal_year || '').trim() !== filters.fiscalYear) { return false; }
    }
    if (filters.agency && filters.agency !== 'All') {
        if (String(record.agency || '').trim() !== filters.agency) { return false; }
    }
    if (filters.expenditureClass && filters.expenditureClass !== 'All') {
        if (String(record.expenditure_class || '').trim() !== filters.expenditureClass) { return false; }
    }
    return true;
}

describe('Property 5 — Filter Correctness (PBT)', () => {
    // Feature: civiclens, Property 5: for any filter state and dataset, every
    // displayed record satisfies all active filter conditions (AND semantics),
    // and no record that satisfies all active conditions is omitted.

    test('every displayed record satisfies all active filter conditions (soundness)', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                filterState(),
                (records, filters) => {
                    const result = applyFilters(records, filters);
                    return result.every(r => matchesAllFilters(r, filters));
                }
            ),
            { numRuns: 20 }
        );
    });

    test('no matching record is omitted from the result (completeness)', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                filterState(),
                (records, filters) => {
                    const result = applyFilters(records, filters);
                    const expectedCount = records.filter(r => matchesAllFilters(r, filters)).length;
                    return result.length === expectedCount;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('all records are returned when all filters are "All" (identity)', () => {
        const allAll = { sector: 'All', fiscalYear: 'All', agency: 'All', expenditureClass: 'All' };
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                (records) => {
                    const result = applyFilters(records, allAll);
                    return result.length === records.length;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('result is a subset of the original dataset', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                filterState(),
                (records, filters) => {
                    const result = applyFilters(records, filters);
                    return result.every(r => records.includes(r));
                }
            ),
            { numRuns: 20 }
        );
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.17 — Property 6: Search Filter Correctness
// Feature: civiclens, Property 6: Search filter correctness
// Validates: Requirements 4.10, 8.3
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Reference implementation: does a record match a search term?
 * Mirrors the logic in applySearch.
 */
function matchesSearch(record, term) {
    if (!term || !term.trim()) { return true; }
    var lower = term.trim().toLowerCase();
    return (
        String(record.agency      || '').toLowerCase().indexOf(lower) !== -1 ||
        String(record.program     || '').toLowerCase().indexOf(lower) !== -1 ||
        String(record.fiscal_year || '').toLowerCase().indexOf(lower) !== -1
    );
}

describe('Property 6 — Search Filter Correctness (PBT)', () => {
    // Feature: civiclens, Property 6: for any search term and dataset, every
    // displayed record contains the search term (case-insensitive) in at least
    // one of: agency name, program name, or fiscal year; and no matching record
    // is omitted.

    test('every displayed record contains the search term in agency, program, or fiscal year (soundness)', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                searchTerm(),
                (records, term) => {
                    const result = applySearch(records, term);
                    return result.every(r => matchesSearch(r, term));
                }
            ),
            { numRuns: 20 }
        );
    });

    test('no matching record is omitted from the result (completeness)', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                searchTerm(),
                (records, term) => {
                    const result = applySearch(records, term);
                    const expectedCount = records.filter(r => matchesSearch(r, term)).length;
                    return result.length === expectedCount;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('empty search term returns all records (identity)', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                fc.constantFrom('', '   ', null),
                (records, term) => {
                    const result = applySearch(records, term);
                    return result.length === records.length;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('result is a subset of the original dataset', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 0, maxLength: 100 }),
                searchTerm(),
                (records, term) => {
                    const result = applySearch(records, term);
                    return result.every(r => records.includes(r));
                }
            ),
            { numRuns: 20 }
        );
    });

    test('search is case-insensitive: uppercase term matches lowercase field', () => {
        fc.assert(
            fc.property(
                fc.array(budgetRecord(), { minLength: 1, maxLength: 50 }),
                (records) => {
                    // Pick the agency of the first record and uppercase it as the search term
                    const term = records[0].agency.toUpperCase();
                    const result = applySearch(records, term);
                    // The first record must always be in the result
                    return result.includes(records[0]);
                }
            ),
            { numRuns: 20 }
        );
    });
});
