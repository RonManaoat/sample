/**
 * Admin Panel JavaScript — assets/js/admin.js
 *
 * Task 18.7: Table rendering, add-source form submission, remove confirmation
 * dialog, active/inactive toggle, and force-refresh button logic.
 *
 * Task 18.8: Remove button confirmation dialog showing source label and slug.
 * Task 18.9: Force Refresh sends POST to api/cache.php and displays result.
 *
 * Requirements: 11.3, 11.4, 11.5, 11.6, 11.7, 11.8, 11.9, 13.6, 13.7, 14.6, 14.7
 */

'use strict';

(function () {

    // ═══════════════════════════════════════════════════════════════════════════
    // Utility: Show admin message banner
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Display a success or error message in the admin message banner.
     *
     * @param {string} text    - Message text to display.
     * @param {string} type    - 'success' or 'error'.
     * @param {number} [duration=4000] - Auto-hide duration in ms (0 = no auto-hide).
     */
    function showMessage(text, type, duration) {
        var el = document.getElementById('admin-message');
        if (!el) { return; }

        el.textContent = text;
        el.className = 'admin-message admin-message--' + type;
        el.style.display = 'block';

        if (duration !== 0) {
            setTimeout(function () {
                el.style.display = 'none';
            }, duration || 4000);
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 18.7: User active/inactive toggle
    // Requirement 11.3: Active/inactive toggle for users
    // ═══════════════════════════════════════════════════════════════════════════

    function initUserToggles() {
        var toggles = document.querySelectorAll('.user-active-toggle');

        toggles.forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                var userId   = this.getAttribute('data-user-id');
                var isActive = this.checked ? 1 : 0;

                fetch('/api/admin.php', {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': window.CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        type: 'user',
                        id: parseInt(userId, 10),
                        is_active: isActive
                    })
                })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('Failed to update user status');
                    }
                    return res.json();
                })
                .then(function (data) {
                    showMessage('User status updated.', 'success');
                })
                .catch(function (err) {
                    // Revert the toggle on failure
                    toggle.checked = !toggle.checked;
                    showMessage('Failed to update user status.', 'error');
                });
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 18.7: Data source active/inactive toggle
    // Requirement 11.4: Active/inactive toggle for data sources
    // ═══════════════════════════════════════════════════════════════════════════

    function initSourceToggles() {
        var toggles = document.querySelectorAll('.source-active-toggle');

        toggles.forEach(function (toggle) {
            toggle.addEventListener('change', function () {
                var sourceId = this.getAttribute('data-source-id');
                var isActive = this.checked ? 1 : 0;

                fetch('/api/admin.php', {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': window.CSRF_TOKEN
                    },
                    body: JSON.stringify({
                        type: 'source',
                        id: parseInt(sourceId, 10),
                        is_active: isActive
                    })
                })
                .then(function (res) {
                    if (!res.ok) {
                        throw new Error('Failed to update source status');
                    }
                    return res.json();
                })
                .then(function (data) {
                    showMessage('Data source status updated.', 'success');
                })
                .catch(function (err) {
                    // Revert the toggle on failure
                    toggle.checked = !toggle.checked;
                    showMessage('Failed to update data source status.', 'error');
                });
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 18.8: Remove button with confirmation dialog
    // Requirement 11.6: Confirmation dialog showing source label and slug;
    // on confirm → DELETE; on cancel → close dialog, take no action
    // ═══════════════════════════════════════════════════════════════════════════

    function initRemoveButtons() {
        var buttons = document.querySelectorAll('.remove-source-btn');

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var sourceId    = this.getAttribute('data-source-id');
                var sourceLabel = this.getAttribute('data-source-label');
                var sourceSlug  = this.getAttribute('data-source-slug');

                // Show confirmation dialog using CivicUI (Requirement 14.6)
                CivicUI.showConfirmDialog({
                    title: 'Remove Data Source',
                    message: 'Are you sure you want to remove "' + sourceLabel + '" (' + sourceSlug + ')?',
                    confirmText: 'Remove',
                    cancelText: 'Cancel',
                    onConfirm: function () {
                        // Send DELETE request to api/admin.php
                        fetch('/api/admin.php', {
                            method: 'DELETE',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': window.CSRF_TOKEN
                            },
                            body: JSON.stringify({
                                id: parseInt(sourceId, 10)
                            })
                        })
                        .then(function (res) {
                            if (!res.ok) {
                                throw new Error('Failed to remove data source');
                            }
                            return res.json();
                        })
                        .then(function (data) {
                            // Remove the row from the table
                            var row = document.querySelector('tr[data-source-id="' + sourceId + '"]');
                            if (row) {
                                row.remove();
                            }

                            // Check if table is now empty and show empty state
                            var tbody = document.getElementById('sources-tbody');
                            if (tbody && tbody.querySelectorAll('tr:not(.empty-state-row)').length === 0) {
                                tbody.innerHTML = '<tr class="empty-state-row"><td colspan="6" class="empty-state">No data sources configured.</td></tr>';
                            }

                            showMessage('Data source "' + sourceLabel + '" removed.', 'success');
                        })
                        .catch(function (err) {
                            showMessage('Failed to remove data source.', 'error');
                        });
                    },
                    onCancel: function () {
                        // Do nothing — dialog closes automatically
                    }
                });
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 18.9: Force Refresh button
    // Requirement 11.7: Send POST to api/cache.php and display result
    // ═══════════════════════════════════════════════════════════════════════════

    function initForceRefreshButtons() {
        var buttons = document.querySelectorAll('.force-refresh-btn');

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var slug = this.getAttribute('data-slug');
                var button = this;

                // Disable button during request
                button.disabled = true;
                button.textContent = 'Refreshing…';

                fetch('/api/cache.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': window.CSRF_TOKEN
                    },
                    body: JSON.stringify({ slug: slug })
                })
                .then(function (res) {
                    if (!res.ok) {
                        return res.json().then(function (data) {
                            throw new Error(data.error || 'Failed to refresh cache');
                        });
                    }
                    return res.json();
                })
                .then(function (data) {
                    showMessage('Cache refreshed for "' + slug + '" — ' + data.records_count + ' records fetched.', 'success');

                    // Update the row's last-fetched and status cells
                    var row = button.closest('tr');
                    if (row) {
                        var cells = row.querySelectorAll('td');
                        // cells[3] = last fetched, cells[4] = status
                        if (cells[3]) {
                            cells[3].textContent = data.fetched_at || 'Just now';
                        }
                        if (cells[4]) {
                            cells[4].innerHTML = '<span class="status-badge status-badge--ok">ok</span>';
                        }
                    }
                })
                .catch(function (err) {
                    showMessage('Cache refresh failed: ' + err.message, 'error');
                })
                .finally(function () {
                    button.disabled = false;
                    button.textContent = 'Force Refresh';
                });
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 18.4 / 18.7: Add Data Source form submission
    // Requirement 11.5: Form with label and slug fields; POST to api/admin.php
    // ═══════════════════════════════════════════════════════════════════════════

    function initAddSourceForm() {
        var form = document.getElementById('add-source-form');
        if (!form) { return; }

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            var labelInput = document.getElementById('source-label');
            var slugInput  = document.getElementById('source-slug');
            var label = (labelInput.value || '').trim();
            var slug  = (slugInput.value || '').trim();

            if (!label || !slug) {
                showMessage('Please fill in both label and slug fields.', 'error');
                return;
            }

            fetch('/api/admin.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.CSRF_TOKEN
                },
                body: JSON.stringify({ label: label, slug: slug })
            })
            .then(function (res) {
                if (!res.ok) {
                    return res.json().then(function (data) {
                        throw new Error(data.error || 'Failed to add data source');
                    });
                }
                return res.json();
            })
            .then(function (data) {
                var source = data.source;

                // Remove empty-state row if present
                var emptyRow = document.querySelector('#sources-tbody .empty-state-row');
                if (emptyRow) {
                    emptyRow.remove();
                }

                // Append new row to the data sources table
                var tbody = document.getElementById('sources-tbody');
                var tr = document.createElement('tr');
                tr.setAttribute('data-source-id', source.id);
                tr.innerHTML =
                    '<td>' + escapeHtml(source.label) + '</td>' +
                    '<td><code>' + escapeHtml(source.slug) + '</code></td>' +
                    '<td>' +
                        '<label class="toggle-switch" aria-label="Toggle active status for ' + escapeHtml(source.label) + '">' +
                            '<input type="checkbox" class="source-active-toggle" data-source-id="' + source.id + '" checked>' +
                            '<span class="toggle-slider"></span>' +
                        '</label>' +
                    '</td>' +
                    '<td>Never</td>' +
                    '<td><span class="status-badge status-badge--never">never</span></td>' +
                    '<td>' +
                        '<button type="button" class="btn btn--secondary force-refresh-btn" data-slug="' + escapeHtml(source.slug) + '">Force Refresh</button> ' +
                        '<button type="button" class="btn btn--danger remove-source-btn" data-source-id="' + source.id + '" data-source-label="' + escapeHtml(source.label) + '" data-source-slug="' + escapeHtml(source.slug) + '">Remove</button>' +
                    '</td>';

                tbody.appendChild(tr);

                // Bind events to the new row's buttons and toggle
                var newToggle = tr.querySelector('.source-active-toggle');
                if (newToggle) {
                    bindSourceToggle(newToggle);
                }
                var newRefreshBtn = tr.querySelector('.force-refresh-btn');
                if (newRefreshBtn) {
                    bindForceRefreshButton(newRefreshBtn);
                }
                var newRemoveBtn = tr.querySelector('.remove-source-btn');
                if (newRemoveBtn) {
                    bindRemoveButton(newRemoveBtn);
                }

                // Clear the form
                labelInput.value = '';
                slugInput.value  = '';

                showMessage('Data source "' + source.label + '" added successfully.', 'success');
            })
            .catch(function (err) {
                showMessage(err.message, 'error');
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Individual element binding helpers (for dynamically added rows)
    // ═══════════════════════════════════════════════════════════════════════════

    function bindSourceToggle(toggle) {
        toggle.addEventListener('change', function () {
            var sourceId = this.getAttribute('data-source-id');
            var isActive = this.checked ? 1 : 0;

            fetch('/api/admin.php', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.CSRF_TOKEN
                },
                body: JSON.stringify({
                    type: 'source',
                    id: parseInt(sourceId, 10),
                    is_active: isActive
                })
            })
            .then(function (res) {
                if (!res.ok) { throw new Error('Failed'); }
                return res.json();
            })
            .then(function () {
                showMessage('Data source status updated.', 'success');
            })
            .catch(function () {
                toggle.checked = !toggle.checked;
                showMessage('Failed to update data source status.', 'error');
            });
        });
    }

    function bindForceRefreshButton(btn) {
        btn.addEventListener('click', function () {
            var slug = this.getAttribute('data-slug');
            var button = this;

            button.disabled = true;
            button.textContent = 'Refreshing…';

            fetch('/api/cache.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.CSRF_TOKEN
                },
                body: JSON.stringify({ slug: slug })
            })
            .then(function (res) {
                if (!res.ok) {
                    return res.json().then(function (data) {
                        throw new Error(data.error || 'Failed to refresh cache');
                    });
                }
                return res.json();
            })
            .then(function (data) {
                showMessage('Cache refreshed for "' + slug + '" — ' + data.records_count + ' records fetched.', 'success');

                var row = button.closest('tr');
                if (row) {
                    var cells = row.querySelectorAll('td');
                    if (cells[3]) { cells[3].textContent = data.fetched_at || 'Just now'; }
                    if (cells[4]) { cells[4].innerHTML = '<span class="status-badge status-badge--ok">ok</span>'; }
                }
            })
            .catch(function (err) {
                showMessage('Cache refresh failed: ' + err.message, 'error');
            })
            .finally(function () {
                button.disabled = false;
                button.textContent = 'Force Refresh';
            });
        });
    }

    function bindRemoveButton(btn) {
        btn.addEventListener('click', function () {
            var sourceId    = this.getAttribute('data-source-id');
            var sourceLabel = this.getAttribute('data-source-label');
            var sourceSlug  = this.getAttribute('data-source-slug');

            CivicUI.showConfirmDialog({
                title: 'Remove Data Source',
                message: 'Are you sure you want to remove "' + sourceLabel + '" (' + sourceSlug + ')?',
                confirmText: 'Remove',
                cancelText: 'Cancel',
                onConfirm: function () {
                    fetch('/api/admin.php', {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': window.CSRF_TOKEN
                        },
                        body: JSON.stringify({ id: parseInt(sourceId, 10) })
                    })
                    .then(function (res) {
                        if (!res.ok) { throw new Error('Failed to remove data source'); }
                        return res.json();
                    })
                    .then(function () {
                        var row = document.querySelector('tr[data-source-id="' + sourceId + '"]');
                        if (row) { row.remove(); }

                        var tbody = document.getElementById('sources-tbody');
                        if (tbody && tbody.querySelectorAll('tr:not(.empty-state-row)').length === 0) {
                            tbody.innerHTML = '<tr class="empty-state-row"><td colspan="6" class="empty-state">No data sources configured.</td></tr>';
                        }

                        showMessage('Data source "' + sourceLabel + '" removed.', 'success');
                    })
                    .catch(function () {
                        showMessage('Failed to remove data source.', 'error');
                    });
                },
                onCancel: function () {
                    // Do nothing
                }
            });
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Utility: Escape HTML for safe insertion into innerHTML
    // ═══════════════════════════════════════════════════════════════════════════

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str || ''));
        return div.innerHTML;
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Initialize on DOMContentLoaded
    // ═══════════════════════════════════════════════════════════════════════════

    function init() {
        initUserToggles();
        initSourceToggles();
        initRemoveButtons();
        initForceRefreshButtons();
        initAddSourceForm();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
