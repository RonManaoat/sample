/**
 * tests/charts.test.js
 *
 * Jest unit tests (Task 13.8) and property-based tests (Task 13.9)
 * for assets/js/charts.js.
 *
 * Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7
 * Testing framework: Jest + fast-check
 */

'use strict';

const fc = require('fast-check');

// ─────────────────────────────────────────────────────────────────────────────
// Mock Chart.js
// Chart.js is a browser library loaded via CDN; we mock it for Node/Jest.
// Each Chart instance tracks whether it has been destroyed.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Minimal Chart.js mock.
 * - Tracks all instances created via `new Chart(canvas, config)`.
 * - Each instance has an `isDestroyed` flag and a `destroy()` method.
 * - `Chart.instances` maps canvas element → active (non-destroyed) instance.
 */
class MockChart {
    constructor(canvas, config) {
        this.canvas      = canvas;
        this.config      = config;
        this.isDestroyed = false;

        // Register as the active instance for this canvas
        MockChart._instances.set(canvas, this);
        MockChart._allCreated.push(this);
    }

    destroy() {
        this.isDestroyed = true;
        // Remove from active registry
        if (MockChart._instances.get(this.canvas) === this) {
            MockChart._instances.delete(this.canvas);
        }
    }

    /** Reset all tracking state between tests. */
    static reset() {
        MockChart._instances  = new Map();
        MockChart._allCreated = [];
    }

    /** Return the currently active (non-destroyed) instance for a canvas, or null. */
    static getActive(canvas) {
        var inst = MockChart._instances.get(canvas);
        return (inst && !inst.isDestroyed) ? inst : null;
    }

    /** Count of all instances ever created (including destroyed ones). */
    static get createdCount() {
        return MockChart._allCreated.length;
    }
}

MockChart._instances  = new Map();
MockChart._allCreated = [];

// Inject the mock as the global `Chart` before requiring charts.js
global.Chart = MockChart;

// Provide a minimal `document` stub so charts.js can call getElementById
// without crashing in Node.
global.document = {
    _elements: {},
    getElementById: function (id) {
        if (!this._elements[id]) {
            // Create a minimal canvas-like element stub
            this._elements[id] = { id: id, style: {}, tagName: 'CANVAS' };
        }
        return this._elements[id];
    },
    _reset: function () {
        this._elements = {};
    },
};

// Provide a minimal window stub
global.window = {
    formatPeso: null, // will be set in some tests
};

// ─────────────────────────────────────────────────────────────────────────────
// Load the module under test AFTER setting up globals
// ─────────────────────────────────────────────────────────────────────────────

const charts = require('../assets/js/charts');
const {
    chartInstances,
    renderAgencyBarChart,
    renderObligationsLineChart,
    renderExpenditureStackedChart,
    renderCharts,
    formatPeso,
    parseNumeric,
} = charts;

// ─────────────────────────────────────────────────────────────────────────────
// Shared test-data helpers
// ─────────────────────────────────────────────────────────────────────────────

function makeRecord(overrides) {
    return Object.assign(
        {
            agency:            'Test Agency',
            program:           'Test Program',
            fiscal_year:       '2024',
            appropriation:     1000000,
            obligations:       800000,
            disbursements:     600000,
            unobligated_balance: 200000,
            expenditure_class: 'MOOE',
            sector:            'Social Services',
        },
        overrides
    );
}

/** Build N records for distinct agencies. */
function makeAgencyRecords(n) {
    var records = [];
    for (var i = 0; i < n; i++) {
        records.push(makeRecord({ agency: 'Agency ' + i, appropriation: (i + 1) * 1000 }));
    }
    return records;
}

// ─────────────────────────────────────────────────────────────────────────────
// beforeEach: reset mock state and chartInstances registry
// ─────────────────────────────────────────────────────────────────────────────

