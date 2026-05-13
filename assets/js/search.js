/**
 * Search page JavaScript — assets/js/search.js
 *
 * Client-side data fetch, filter chip logic, search input handling,
 * and result card rendering for search.php.
 *
 * Requirements: 8.2, 8.3, 8.4, 8.5, 8.6, 8.7
 */

'use strict';

// ─────────────────────────────────────────────────────────────────────────────
// Constants
// ─────────────────────────────────────────────────────────────────────────────

/** The five priority CKAN slugs — same as dashboard.js. */
var PRIORITY_SLUGS = [
    'national-expenditure-program',
    'general-appropriations-act',
    'budget-execution-documents',
    'saob',
    'allotment-release-orders',
];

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
// Utility: formatPeso — Requirement 8.6
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Format a numeric amount as Philippine Peso currency.
 * e.g. 1234567.89 → "₱1,234,567.89"
 *
 * Exposed as window.formatPeso for use by other scripts (bookmarks.js, share.js).
 *
 * @param {number|string} amount
 * @returns {string}
 */
function formatPeso(amount) {
    var num = typeof amount === 'number' ? amount : parseNumeric(amount);
    return '₱' + num.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

window.formatPeso = formatPeso;

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.9 — Bookmark and Share stubs
//   bookmarkRecord(record) and shareRecord(record) are called by the Bookmark
//   and Share buttons on each result card.  Full implementations live in
//   bookmarks.js and share.js respectively; these stubs ensure the search page
//   works standalone and can be overridden by those modules.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Stub: bookmark a budget record.
 * Overridden by bookmarks.js when that module is loaded.
 *
 * @param {Object} record
 */
function bookmarkRecord(record) {
    // Full implementation provided by bookmarks.js (Task 15).
    // This stub is intentionally a no-op so the search page works standalone.
    void record;
}

/**
 * Stub: open the share modal for a budget record.
 * Overridden by share.js when that module is loaded.
 *
 * @param {Object} record
 */
function shareRecord(record) {
    // Full implementation provided by share.js (Task 16).
    // This stub is intentionally a no-op so the search page works standalone.
    void record;
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.6 — Data fetch: five parallel fetch() calls on DOMContentLoaded
//   Requirements: 8.2
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Fetch data for a single slug from the proxy.
 *
 * Resolves with { slug, records, stale, cached_at } on success.
 * Resolves with { slug, error } on any failure.
 *
 * @param {string} slug
 * @returns {Promise<Object>}
 */
function fetchSlug(slug) {
    return fetch('api/proxy.php?source=' + encodeURIComponent(slug))
        .then(function (response) {
            if (!response.ok) {
                return { slug: slug, error: 'HTTP ' + response.status };
            }
            return response.json().then(function (data) {
                var records = Array.isArray(data.data) ? data.data : [];
                return {
                    slug:      slug,
                    records:   records,
                    stale:     data.stale     || false,
                    cached_at: data.cached_at || null,
                };
            });
        })
        .catch(function (err) {
            return { slug: slug, error: err.message || 'Network error' };
        });
}

// ─────────────────────────────────────────────────────────────────────────────
// Banner helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Create a dismissible alert banner element.
 *
 * @param {string}  message  - Inner HTML for the message span.
 * @param {boolean} isWarn   - true → yellow warn style; false → red error style.
 * @param {string}  bannerId - Unique id to prevent duplicate banners.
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
 * with the same id.
 *
 * @param {HTMLElement} bannerEl
 */
function showBanner(bannerEl) {
    var container = document.getElementById('banner-container');
    if (!container) { return; }
    var existing = document.getElementById(bannerEl.id);
    if (existing) { existing.remove(); }
    container.appendChild(bannerEl);
}

// ─────────────────────────────────────────────────────────────────────────────
// Filter chip state
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Active chip selections per dimension.
 * Each dimension maps to a Set of active values.
 */
var activeChips = {
    year:   new Set(),
    agency: new Set(),
    sector: new Set(),
};

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.7 — Filter chip toggle logic — Requirement 8.4
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Build chip buttons for a given dimension from unique values in the dataset.
 *
 * @param {string}        containerId - The id of the chip list container.
 * @param {string}        dimension   - One of 'year', 'agency', 'sector'.
 * @param {Array<Object>} records     - Source records.
 * @param {string}        field       - The record field to extract values from.
 */
function buildChips(containerId, dimension, records, field) {
    var container = document.getElementById(containerId);
    if (!container) { return; }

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

    // Sort alphabetically (fiscal years sort naturally as strings)
    values.sort(function (a, b) { return a.localeCompare(b); });

    // Clear existing chips
    container.innerHTML = '';

    // Create a chip for each value
    values.forEach(function (val) {
        var chip = document.createElement('button');
        chip.type = 'button';
        chip.className = 'chip';
        chip.textContent = val;
        chip.setAttribute('aria-pressed', 'false');
        chip.setAttribute('data-dimension', dimension);
        chip.setAttribute('data-value', val);

        // Restore active state if previously selected
        if (activeChips[dimension].has(val)) {
            chip.classList.add('is-active');
            chip.setAttribute('aria-pressed', 'true');
        }

        chip.addEventListener('click', function () {
            onChipClick(chip, dimension, val);
        });

        container.appendChild(chip);
    });
}

/**
 * Handle a chip click: toggle active state and re-render results.
 *
 * @param {HTMLElement} chip
 * @param {string}      dimension
 * @param {string}      val
 */
function onChipClick(chip, dimension, val) {
    var isActive = chip.classList.toggle('is-active');
    chip.setAttribute('aria-pressed', isActive ? 'true' : 'false');

    if (isActive) {
        activeChips[dimension].add(val);
    } else {
        activeChips[dimension].delete(val);
    }

    renderResults();
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.7 — applyChipFilters: AND semantics across dimensions
//   Requirement 8.4
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Apply active chip filters to a records array using AND semantics across
 * dimensions and OR semantics within a dimension.
 *
 * A dimension is "active" when its Set has at least one value.
 * A record must match at least one active value in EACH active dimension.
 *
 * @param {Array<Object>} records
 * @returns {Array<Object>}
 */
function applyChipFilters(records) {
    if (!Array.isArray(records)) { return []; }

    return records.filter(function (r) {
        // Year dimension
        if (activeChips.year.size > 0) {
            var fy = String(r.fiscal_year || '').trim();
            if (!activeChips.year.has(fy)) { return false; }
        }
        // Agency dimension
        if (activeChips.agency.size > 0) {
            var ag = String(r.agency || '').trim();
            if (!activeChips.agency.has(ag)) { return false; }
        }
        // Sector dimension
        if (activeChips.sector.size > 0) {
            var sec = String(r.sector || '').trim();
            if (!activeChips.sector.has(sec)) { return false; }
        }
        return true;
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.8 — Search input handler — Requirement 8.3
// ─────────────────────────────────────────────────────────────────────────────

/** Debounce timer handle for search input. */
var searchDebounceTimer = null;

/**
 * Filter records by a search term against agency, program, and fiscal_year.
 * Case-insensitive substring match.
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

/**
 * Handle search input changes: debounce 300ms, then filter and re-render.
 */
function onSearchInput() {
    clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(function () {
        renderResults();
    }, 300);
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 14.9 — Render result cards — Requirement 8.6
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Escape a string for safe insertion as HTML text content.
 * (We use textContent for most fields, but this is available for attributes.)
 *
 * @param {string} str
 * @returns {string}
 */
function escapeAttr(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

/**
 * Render a single result card for a budget record.
 *
 * The Bookmark and Share buttons carry data-* attributes so that
 * bookmarks.js and share.js can read the record data without re-fetching.
 *
 * @param {Object} record
 * @returns {HTMLElement}
 */
function renderCard(record) {
    var agency          = String(record.agency          || '');
    var program         = String(record.program         || '');
    var fiscal_year     = String(record.fiscal_year     || '');
    var appropriation   = record.appropriation          !== undefined ? record.appropriation : '';
    var expenditure_class = String(record.expenditure_class || '');
    var sector          = String(record.sector          || '');

    var card = document.createElement('article');
    card.className = 'result-card';
    card.setAttribute('role', 'article');

    // Agency name
    var agencyEl = document.createElement('p');
    agencyEl.className = 'result-card__agency';
    agencyEl.textContent = agency;
    card.appendChild(agencyEl);

    // Program name
    var programEl = document.createElement('h2');
    programEl.className = 'result-card__program';
    programEl.textContent = program || '(No program name)';
    card.appendChild(programEl);

    // Meta row: fiscal year, expenditure class
    var metaEl = document.createElement('div');
    metaEl.className = 'result-card__meta';

    if (fiscal_year) {
        var fyItem = document.createElement('span');
        fyItem.className = 'result-card__meta-item';
        fyItem.innerHTML = '<span class="result-card__meta-label">FY:</span> ' +
            escapeAttr(fiscal_year);
        metaEl.appendChild(fyItem);
    }

    if (expenditure_class) {
        var ecItem = document.createElement('span');
        ecItem.className = 'result-card__meta-item';
        ecItem.innerHTML = '<span class="result-card__meta-label">Class:</span> ' +
            escapeAttr(expenditure_class);
        metaEl.appendChild(ecItem);
    }

    if (sector) {
        var secItem = document.createElement('span');
        secItem.className = 'result-card__meta-item';
        secItem.innerHTML = '<span class="result-card__meta-label">Sector:</span> ' +
            escapeAttr(sector);
        metaEl.appendChild(secItem);
    }

    card.appendChild(metaEl);

    // Amount
    var amountEl = document.createElement('p');
    amountEl.className = 'result-card__amount';
    amountEl.textContent = formatPeso(appropriation);
    card.appendChild(amountEl);

    // Action buttons
    var actionsEl = document.createElement('div');
    actionsEl.className = 'result-card__actions';

    // Bookmark button — calls bookmarkRecord(record) on click (Task 14.9)
    var bookmarkBtn = document.createElement('button');
    bookmarkBtn.type = 'button';
    bookmarkBtn.className = 'btn btn--bookmark';
    bookmarkBtn.setAttribute('aria-label', 'Bookmark ' + escapeAttr(program || agency));
    bookmarkBtn.setAttribute('data-agency',           escapeAttr(agency));
    bookmarkBtn.setAttribute('data-program',          escapeAttr(program));
    bookmarkBtn.setAttribute('data-fiscal-year',      escapeAttr(fiscal_year));
    bookmarkBtn.setAttribute('data-amount',           String(parseNumeric(appropriation)));
    bookmarkBtn.setAttribute('data-expenditure-class', escapeAttr(expenditure_class));
    bookmarkBtn.innerHTML = '&#9733; Bookmark';
    bookmarkBtn.addEventListener('click', function () {
        bookmarkRecord(record);
    });
    actionsEl.appendChild(bookmarkBtn);

    // Share button — calls shareRecord(record) on click (Task 14.9)
    var shareBtn = document.createElement('button');
    shareBtn.type = 'button';
    shareBtn.className = 'btn btn--share';
    shareBtn.setAttribute('aria-label', 'Share ' + escapeAttr(program || agency));
    shareBtn.setAttribute('data-agency',           escapeAttr(agency));
    shareBtn.setAttribute('data-program',          escapeAttr(program));
    shareBtn.setAttribute('data-fiscal-year',      escapeAttr(fiscal_year));
    shareBtn.setAttribute('data-amount',           String(parseNumeric(appropriation)));
    shareBtn.setAttribute('data-expenditure-class', escapeAttr(expenditure_class));
    shareBtn.innerHTML = '&#8679; Share';
    shareBtn.addEventListener('click', function () {
        shareRecord(record);
    });
    actionsEl.appendChild(shareBtn);

    card.appendChild(actionsEl);

    return card;
}

// ─────────────────────────────────────────────────────────────────────────────
// renderResults — combine chip filters + search, then paint cards
//   Tasks 14.9, 14.10 — Requirements 8.3, 8.4, 8.5, 8.6
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Apply all active filters (chips + search term) to window.civicData
 * and render the matching result cards (or the empty-state message).
 */
function renderResults() {
    var container  = document.getElementById('results-container');
    var emptyState = document.getElementById('empty-state');
    if (!container) { return; }

    var searchInput = document.getElementById('search-input');
    var term        = searchInput ? searchInput.value : '';

    // Step 1: apply chip filters
    var chipFiltered = applyChipFilters(window.civicData || []);

    // Step 2: apply search term
    var results = applySearch(chipFiltered, term);

    // Remove existing cards (keep the empty-state element in place)
    var existingCards = container.querySelectorAll('.result-card');
    existingCards.forEach(function (el) { el.remove(); });

    // Task 14.10: show empty state when no records match — Requirement 8.5
    if (results.length === 0) {
        if (emptyState) { emptyState.style.display = ''; }
        return;
    }

    if (emptyState) { emptyState.style.display = 'none'; }

    // Task 14.9: render each result as a card — Requirement 8.6
    var fragment = document.createDocumentFragment();
    results.forEach(function (record) {
        fragment.appendChild(renderCard(record));
    });
    container.insertBefore(fragment, emptyState || null);
}

// ─────────────────────────────────────────────────────────────────────────────
// DOMContentLoaded — wire everything up
// ─────────────────────────────────────────────────────────────────────────────

document.addEventListener('DOMContentLoaded', function () {

    // ── Show loading spinner (Requirement 8.2) ───────────────────────────────
    var spinner = document.getElementById('loading-spinner');
    if (spinner) {
        spinner.style.display = 'flex';
    }

    // ── Task 14.6: Fire five parallel fetch() calls (Requirement 8.2) ────────
    var fetchPromises = PRIORITY_SLUGS.map(fetchSlug);

    Promise.allSettled(fetchPromises).then(function (settledResults) {
        var results = settledResults.map(function (settled) {
            if (settled.status === 'fulfilled') {
                return settled.value;
            }
            return { slug: '(unknown)', error: String(settled.reason) };
        });

        var successes = results.filter(function (r) { return !r.error; });
        var failures  = results.filter(function (r) { return  r.error; });

        // ── Merge successful records into window.civicData ───────────────────
        window.civicData = successes.reduce(function (acc, r) {
            return acc.concat(r.records);
        }, []);

        // ── Hide the loading spinner ─────────────────────────────────────────
        if (spinner) {
            spinner.style.display = 'none';
        }

        // ── Task 14.11: Error banner on fetch failure (Requirement 8.7) ──────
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

        // Stale-data warning banner
        var staleResults = results.filter(function (r) { return r.stale === true; });
        if (staleResults.length > 0) {
            var timestamps = staleResults
                .map(function (r) { return r.cached_at; })
                .filter(Boolean);

            var timestampText = timestamps.length > 0
                ? 'Last cached: ' + timestamps[0]
                : 'cached timestamp unavailable';

            var staleMsg = 'Some data may be out of date (served from cache). ' + timestampText + '.';
            showBanner(createBanner(staleMsg, true, 'banner-stale-data'));
        }

        // ── Build filter chips from loaded data ──────────────────────────────
        buildChips('chips-year',   'year',   window.civicData, 'fiscal_year');
        buildChips('chips-agency', 'agency', window.civicData, 'agency');
        buildChips('chips-sector', 'sector', window.civicData, 'sector');

        // ── Initial render ───────────────────────────────────────────────────
        renderResults();

        // ── Wire up search input handler (Requirement 8.3) ───────────────────
        var searchInput = document.getElementById('search-input');
        if (searchInput) {
            searchInput.addEventListener('input', onSearchInput);
        }
    });
});
