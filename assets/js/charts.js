/**
 * charts.js — Chart.js instance management and chart rendering.
 *
 * Exposes window.renderCharts(records) which is called by dashboard.js
 * after data is loaded or filters change.
 *
 * Requirements: 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7
 */

'use strict';

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.1 — Chart instance registry
// Tracks the three active Chart.js instances so they can be destroyed before
// re-rendering (Requirement 5.4).
// ─────────────────────────────────────────────────────────────────────────────

/** @type {{ agencyBar: Chart|null, obligationsLine: Chart|null, expenditureStacked: Chart|null }} */
var chartInstances = {
    agencyBar:          null,
    obligationsLine:    null,
    expenditureStacked: null,
};

// ─────────────────────────────────────────────────────────────────────────────
// Color palette — Requirement 5.5
// ─────────────────────────────────────────────────────────────────────────────

var COLOR_NAVY = '#1F3864';
var COLOR_BLUE = '#2E74B5';
var COLOR_BLUE_LIGHT = 'rgba(46, 116, 181, 0.7)';
var COLOR_NAVY_LIGHT = 'rgba(31, 56, 100, 0.7)';
var COLOR_GREEN = '#4CAF50';

// ─────────────────────────────────────────────────────────────────────────────
// Utility: formatPeso — Requirement 5.6
// Re-uses window.formatPeso if dashboard.js has already defined it;
// otherwise provides an inline fallback so charts.js is self-contained.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Format a numeric amount as Philippine Peso currency.
 * e.g. 1234567.89 → "₱1,234,567.89"
 *
 * @param {number|string} amount
 * @returns {string}
 */
function formatPeso(amount) {
    // Prefer the shared implementation from dashboard-utils / dashboard.js
    if (typeof window !== 'undefined' && typeof window.formatPeso === 'function') {
        return window.formatPeso(amount);
    }
    var num = typeof amount === 'number' ? amount : parseFloat(String(amount).replace(/,/g, '')) || 0;
    return '₱' + num.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Utility: parseNumeric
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
// Utility: show / hide "No data available" fallback elements
// Requirement 5.7
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Show the "No data available" message and hide the canvas for a chart.
 *
 * @param {string} noDataId  - id of the .chart-no-data element
 * @param {string} canvasId  - id of the <canvas> element
 */
function showNoData(noDataId, canvasId) {
    var noDataEl = document.getElementById(noDataId);
    var canvasEl = document.getElementById(canvasId);
    if (noDataEl) { noDataEl.style.display = 'block'; }
    if (canvasEl) { canvasEl.style.display = 'none'; }
}

/**
 * Hide the "No data available" message and show the canvas for a chart.
 *
 * @param {string} noDataId  - id of the .chart-no-data element
 * @param {string} canvasId  - id of the <canvas> element
 */
function hideNoData(noDataId, canvasId) {
    var noDataEl = document.getElementById(noDataId);
    var canvasEl = document.getElementById(canvasId);
    if (noDataEl) { noDataEl.style.display = 'none'; }
    if (canvasEl) { canvasEl.style.display = ''; }
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.2 — renderAgencyBarChart(records)
// Top 10 agencies by total budget allocation (appropriation).
// Requirement 5.1, 5.4, 5.5, 5.6, 5.7
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render (or re-render) the Agency Bar Chart.
 *
 * @param {Array<Object>} records
 */
function renderAgencyBarChart(records) {
    var CANVAS_ID  = 'chart-agency-bar';
    var NODATA_ID  = 'chart-agency-bar-no-data';

    // Task 13.5 — destroy existing instance only if it exists
    if (chartInstances.agencyBar !== null && chartInstances.agencyBar !== undefined) {
        chartInstances.agencyBar.destroy();
        chartInstances.agencyBar = null;
    }

    // Aggregate total appropriation per agency
    var agencyTotals = {};
    if (Array.isArray(records)) {
        records.forEach(function (r) {
            var agency = String(r.agency || '').trim();
            if (!agency) { return; }
            agencyTotals[agency] = (agencyTotals[agency] || 0) + parseNumeric(r.appropriation);
        });
    }

    // Sort descending and take top 10
    var sorted = Object.keys(agencyTotals).sort(function (a, b) {
        return agencyTotals[b] - agencyTotals[a];
    }).slice(0, 10);

    // Task 13.6 — empty data: show fallback, do not create instance
    if (sorted.length === 0) {
        showNoData(NODATA_ID, CANVAS_ID);
        return;
    }

    hideNoData(NODATA_ID, CANVAS_ID);

    var canvas = document.getElementById(CANVAS_ID);
    if (!canvas) { return; }

    var labels = sorted;
    var data   = sorted.map(function (a) { return agencyTotals[a]; });

    // Task 13.7 — formatPeso in tooltips
    chartInstances.agencyBar = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Total Budget Allocation',
                data:  data,
                backgroundColor: COLOR_BLUE_LIGHT,
                borderColor:     COLOR_NAVY,
                borderWidth:     1,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            indexAxis: 'y',
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return ' ' + formatPeso(context.parsed.x);
                        },
                    },
                },
            },
            scales: {
                x: {
                    ticks: {
                        callback: function (value) {
                            return formatPeso(value);
                        },
                    },
                },
            },
        },
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.3 — renderObligationsLineChart(records)
// Obligations vs Disbursements over fiscal quarters.
// Requirement 5.2, 5.4, 5.5, 5.6, 5.7
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render (or re-render) the Obligations vs Disbursements Line Chart.
 *
 * @param {Array<Object>} records
 */
