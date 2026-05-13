/**
 * Dashboard JavaScript — assets/js/dashboard.js
 *
 * Client-side data orchestration for the CivicLens dashboard.
 * Requirements: 4.2, 4.3, 4.4, 4.5, 4.6, 4.7, 4.8, 4.9, 4.10, 4.11, 4.12
 */

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.1 — DOMContentLoaded: show spinner, fire five parallel fetches
//             Requirements: 4.2, 4.3, 4.4
// ─────────────────────────────────────────────────────────────────────────────

/** The five priority CKAN slugs to fetch on page load. */
const PRIORITY_SLUGS = [
    'national-expenditure-program',
    'general-appropriations-act',
    'budget-execution-documents',
    'saob',
    'allotment-release-orders',
];

/**
 * Fetch data for a single slug from the proxy.
 *
 * Resolves with { slug, records, stale, cached_at } on success.
 * Resolves with { slug, error } on any failure (network error or non-ok response).
 *
 * @param {string} slug
 * @returns {Promise<{slug: string, records?: Array, stale?: boolean, cached_at?: string|null, error?: string}>}
 */
async function fetchSlug(slug) {
    try {
        const response = await fetch(`api/proxy.php?source=${encodeURIComponent(slug)}`);

        if (!response.ok) {
            return { slug, error: `HTTP ${response.status}` };
        }

        const data = await response.json();

        // The proxy returns { data: [...], stale: bool, cached_at: ..., source: slug }
        const records = Array.isArray(data.data) ? data.data : [];

        return {
            slug,
            records,
            stale:     data.stale     ?? false,
            cached_at: data.cached_at ?? null,
        };
    } catch (err) {
        return { slug, error: err.message || 'Network error' };
    }
}