beforeEach(function () {
    MockChart.reset();
    document._reset();

    // Reset the shared chartInstances registry between tests
    chartInstances.agencyBar          = null;
    chartInstances.obligationsLine    = null;
    chartInstances.expenditureStacked = null;

    // Reset window.formatPeso
    global.window.formatPeso = null;
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.8 — Unit tests: chart instance lifecycle
// ─────────────────────────────────────────────────────────────────────────────

describe('renderAgencyBarChart — unit tests', () => {

    test('creates a Chart instance when records are non-empty', () => {
        var records = makeAgencyRecords(3);
        renderAgencyBarChart(records);
        expect(chartInstances.agencyBar).not.toBeNull();
        expect(chartInstances.agencyBar).toBeInstanceOf(MockChart);
        expect(chartInstances.agencyBar.isDestroyed).toBe(false);
    });

    test('does NOT create a Chart instance when records are empty', () => {
        renderAgencyBarChart([]);
        expect(chartInstances.agencyBar).toBeNull();
    });

    test('does NOT create a Chart instance when records is null', () => {
        renderAgencyBarChart(null);
        expect(chartInstances.agencyBar).toBeNull();
    });

    test('destroys the existing instance before creating a new one', () => {
        var records = makeAgencyRecords(3);

        renderAgencyBarChart(records);
        var first = chartInstances.agencyBar;
        expect(first).not.toBeNull();

        renderAgencyBarChart(records);
        var second = chartInstances.agencyBar;

        // The first instance must have been destroyed
        expect(first.isDestroyed).toBe(true);
        // A new instance must have been created
        expect(second).not.toBe(first);
        expect(second.isDestroyed).toBe(false);
    });

    test('does NOT call destroy() on a null instance (no error thrown)', () => {
        // chartInstances.agencyBar is null — calling renderAgencyBarChart must not throw
        expect(() => renderAgencyBarChart(makeAgencyRecords(2))).not.toThrow();
    });

    test('re-create after destroy does not throw', () => {
        var records = makeAgencyRecords(3);
        renderAgencyBarChart(records);
        chartInstances.agencyBar.destroy();
        chartInstances.agencyBar = null;
        expect(() => renderAgencyBarChart(records)).not.toThrow();
        expect(chartInstances.agencyBar).not.toBeNull();
    });

    test('limits to top 10 agencies', () => {
        var records = makeAgencyRecords(15);
        renderAgencyBarChart(records);
        var labels = chartInstances.agencyBar.config.data.labels;
        expect(labels.length).toBeLessThanOrEqual(10);
    });

    test('creates a bar chart type', () => {
        renderAgencyBarChart(makeAgencyRecords(3));
        expect(chartInstances.agencyBar.config.type).toBe('bar');
    });

    test('shows no-data element and hides canvas when records are empty', () => {
        // Ensure the no-data element exists in the stub
        document.getElementById('chart-agency-bar-no-data');
        document.getElementById('chart-agency-bar');

        renderAgencyBarChart([]);

        var noDataEl = document.getElementById('chart-agency-bar-no-data');
        var canvasEl = document.getElementById('chart-agency-bar');
        expect(noDataEl.style.display).toBe('block');
        expect(canvasEl.style.display).toBe('none');
    });
});

describe('renderObligationsLineChart — unit tests', () => {

    test('creates a Chart instance when records are non-empty', () => {
        var records = [
            makeRecord({ fiscal_year: '2023', obligations: 500, disbursements: 400 }),
            makeRecord({ fiscal_year: '2024', obligations: 600, disbursements: 500 }),
        ];
        renderObligationsLineChart(records);
        expect(chartInstances.obligationsLine).not.toBeNull();
        expect(chartInstances.obligationsLine.isDestroyed).toBe(false);
    });

    test('does NOT create a Chart instance when records are empty', () => {
        renderObligationsLineChart([]);
        expect(chartInstances.obligationsLine).toBeNull();
    });

    test('destroys the existing instance before creating a new one', () => {
        var records = [makeRecord({ fiscal_year: '2024' })];
        renderObligationsLineChart(records);
        var first = chartInstances.obligationsLine;

        renderObligationsLineChart(records);
        var second = chartInstances.obligationsLine;

        expect(first.isDestroyed).toBe(true);
        expect(second).not.toBe(first);
        expect(second.isDestroyed).toBe(false);
    });

    test('does NOT call destroy() on a null instance (no error thrown)', () => {
        expect(() => renderObligationsLineChart([makeRecord()])).not.toThrow();
    });

    test('creates a line chart type', () => {
        renderObligationsLineChart([makeRecord({ fiscal_year: '2024' })]);
        expect(chartInstances.obligationsLine.config.type).toBe('line');
    });

    test('has two datasets: Obligations and Disbursements', () => {
        renderObligationsLineChart([makeRecord({ fiscal_year: '2024' })]);
        var datasets = chartInstances.obligationsLine.config.data.datasets;
        expect(datasets).toHaveLength(2);
        expect(datasets[0].label).toBe('Obligations');
        expect(datasets[1].label).toBe('Disbursements');
    });
});

describe('renderExpenditureStackedChart — unit tests', () => {

    test('creates a Chart instance when records have PS/MOOE/CO data', () => {
        var records = [
            makeRecord({ agency: 'DepEd', expenditure_class: 'PS',   appropriation: 1000 }),
            makeRecord({ agency: 'DepEd', expenditure_class: 'MOOE', appropriation: 2000 }),
            makeRecord({ agency: 'DOH',   expenditure_class: 'CO',   appropriation: 500  }),
        ];
        renderExpenditureStackedChart(records);
        expect(chartInstances.expenditureStacked).not.toBeNull();
        expect(chartInstances.expenditureStacked.isDestroyed).toBe(false);
    });

    test('does NOT create a Chart instance when records are empty', () => {
        renderExpenditureStackedChart([]);
        expect(chartInstances.expenditureStacked).toBeNull();
    });

    test('destroys the existing instance before creating a new one', () => {
        var records = [makeRecord({ expenditure_class: 'PS', appropriation: 1000 })];
        renderExpenditureStackedChart(records);
        var first = chartInstances.expenditureStacked;

        renderExpenditureStackedChart(records);
        var second = chartInstances.expenditureStacked;

        expect(first.isDestroyed).toBe(true);
        expect(second).not.toBe(first);
        expect(second.isDestroyed).toBe(false);
    });

    test('does NOT call destroy() on a null instance (no error thrown)', () => {
        var records = [makeRecord({ expenditure_class: 'PS', appropriation: 1000 })];
        expect(() => renderExpenditureStackedChart(records)).not.toThrow();
    });

    test('creates a bar chart type (stacked)', () => {
        var records = [makeRecord({ expenditure_class: 'MOOE', appropriation: 1000 })];
        renderExpenditureStackedChart(records);
        expect(chartInstances.expenditureStacked.config.type).toBe('bar');
    });

    test('has three datasets: PS, MOOE, CO', () => {
        var records = [
            makeRecord({ expenditure_class: 'PS',   appropriation: 1000 }),
            makeRecord({ expenditure_class: 'MOOE', appropriation: 2000 }),
            makeRecord({ expenditure_class: 'CO',   appropriation: 500  }),
        ];
        renderExpenditureStackedChart(records);
        var datasets = chartInstances.expenditureStacked.config.data.datasets;
        expect(datasets).toHaveLength(3);
        var labels = datasets.map(function (d) { return d.label; });
        expect(labels).toContain('PS');
        expect(labels).toContain('MOOE');
        expect(labels).toContain('CO');
    });

    test('does not include agencies with only zero expenditure', () => {
        // Records with expenditure_class not in PS/MOOE/CO should not produce agencies
        var records = [
            makeRecord({ agency: 'Agency X', expenditure_class: 'FinEx', appropriation: 1000 }),
        ];
        renderExpenditureStackedChart(records);
        expect(chartInstances.expenditureStacked).toBeNull();
    });
});

describe('renderCharts — unit tests', () => {

    test('calls all three render functions without throwing', () => {
        var records = [
            makeRecord({ expenditure_class: 'PS', appropriation: 1000 }),
        ];
        expect(() => renderCharts(records)).not.toThrow();
    });

    test('creates instances for all three charts when data is non-empty', () => {
        var records = [
            makeRecord({ fiscal_year: '2024', expenditure_class: 'PS', appropriation: 1000 }),
        ];
        renderCharts(records);
        expect(chartInstances.agencyBar).not.toBeNull();
        expect(chartInstances.obligationsLine).not.toBeNull();
        expect(chartInstances.expenditureStacked).not.toBeNull();
    });

    test('sets all instances to null when data is empty', () => {
        renderCharts([]);
        expect(chartInstances.agencyBar).toBeNull();
        expect(chartInstances.obligationsLine).toBeNull();
        expect(chartInstances.expenditureStacked).toBeNull();
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// formatPeso unit tests (Task 13.7 — used in tooltips)
// ─────────────────────────────────────────────────────────────────────────────

describe('formatPeso (charts.js inline)', () => {
    test('formats zero as ₱0.00', () => {
        expect(formatPeso(0)).toBe('₱0.00');
    });

    test('output starts with ₱', () => {
        expect(formatPeso(1234)).toMatch(/^₱/);
    });

    test('output ends with two decimal digits', () => {
        expect(formatPeso(100)).toMatch(/\.\d{2}$/);
    });

    test('formats a large number with commas', () => {
        var result = formatPeso(1234567.89);
        expect(result.startsWith('₱')).toBe(true);
        expect(result.endsWith('.89')).toBe(true);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.9 — Property 7: Chart Instance Uniqueness (PBT)
// Feature: civiclens, Property 7: Chart Instance Uniqueness
// Validates: Requirements 5.4
//
// For any sequence of render calls on a given canvas, after each render there
// is exactly one active Chart.js instance (or zero if data is empty).
// ─────────────────────────────────────────────────────────────────────────────

describe('Property 7 — Chart Instance Uniqueness (PBT)', () => {

    // ── fast-check arbitraries ────────────────────────────────────────────────

    /** Arbitrary for a non-negative monetary value. */
    const monetaryValue = () =>
        fc.double({ min: 0, max: 1e12, noNaN: true, noDefaultInfinity: true });

    /** Arbitrary for a budget record. */
    const budgetRecord = () =>
        fc.record({
            agency:            fc.string({ minLength: 1, maxLength: 40 }),
            program:           fc.string({ minLength: 1, maxLength: 40 }),
            fiscal_year:       fc.oneof(
                                   fc.integer({ min: 2018, max: 2030 }).map(String),
                                   fc.constantFrom('2020', '2021', '2022', '2023', '2024')
                               ),
            appropriation:     monetaryValue(),
            obligations:       monetaryValue(),
            disbursements:     monetaryValue(),
            unobligated_balance: monetaryValue(),
            expenditure_class: fc.constantFrom('PS', 'MOOE', 'CO', 'FinEx', ''),
            sector:            fc.constantFrom('Social Services', 'Economic Services', 'Defense', ''),
        });

    /** Arbitrary for a non-empty records array (guarantees a chart is created). */
    const nonEmptyRecords = () =>
        fc.array(budgetRecord(), { minLength: 1, maxLength: 30 });

    /** Arbitrary for a possibly-empty records array. */
    const maybeEmptyRecords = () =>
        fc.array(budgetRecord(), { minLength: 0, maxLength: 30 });

    /**
     * Count the number of active (non-destroyed) MockChart instances
     * for a given canvas element.
     */
    function activeInstanceCount(canvas) {
        var active = MockChart.getActive(canvas);
        return active ? 1 : 0;
    }

    // ── Property 7a: After each render with non-empty data, exactly one active instance ──

    test('after each render with non-empty data, exactly one active instance exists per canvas', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        fc.assert(
            fc.property(
                // A sequence of 1–5 render calls, each with non-empty records
                fc.array(nonEmptyRecords(), { minLength: 1, maxLength: 5 }),
                function (renderSequence) {
                    // Reset state before each property run
                    MockChart.reset();
                    document._reset();
                    chartInstances.agencyBar = null;

                    var canvas = document.getElementById('chart-agency-bar');

                    for (var i = 0; i < renderSequence.length; i++) {
                        renderAgencyBarChart(renderSequence[i]);
                        // After each render, exactly one active instance must exist
                        if (activeInstanceCount(canvas) !== 1) {
                            return false;
                        }
                    }
                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('after render with empty data, zero active instances exist per canvas', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        fc.assert(
            fc.property(
                fc.constant([]),
                function (emptyRecords) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.agencyBar = null;

                    var canvas = document.getElementById('chart-agency-bar');
                    renderAgencyBarChart(emptyRecords);

                    return activeInstanceCount(canvas) === 0;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('after a non-empty render followed by an empty render, zero active instances remain', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        fc.assert(
            fc.property(
                nonEmptyRecords(),
                function (records) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.agencyBar = null;

                    var canvas = document.getElementById('chart-agency-bar');

                    // First render: non-empty → one instance
                    renderAgencyBarChart(records);
                    if (activeInstanceCount(canvas) !== 1) { return false; }

                    // Second render: empty → zero instances (previous destroyed, none created)
                    renderAgencyBarChart([]);
                    return activeInstanceCount(canvas) === 0;
                }
            ),
            { numRuns: 20 }
        );
    });

    test('after any sequence of renders, at most one active instance exists per canvas', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        fc.assert(
            fc.property(
                // A sequence of 1–8 renders with possibly-empty records
                fc.array(maybeEmptyRecords(), { minLength: 1, maxLength: 8 }),
                function (renderSequence) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.agencyBar = null;

                    var canvas = document.getElementById('chart-agency-bar');

                    for (var i = 0; i < renderSequence.length; i++) {
                        renderAgencyBarChart(renderSequence[i]);
                        // At most one active instance at any point
                        if (activeInstanceCount(canvas) > 1) {
                            return false;
                        }
                    }
                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });

    // ── Property 7 for obligationsLine ───────────────────────────────────────

    test('obligationsLine: after each render with non-empty data, exactly one active instance', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        fc.assert(
            fc.property(
                fc.array(nonEmptyRecords(), { minLength: 1, maxLength: 5 }),
                function (renderSequence) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.obligationsLine = null;

                    var canvas = document.getElementById('chart-obligations-line');

                    for (var i = 0; i < renderSequence.length; i++) {
                        renderObligationsLineChart(renderSequence[i]);
                        if (activeInstanceCount(canvas) !== 1) {
                            return false;
                        }
                    }
                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });

    // ── Property 7 for expenditureStacked ────────────────────────────────────

    test('expenditureStacked: after each render with PS/MOOE/CO data, exactly one active instance', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        // Use records that always have a valid expenditure class so a chart is created.
        // Agency names are constrained to non-whitespace-only strings so they survive
        // the trim() check inside renderExpenditureStackedChart.
        const stackedRecord = () =>
            fc.record({
                agency:            fc.string({ minLength: 1, maxLength: 40 }).filter(function (s) { return s.trim().length > 0; }),
                fiscal_year:       fc.constantFrom('2022', '2023', '2024'),
                appropriation:     fc.double({ min: 1, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                obligations:       fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                disbursements:     fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                unobligated_balance: fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                expenditure_class: fc.constantFrom('PS', 'MOOE', 'CO'),
                sector:            fc.constant('Social Services'),
                program:           fc.constant('Test Program'),
            });

        fc.assert(
            fc.property(
                fc.array(
                    fc.array(stackedRecord(), { minLength: 1, maxLength: 10 }),
                    { minLength: 1, maxLength: 5 }
                ),
                function (renderSequence) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.expenditureStacked = null;

                    var canvas = document.getElementById('chart-expenditure-stacked');

                    for (var i = 0; i < renderSequence.length; i++) {
                        renderExpenditureStackedChart(renderSequence[i]);
                        if (activeInstanceCount(canvas) !== 1) {
                            return false;
                        }
                    }
                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });

    // ── Property 7 for all three charts together ──────────────────────────────

    test('all three charts: after renderCharts(), each canvas has at most one active instance', () => {
        // Feature: civiclens, Property 7: Chart Instance Uniqueness
        const stackedRecord = () =>
            fc.record({
                agency:            fc.string({ minLength: 1, maxLength: 40 }).filter(function (s) { return s.trim().length > 0; }),
                fiscal_year:       fc.constantFrom('2022', '2023', '2024'),
                appropriation:     fc.double({ min: 1, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                obligations:       fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                disbursements:     fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                unobligated_balance: fc.double({ min: 0, max: 1e10, noNaN: true, noDefaultInfinity: true }),
                expenditure_class: fc.constantFrom('PS', 'MOOE', 'CO'),
                sector:            fc.constant('Social Services'),
                program:           fc.constant('Test Program'),
            });

        fc.assert(
            fc.property(
                fc.array(
                    fc.array(stackedRecord(), { minLength: 0, maxLength: 15 }),
                    { minLength: 1, maxLength: 5 }
                ),
                function (renderSequence) {
                    MockChart.reset();
                    document._reset();
                    chartInstances.agencyBar          = null;
                    chartInstances.obligationsLine    = null;
                    chartInstances.expenditureStacked = null;

                    var canvasBar     = document.getElementById('chart-agency-bar');
                    var canvasLine    = document.getElementById('chart-obligations-line');
                    var canvasStacked = document.getElementById('chart-expenditure-stacked');

                    for (var i = 0; i < renderSequence.length; i++) {
                        renderCharts(renderSequence[i]);

                        if (activeInstanceCount(canvasBar)     > 1) { return false; }
                        if (activeInstanceCount(canvasLine)    > 1) { return false; }
                        if (activeInstanceCount(canvasStacked) > 1) { return false; }
                    }
                    return true;
                }
            ),
            { numRuns: 20 }
        );
    });
});