function renderObligationsLineChart(records) {
    var CANVAS_ID = 'chart-obligations-line';
    var NODATA_ID = 'chart-obligations-line-no-data';

    // Task 13.5 — destroy existing instance only if it exists
    if (chartInstances.obligationsLine !== null && chartInstances.obligationsLine !== undefined) {
        chartInstances.obligationsLine.destroy();
        chartInstances.obligationsLine = null;
    }

    // Aggregate obligations and disbursements per fiscal year (used as quarters proxy)
    var yearData = {};
    if (Array.isArray(records)) {
        records.forEach(function (r) {
            var year = String(r.fiscal_year || '').trim();
            if (!year) { return; }
            if (!yearData[year]) {
                yearData[year] = { obligations: 0, disbursements: 0 };
            }
            yearData[year].obligations   += parseNumeric(r.obligations);
            yearData[year].disbursements += parseNumeric(r.disbursements);
        });
    }

    var labels = Object.keys(yearData).sort();

    // Task 13.6 — empty data: show fallback, do not create instance
    if (labels.length === 0) {
        showNoData(NODATA_ID, CANVAS_ID);
        return;
    }

    hideNoData(NODATA_ID, CANVAS_ID);

    var canvas = document.getElementById(CANVAS_ID);
    if (!canvas) { return; }

    var obligationsData   = labels.map(function (y) { return yearData[y].obligations; });
    var disbursementsData = labels.map(function (y) { return yearData[y].disbursements; });

    // Task 13.7 — formatPeso in tooltips
    chartInstances.obligationsLine = new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [
                {
                    label:           'Obligations',
                    data:            obligationsData,
                    borderColor:     COLOR_NAVY,
                    backgroundColor: COLOR_NAVY_LIGHT,
                    borderWidth:     2,
                    tension:         0.3,
                    fill:            false,
                    pointBackgroundColor: COLOR_NAVY,
                },
                {
                    label:           'Disbursements',
                    data:            disbursementsData,
                    borderColor:     COLOR_BLUE,
                    backgroundColor: COLOR_BLUE_LIGHT,
                    borderWidth:     2,
                    tension:         0.3,
                    fill:            false,
                    pointBackgroundColor: COLOR_BLUE,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return context.dataset.label + ': ' + formatPeso(context.parsed.y);
                        },
                    },
                },
            },
            scales: {
                y: {
                    ticks: {
                        callback: function (value) {
                            return formatPeso(value);
                        },
                    },
                },
            },
        },
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 13.4 — renderExpenditureStackedChart(records)
// PS, MOOE, and CO expenditure per agency (stacked bar).
// Requirement 5.3, 5.4, 5.5, 5.6, 5.7
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render (or re-render) the Expenditure Stacked Bar Chart.
 *
 * @param {Array<Object>} records
 */