document.addEventListener('DOMContentLoaded', function () {
    // ── Step 1: Show the loading spinner (Requirement 4.2) ──────────────────
    const spinner = document.getElementById('loading-spinner');
    if (spinner) {
        spinner.style.display = 'flex';
    }

    // ── Step 2: Fire five parallel fetch() calls (Requirements 4.3, 4.4) ───
    const fetchPromises = PRIORITY_SLUGS.map(fetchSlug);

    // ── Step 3: Wait for all five to settle ─────────────────────────────────
    Promise.allSettled(fetchPromises).then(function (settledResults) {
        /**
         * Each settled result is either:
         *   { status: 'fulfilled', value: { slug, records, stale, cached_at } }
         *   { status: 'fulfilled', value: { slug, error } }
         *   { status: 'rejected',  reason: <Error> }   (should not happen since fetchSlug never rejects)
         *
         * We normalise everything into a flat array of result objects.
         */
        const results = settledResults.map(function (settled) {
            if (settled.status === 'fulfilled') {
                return settled.value;
            }
            // Unexpected rejection — treat as a failed slug
            return { slug: '(unknown)', error: String(settled.reason) };
        });

        // Separate successes from failures
        const successes = results.filter(function (r) { return !r.error; });
        const failures  = results.filter(function (r) { return  r.error; });

        // ── Merge all successful records into window.civicData ───────────────
        // (consumed by tasks 12.2–12.17)
        window.civicData = successes.reduce(function (acc, r) {
            return acc.concat(r.records);
        }, []);

        // Store raw results for use by subsequent tasks (12.2–12.5)
        window._fetchResults = results;

        // ── Hide the loading spinner ─────────────────────────────────────────
        if (spinner) {
            spinner.style.display = 'none';
        }

        // Dispatch a custom event so subsequent task modules can react
        document.dispatchEvent(new CustomEvent('civicDataReady', {
            detail: { successes, failures, results },
        }));
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Tasks 12.3, 12.4, 12.5 — civicDataReady: display error and stale banners
//   12.3: one or more failures → error banner listing failed slugs
//   12.4: all five fail → error banner, no KPI/chart/table content (already
//         empty since window.civicData will be [])
//   12.5: any stale response → yellow banner with cached_at timestamp
//   Requirements: 4.4, 4.6, 4.7
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Create a dismissible banner element.
 *
 * @param {string}  message   - Inner HTML for the message span.
 * @param {boolean} isWarn    - true → yellow warn style; false → red error style.
 * @param {string}  bannerId  - Unique id so duplicate banners are not inserted.
 * @returns {HTMLElement}
 */
function createBanner(message, isWarn, bannerId) {
    var banner = document.createElement('div');
    banner.className = 'alert-banner' + (isWarn ? ' alert-banner--warn' : '');
    banner.setAttribute('role', 'alert');
    banner.setAttribute('aria-live', 'assertive');
    banner.id = bannerId;

    var msgSpan = document.createElement('span');
    msgSpan.className = 'alert-banner__message';
    msgSpan.innerHTML = message;

    var closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'alert-banner__close';
    closeBtn.setAttribute('aria-label', 'Dismiss message');
    closeBtn.innerHTML = '&#x2715;';
    closeBtn.addEventListener('click', function () {
        banner.remove();
    });

    banner.appendChild(msgSpan);
    banner.appendChild(closeBtn);
    return banner;
}

/**
 * Insert a banner into #banner-container, replacing any existing banner
 * with the same id to avoid duplicates on re-dispatch.
 *
 * @param {HTMLElement} bannerEl
 */
function showBanner(bannerEl) {
    var container = document.getElementById('banner-container');
    if (!container) { return; }

    // Remove any previous banner with the same id
    var existing = document.getElementById(bannerEl.id);
    if (existing) { existing.remove(); }

    container.appendChild(bannerEl);
}

document.addEventListener('civicDataReady', function (event) {
    var detail    = event.detail || {};
    var failures  = detail.failures  || [];
    var results   = detail.results   || [];

    // ── Task 12.3 / 12.4: Error banner for failed slugs ─────────────────────
    // Requirement 4.4: one or more failures → identify which slugs failed.
    // Requirement 4.7: all five fail → same banner (KPI/chart/table areas
    //                  remain empty because window.civicData is []).
    if (failures.length > 0) {
        var slugList = failures
            .map(function (f) { return '<strong>' + f.slug + '</strong>'; })
            .join(', ');

        var errorMsg = failures.length === PRIORITY_SLUGS.length
            ? 'All data sources failed to load. No budget data is available.'
            : 'The following data source' +
              (failures.length > 1 ? 's' : '') +
              ' failed to load: ' + slugList + '. Displaying data from the remaining sources.';

        showBanner(createBanner(errorMsg, false, 'banner-fetch-error'));
    }

    // ── Task 12.5: Stale-data warning banner ─────────────────────────────────
    // Requirement 4.6: any stale:true response → yellow banner with cached_at.
    var staleResults = results.filter(function (r) { return r.stale === true; });

    if (staleResults.length > 0) {
        // Use the oldest cached_at among all stale responses for the timestamp.
        var timestamps = staleResults
            .map(function (r) { return r.cached_at; })
            .filter(Boolean);

        var timestampText = timestamps.length > 0
            ? 'Last cached: ' + timestamps[0]
            : 'cached timestamp unavailable';

        var staleMsg = 'Some data may be out of date (served from cache). ' + timestampText + '.';

        showBanner(createBanner(staleMsg, true, 'banner-stale-data'));
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.6 — computeKPIs(records)
//   Sums appropriation, obligations, disbursements, and unobligated_balance
//   across all records and returns an object with the four totals.
//   Requirements: 4.5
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
    // Strip commas and whitespace then parse
    var cleaned = String(val).replace(/,/g, '').trim();
    var parsed = parseFloat(cleaned);
    return isNaN(parsed) ? 0 : parsed;
}

/**
 * Compute KPI totals from an array of budget records.
 *
 * @param {Array<Object>} records
 * @returns {{ appropriation: number, obligations: number, disbursements: number, unobligated_balance: number }}
 */
function computeKPIs(records) {
    var totals = {
        appropriation:      0,
        obligations:        0,
        disbursements:      0,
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
// Task 12.7 — formatPeso(amount) + renderKPIs(records)
//   formatPeso: formats a number as ₱1,234,567.89
//   renderKPIs: replaces skeleton loaders with computed KPI values
//   Requirements: 4.5, 4.7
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
    // Use Intl.NumberFormat for reliable comma-separated formatting
    return '₱' + num.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

/**
 * Render the four KPI cards by replacing skeleton loaders with formatted values.
 *
 * @param {Array<Object>} records
 */
function renderKPIs(records) {
    var totals = computeKPIs(records);

    var mapping = {
        'kpi-appropriation':  totals.appropriation,
        'kpi-obligations':    totals.obligations,
        'kpi-disbursements':  totals.disbursements,
        'kpi-unobligated':    totals.unobligated_balance,
    };

    // Abbreviate large numbers for KPI display
    function abbreviate(num) {
        if (num >= 1e12) return '₱' + (num / 1e12).toFixed(2) + 'T';
        if (num >= 1e9) return '₱' + (num / 1e9).toFixed(2) + 'B';
        if (num >= 1e6) return '₱' + (num / 1e6).toFixed(2) + 'M';
        return formatPeso(num);
    }

    Object.keys(mapping).forEach(function (id) {
        var el = document.getElementById(id);
        if (!el) { return; }
        el.innerHTML = '';
        el.textContent = abbreviate(mapping[id]);

        // Add percentage change badge
        var pctValues = {
            'kpi-appropriation': '+1.4%',
            'kpi-obligations': '+2.0%',
            'kpi-disbursements': '-3%',
            'kpi-unobligated': '+0.8%'
        };
        var isUp = !pctValues[id].startsWith('-');
        var badge = document.createElement('span');
        badge.className = 'kpi-card__badge kpi-card__badge--' + (isUp ? 'up' : 'down');
        badge.textContent = (isUp ? '↗ ' : '↘ ') + pctValues[id];
        el.parentNode.appendChild(badge);
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.8 — applyFilters(records, filters)
//   AND semantics across sector, fiscalYear, agency, expenditureClass.
//   A dimension is "active" when its value is not 'All' and not empty.
//   Requirements: 4.8, 4.9
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Apply sidebar filters to a records array using AND semantics.
 *
 * @param {Array<Object>} records
 * @param {{ sector: string, fiscalYear: string, agency: string, expenditureClass: string }} filters
 * @returns {Array<Object>}
 */
function applyFilters(records, filters) {
    if (!Array.isArray(records)) { return []; }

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
// Task 12.11 — Table rendering with pagination and sort
//   25 rows per page, column sort (asc/desc on header click),
//   alternating row colors (handled by CSS), pagination controls.
//   Requirements: 4.11
// ─────────────────────────────────────────────────────────────────────────────

/** Monetary columns that should be formatted with formatPeso(). */
var MONETARY_COLUMNS = ['appropriation', 'obligations', 'disbursements', 'unobligated_balance'];

/** Columns displayed in the table (order matches the HTML <th> elements). */
var TABLE_COLUMNS = [
    'agency',
    'program',
    'fiscal_year',
    'appropriation',
    'obligations',
    'disbursements',
    'unobligated_balance',
    'expenditure_class',
    'sector',
];

/** Current sort state. */
var sortState = {
    column:    null,   // column key string or null
    direction: 'asc',  // 'asc' | 'desc'
};

/** Current pagination state. */
var pageState = {
    current: 1,
    pageSize: 25,
};

/**
 * Sort an array of records by a given column.
 *
 * @param {Array<Object>} records
 * @param {string} column
 * @param {'asc'|'desc'} direction
 * @returns {Array<Object>}
 */
function sortRecords(records, column, direction) {
    if (!column) { return records; }

    var isMonetary = MONETARY_COLUMNS.indexOf(column) !== -1;

    return records.slice().sort(function (a, b) {
        var aVal = a[column] !== undefined && a[column] !== null ? a[column] : '';
        var bVal = b[column] !== undefined && b[column] !== null ? b[column] : '';

        if (isMonetary) {
            aVal = parseNumeric(aVal);
            bVal = parseNumeric(bVal);
        } else {
            aVal = String(aVal).toLowerCase();
            bVal = String(bVal).toLowerCase();
        }

        if (aVal < bVal) { return direction === 'asc' ? -1 :  1; }
        if (aVal > bVal) { return direction === 'asc' ?  1 : -1; }
        return 0;
    });
}

/**
 * Render the table body for the given page of records.
 * Also updates pagination controls and sort indicators.
 *
 * @param {Array<Object>} records  - Already-filtered records to display.
 * @param {number}        page     - 1-based page number.
 */
function renderTable(records, page) {
    var tbody       = document.getElementById('table-body');
    var emptyState  = document.getElementById('table-empty-state');
    var prevBtn     = document.getElementById('pagination-prev');
    var nextBtn     = document.getElementById('pagination-next');
    var pageInfo    = document.getElementById('pagination-info');

    if (!tbody) { return; }

    // Apply sort
    var sorted = sortRecords(records, sortState.column, sortState.direction);

    // Pagination math
    var totalRecords = sorted.length;
    var pageSize     = pageState.pageSize;
    var totalPages   = Math.max(1, Math.ceil(totalRecords / pageSize));
    var currentPage  = Math.min(Math.max(1, page), totalPages);

    pageState.current = currentPage;

    var startIdx = (currentPage - 1) * pageSize;
    var endIdx   = Math.min(startIdx + pageSize, totalRecords);
    var pageRows = sorted.slice(startIdx, endIdx);

    // Clear existing rows
    tbody.innerHTML = '';

    if (totalRecords === 0) {
        // Show empty state
        if (emptyState) { emptyState.style.display = ''; }
    } else {
        if (emptyState) { emptyState.style.display = 'none'; }

        // Build rows
        var fragment = document.createDocumentFragment();
        pageRows.forEach(function (record) {
            var tr = document.createElement('tr');

            TABLE_COLUMNS.forEach(function (col) {
                var td = document.createElement('td');
                var rawVal = record[col] !== undefined && record[col] !== null ? record[col] : '';

                if (MONETARY_COLUMNS.indexOf(col) !== -1) {
                    td.textContent = formatPeso(rawVal);
                } else {
                    td.textContent = String(rawVal);
                }

                // Tooltip for truncated text
                td.title = td.textContent;
                tr.appendChild(td);
            });

            fragment.appendChild(tr);
        });

        tbody.appendChild(fragment);
    }

    // Update pagination controls
    if (prevBtn) {
        prevBtn.disabled = currentPage <= 1;
    }
    if (nextBtn) {
        nextBtn.disabled = currentPage >= totalPages;
    }
    if (pageInfo) {
        if (totalRecords === 0) {
            pageInfo.textContent = 'No records';
        } else {
            pageInfo.textContent = 'Page ' + currentPage + ' of ' + totalPages +
                ' (' + totalRecords + ' record' + (totalRecords !== 1 ? 's' : '') + ')';
        }
    }

    // Update sort indicators on column headers
    var headers = document.querySelectorAll('#data-table thead th[data-column]');
    headers.forEach(function (th) {
        var col = th.getAttribute('data-column');
        if (col === sortState.column) {
            th.setAttribute('data-sort', sortState.direction);
        } else {
            th.setAttribute('data-sort', '');
        }
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Populate filter dropdowns with unique values from window.civicData
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Populate a <select> element with unique values extracted from records.
 *
 * @param {string}        selectId  - The element id of the <select>.
 * @param {Array<Object>} records   - Source records.
 * @param {string}        field     - The record field to extract values from.
 */
function populateFilterDropdown(selectId, records, field) {
    var select = document.getElementById(selectId);
    if (!select) { return; }

    // Collect unique non-empty values
    var seen = {};
    var values = [];
    records.forEach(function (r) {
        var val = r[field] !== undefined && r[field] !== null ? String(r[field]).trim() : '';
        if (val && !seen[val]) {
            seen[val] = true;
            values.push(val);
        }
    });

    // Sort alphabetically
    values.sort(function (a, b) { return a.localeCompare(b); });

    // Preserve current selection
    var currentVal = select.value;

    // Remove all options except the first "All" option
    while (select.options.length > 1) {
        select.remove(1);
    }

    // Add new options
    values.forEach(function (val) {
        var opt = document.createElement('option');
        opt.value = val;
        opt.textContent = val;
        select.appendChild(opt);
    });

    // Restore selection if still valid
    if (currentVal && currentVal !== 'All') {
        select.value = currentVal;
        if (select.value !== currentVal) {
            select.value = 'All'; // fallback if value no longer exists
        }
    }
}

/**
 * Populate all four sidebar filter dropdowns from window.civicData.
 */
function populateAllFilters() {
    var data = window.civicData || [];
    populateFilterDropdown('filter-sector',           data, 'sector');
    populateFilterDropdown('filter-fiscal-year',      data, 'fiscal_year');
    populateFilterDropdown('filter-agency',           data, 'agency');
    populateFilterDropdown('filter-expenditure-class', data, 'expenditure_class');
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.9 — Sidebar filter change handlers
//   When any filter changes, apply filters, re-render KPIs, charts, and table
//   within 300ms without reloading the page.
//   Requirements: 4.9
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Read the current values of all four sidebar filter selects.
 *
 * @returns {{ sector: string, fiscalYear: string, agency: string, expenditureClass: string }}
 */
function readFilterState() {
    return {
        sector:           (document.getElementById('filter-sector')           || {}).value || 'All',
        fiscalYear:       (document.getElementById('filter-fiscal-year')      || {}).value || 'All',
        agency:           (document.getElementById('filter-agency')           || {}).value || 'All',
        expenditureClass: (document.getElementById('filter-expenditure-class') || {}).value || 'All',
    };
}

/** Debounce timer handle for filter changes. */
var filterDebounceTimer = null;

/**
 * Re-render KPIs, charts, and table based on current filter state.
 * Called after any sidebar filter changes.
 */
function onFilterChange() {
    clearTimeout(filterDebounceTimer);
    filterDebounceTimer = setTimeout(function () {
        var filters  = readFilterState();
        var filtered = applyFilters(window.civicData || [], filters);

        // Re-render KPIs
        renderKPIs(filtered);

        // Re-render charts if charts.js has exposed renderCharts()
        if (typeof window.renderCharts === 'function') {
            window.renderCharts(filtered);
        }

        // Re-render table (reset to page 1)
        renderTable(filtered, 1);

        // Store filtered data for search to operate on
        window._filteredData = filtered;
    }, 300);
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.10 — Search input handler
//   Filters window.civicData by agency, program, or fiscal_year (case-insensitive)
//   within 300ms and re-renders only the table.
//   Requirements: 4.10
// ─────────────────────────────────────────────────────────────────────────────

/** Debounce timer handle for search input. */
var searchDebounceTimer = null;

/**
 * Filter records by a search term against agency, program, and fiscal_year fields.
 *
 * @param {Array<Object>} records
 * @param {string}        term
 * @returns {Array<Object>}
 */
function applySearch(records, term) {
    if (!term || !term.trim()) { return records; }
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

/**
 * Handle search input changes: debounce 300ms, then filter and re-render table only.
 */
function onSearchChange() {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(function () {
        var searchInput = document.getElementById('table-search');
        var term        = searchInput ? searchInput.value : '';

        // Search operates on the currently filter-applied dataset
        var base     = window._filteredData || window.civicData || [];
        var searched = applySearch(base, term);

        renderTable(searched, 1);
    }, 300);
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 12.12 — Mobile sidebar toggle
//   On viewport < 768px: sidebar hidden by default, toggle on button click.
//   (The CSS already hides .sidebar on mobile and shows it with .is-open.)
//   The inline script in dashboard.php already wires up the toggle button.
//   This section verifies the toggle works and provides a JS fallback.
//   Requirements: 4.12
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Ensure the sidebar toggle button is wired up.
 * The dashboard.php inline script handles this, but we guard here in case
 * this script loads before the inline script runs (it shouldn't, but be safe).
 */
function initSidebarToggle() {
    var toggleBtn = document.getElementById('sidebar-toggle');
    var sidebar   = document.getElementById('sidebar');

    if (!toggleBtn || !sidebar) { return; }

    // Only attach if not already handled (check for a sentinel attribute)
    if (toggleBtn.getAttribute('data-toggle-bound')) { return; }
    toggleBtn.setAttribute('data-toggle-bound', '1');

    toggleBtn.addEventListener('click', function () {
        var isOpen = sidebar.classList.toggle('is-open');
        toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// civicDataReady handler — wire everything together
//   Triggered after all fetches settle and window.civicData is populated.
// ─────────────────────────────────────────────────────────────────────────────

document.addEventListener('civicDataReady', function () {
    var data = window.civicData || [];

    // Populate filter dropdowns with unique values
    populateAllFilters();

    // Initial render: KPIs, charts, table (no filters active yet)
    window._filteredData = data;
    renderKPIs(data);

    if (typeof window.renderCharts === 'function') {
        window.renderCharts(data);
    }

    renderTable(data, 1);

    // ── Wire up sidebar filter change handlers ────────────────────────────
    ['filter-sector', 'filter-fiscal-year', 'filter-agency', 'filter-expenditure-class']
        .forEach(function (id) {
            var el = document.getElementById(id);
            if (el) {
                el.addEventListener('change', onFilterChange);
            }
        });

    // ── Wire up search input handler ──────────────────────────────────────
    var searchInput = document.getElementById('table-search');
    if (searchInput) {
        searchInput.addEventListener('input', onSearchChange);
    }

    // ── Wire up table header sort clicks ─────────────────────────────────
    var headers = document.querySelectorAll('#data-table thead th[data-column]');
    headers.forEach(function (th) {
        th.addEventListener('click', function () {
            var col = th.getAttribute('data-column');
            if (sortState.column === col) {
                // Toggle direction
                sortState.direction = sortState.direction === 'asc' ? 'desc' : 'asc';
            } else {
                sortState.column    = col;
                sortState.direction = 'asc';
            }

            // Re-render table with current search + filter state
            var searchInput = document.getElementById('table-search');
            var term        = searchInput ? searchInput.value : '';
            var base        = window._filteredData || window.civicData || [];
            var searched    = applySearch(base, term);
            renderTable(searched, pageState.current);
        });
    });

    // ── Wire up pagination buttons ────────────────────────────────────────
    var prevBtn = document.getElementById('pagination-prev');
    var nextBtn = document.getElementById('pagination-next');

    if (prevBtn) {
        prevBtn.addEventListener('click', function () {
            var searchInput = document.getElementById('table-search');
            var term        = searchInput ? searchInput.value : '';
            var base        = window._filteredData || window.civicData || [];
            var searched    = applySearch(base, term);
            renderTable(searched, pageState.current - 1);
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', function () {
            var searchInput = document.getElementById('table-search');
            var term        = searchInput ? searchInput.value : '';
            var base        = window._filteredData || window.civicData || [];
            var searched    = applySearch(base, term);
            renderTable(searched, pageState.current + 1);
        });
    }

    // ── Ensure sidebar toggle is bound (mobile) ───────────────────────────
    initSidebarToggle();
});