function renderExpenditureStackedChart(records) {
    var CANVAS_ID = 'chart-expenditure-stacked';
    var NODATA_ID = 'chart-expenditure-stacked-no-data';

    // Task 13.5 — destroy existing instance only if it exists
    if (chartInstances.expenditureStacked !== null && chartInstances.expenditureStacked !== undefined) {
        chartInstances.expenditureStacked.destroy();
        chartInstances.expenditureStacked = null;
    }

    // Aggregate PS, MOOE, CO per agency
    var agencyExp = {};
    if (Array.isArray(records)) {
        records.forEach(function (r) {
            var agency = String(r.agency || '').trim();
            var expClass = String(r.expenditure_class || '').trim().toUpperCase();
            if (!agency) { return; }
            if (!agencyExp[agency]) {
                agencyExp[agency] = { PS: 0, MOOE: 0, CO: 0 };
            }
            var amount = parseNumeric(r.appropriation);
            if (expClass === 'PS')   { agencyExp[agency].PS   += amount; }
            else if (expClass === 'MOOE') { agencyExp[agency].MOOE += amount; }
            else if (expClass === 'CO')   { agencyExp[agency].CO   += amount; }
        });
    }

    // Only include agencies that have at least one non-zero expenditure class
    var agencies = Object.keys(agencyExp).filter(function (a) {
        return agencyExp[a].PS > 0 || agencyExp[a].MOOE > 0 || agencyExp[a].CO > 0;
    });

    // Sort by total descending, take top 10 for readability
    agencies.sort(function (a, b) {
        var totalA = agencyExp[a].PS + agencyExp[a].MOOE + agencyExp[a].CO;
        var totalB = agencyExp[b].PS + agencyExp[b].MOOE + agencyExp[b].CO;
        return totalB - totalA;
    });
    agencies = agencies.slice(0, 10);

    // Task 13.6 — empty data: show fallback, do not create instance
    if (agencies.length === 0) {
        showNoData(NODATA_ID, CANVAS_ID);
        return;
    }

    hideNoData(NODATA_ID, CANVAS_ID);

    var canvas = document.getElementById(CANVAS_ID);
    if (!canvas) { return; }

    var psData   = agencies.map(function (a) { return agencyExp[a].PS; });
    var mooeData = agencies.map(function (a) { return agencyExp[a].MOOE; });
    var coData   = agencies.map(function (a) { return agencyExp[a].CO; });

    // Task 13.7 — formatPeso in tooltips
    chartInstances.expenditureStacked = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: agencies,
            datasets: [
                {
                    label:           'PS',
                    data:            psData,
                    backgroundColor: COLOR_NAVY,
                    borderColor:     COLOR_NAVY,
                    borderWidth:     1,
                },
                {
                    label:           'MOOE',
                    data:            mooeData,
                    backgroundColor: COLOR_BLUE,
                    borderColor:     COLOR_BLUE,
                    borderWidth:     1,
                },
                {
                    label:           'CO',
                    data:            coData,
                    backgroundColor: COLOR_GREEN,
                    borderColor:     COLOR_GREEN,
                    borderWidth:     1,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return context.dataset.label + ': ' + formatPeso(context.parsed.y);
                        },
                    },
                },
            },
            scales: {
                x: { stacked: true },
                y: {
                    stacked: true,
                    ticks: {
                        callback: function (value) {
                            return formatPeso(value);
                        },
                    },
                },
            },
        },
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// renderCharts(records) — public entry point
// Called by dashboard.js after data loads or filters change.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Render all three charts from the given records array.
 *
 * @param {Array<Object>} records
 */
function renderCharts(records) {
    renderAgencyBarChart(records);
    renderObligationsLineChart(records);
    renderExpenditureStackedChart(records);
}

// ─────────────────────────────────────────────────────────────────────────────
// Expose on window for dashboard.js and for testing
// ─────────────────────────────────────────────────────────────────────────────

if (typeof window !== 'undefined') {
    window.renderCharts = renderCharts;
}

// CommonJS export for Jest tests
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        chartInstances,
        renderAgencyBarChart,
        renderObligationsLineChart,
        renderExpenditureStackedChart,
        renderCharts,
        formatPeso,
        parseNumeric,
        // Expose helpers for test assertions
        _showNoData: showNoData,
        _hideNoData: hideNoData,
    };
}
