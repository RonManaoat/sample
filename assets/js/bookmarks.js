/**
 * bookmarks.js — Client-side logic for bookmarks.php
 *
 * Handles:
 *   - Fetching and rendering bookmark cards (Tasks 15.2, 15.3)
 *   - Inline annotation editing with PUT request (Task 15.4)
 *   - Delete confirmation and DELETE request (Task 15.5)
 *   - Empty-state display (Task 15.6)
 *   - Bookmark notification email via EmailJS (Task 15.14)
 *
 * Requirements: 7.1, 7.2, 7.3, 7.5, 7.6, 7.7, 7.8, 7.9, 7.10, 7.11, 12.2, 12.3
 */

'use strict';

(function () {

    // -----------------------------------------------------------------------
    // DOM references
    // -----------------------------------------------------------------------

    var skeletonEl   = document.getElementById('bookmarks-skeleton');
    var containerEl  = document.getElementById('bookmarks-container');
    var emptyEl      = document.getElementById('bookmarks-empty');
    var errorBanner  = document.getElementById('error-banner');
    var deleteDialog = document.getElementById('delete-dialog');
    var dialogCancel = document.getElementById('dialog-cancel');
    var dialogConfirm= document.getElementById('dialog-confirm');

    // Pending delete state
    var pendingDeleteId   = null;
    var pendingDeleteCard = null;

    // -----------------------------------------------------------------------
    // Utility: show an error banner
    // -----------------------------------------------------------------------

    function showError(msg) {
        if (!errorBanner) { return; }
        errorBanner.textContent = msg;
        errorBanner.style.display = 'block';
        errorBanner.style.backgroundColor = 'var(--error-bg)';
        errorBanner.style.border = '1px solid #f4b8a0';
        errorBanner.style.borderRadius = '8px';
        errorBanner.style.padding = '0.875rem 1rem';
        errorBanner.style.marginBottom = '1rem';
        errorBanner.style.fontSize = '0.9375rem';
    }

    // -----------------------------------------------------------------------
    // Task 15.3 — Render a single bookmark card
    // -----------------------------------------------------------------------

    /**
     * Build and return a bookmark card DOM element.
     *
     * @param {Object} bm  Bookmark object from the API.
     * @returns {HTMLElement}
     */
    function buildCard(bm) {
        var card = document.createElement('div');
        card.className = 'bookmark-card';
        card.setAttribute('role', 'listitem');
        card.dataset.id = bm.id;

        // Agency name
        var agencyEl = document.createElement('p');
        agencyEl.className = 'bookmark-card__agency';
        agencyEl.textContent = bm.agency || '(Unknown Agency)';
        card.appendChild(agencyEl);

        // Meta badges: fiscal year + expenditure class
        var metaEl = document.createElement('div');
        metaEl.className = 'bookmark-card__meta';

        if (bm.fiscal_year) {
            var fyBadge = document.createElement('span');
            fyBadge.className = 'bookmark-card__badge';
            fyBadge.textContent = 'FY ' + bm.fiscal_year;
            metaEl.appendChild(fyBadge);
        }

        if (bm.expenditure_class) {
            var ecBadge = document.createElement('span');
            ecBadge.className = 'bookmark-card__badge';
            ecBadge.textContent = bm.expenditure_class;
            metaEl.appendChild(ecBadge);
        }

        card.appendChild(metaEl);

        // Amount — formatted as Philippine Peso
        var amountEl = document.createElement('p');
        amountEl.className = 'bookmark-card__amount';
        var rawAmount = bm.amount !== null && bm.amount !== undefined ? parseFloat(bm.amount) : 0;
        amountEl.textContent = (typeof formatPeso === 'function') ? formatPeso(rawAmount) : '₱' + rawAmount.toFixed(2);
        card.appendChild(amountEl);

        // Annotation display
        var annotationDisplay = document.createElement('p');
        annotationDisplay.className = 'bookmark-card__annotation';
        if (bm.annotation && bm.annotation.trim() !== '') {
            annotationDisplay.textContent = bm.annotation;
        } else {
            annotationDisplay.textContent = 'No annotation yet.';
            annotationDisplay.classList.add('bookmark-card__annotation--placeholder');
        }
        annotationDisplay.dataset.role = 'annotation-display';
        card.appendChild(annotationDisplay);

        // Task 15.4 — Inline annotation editor
        var editorEl = document.createElement('div');
        editorEl.className = 'annotation-editor';

        var textarea = document.createElement('textarea');
        textarea.className = 'annotation-editor__textarea';
        textarea.placeholder = 'Add a note about this bookmark…';
        textarea.value = bm.annotation || '';
        textarea.setAttribute('aria-label', 'Annotation for ' + (bm.agency || 'bookmark'));
        editorEl.appendChild(textarea);

        var actionsEl = document.createElement('div');
        actionsEl.className = 'annotation-editor__actions';

        var saveBtn = document.createElement('button');
        saveBtn.type = 'button';
        saveBtn.className = 'btn btn--primary btn--sm';
        saveBtn.textContent = 'Save Note';
        actionsEl.appendChild(saveBtn);

        var feedbackEl = document.createElement('span');
        feedbackEl.className = 'inline-msg';
        feedbackEl.setAttribute('aria-live', 'polite');
        actionsEl.appendChild(feedbackEl);

        editorEl.appendChild(actionsEl);
        card.appendChild(editorEl);

        // Task 15.5 — Delete button
        var deleteBtn = document.createElement('button');
        deleteBtn.type = 'button';
        deleteBtn.className = 'btn btn--danger btn--sm';
        deleteBtn.textContent = 'Delete';
        deleteBtn.setAttribute('aria-label', 'Delete bookmark for ' + (bm.agency || 'this record'));
        card.appendChild(deleteBtn);

        // ── Event: save annotation ──
        saveBtn.addEventListener('click', function () {
            var newAnnotation = textarea.value;
            saveBtn.disabled = true;
            feedbackEl.textContent = '';
            feedbackEl.className = 'inline-msg';

            // Task 15.4: PUT request with CSRF token
            fetch('/api/bookmarks.php', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.csrfToken || ''
                },
                body: JSON.stringify({ id: bm.id, annotation: newAnnotation })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (result.ok) {
                    // Update the annotation display
                    var savedAnnotation = result.data.annotation || '';
                    if (savedAnnotation.trim() !== '') {
                        annotationDisplay.textContent = savedAnnotation;
                        annotationDisplay.classList.remove('bookmark-card__annotation--placeholder');
                    } else {
                        annotationDisplay.textContent = 'No annotation yet.';
                        annotationDisplay.classList.add('bookmark-card__annotation--placeholder');
                    }
                    bm.annotation = savedAnnotation;
                    feedbackEl.textContent = 'Saved!';
                    feedbackEl.className = 'inline-msg inline-msg--success';
                } else {
                    // Task 15.4: on failure, display error and restore previous annotation
                    textarea.value = bm.annotation || '';
                    feedbackEl.textContent = result.data.error || 'Failed to save annotation.';
                    feedbackEl.className = 'inline-msg inline-msg--error';
                }
            })
            .catch(function () {
                textarea.value = bm.annotation || '';
                feedbackEl.textContent = 'Network error. Please try again.';
                feedbackEl.className = 'inline-msg inline-msg--error';
            })
            .finally(function () {
                saveBtn.disabled = false;
                // Clear feedback after 3 seconds
                setTimeout(function () {
                    feedbackEl.textContent = '';
                    feedbackEl.className = 'inline-msg';
                }, 3000);
            });
        });

        // ── Event: delete bookmark ──
        deleteBtn.addEventListener('click', function () {
            pendingDeleteId   = bm.id;
            pendingDeleteCard = card;
            // Task 15.5: show confirmation dialog — Requirement 14.6
            if (deleteDialog) {
                deleteDialog.classList.add('is-open');
                if (dialogConfirm) { dialogConfirm.focus(); }
            }
        });

        return card;
    }

    // -----------------------------------------------------------------------
    // Task 15.2 — Replace skeleton with cards (or empty state)
    // -----------------------------------------------------------------------

    function renderBookmarks(bookmarks) {
        // Hide skeleton
        if (skeletonEl) { skeletonEl.style.display = 'none'; }

        if (!bookmarks || bookmarks.length === 0) {
            // Task 15.6: empty state — Requirement 14.7
            if (emptyEl) { emptyEl.style.display = 'block'; }
            if (containerEl) { containerEl.style.display = 'none'; }
            return;
        }

        if (containerEl) {
            containerEl.innerHTML = '';
            bookmarks.forEach(function (bm) {
                containerEl.appendChild(buildCard(bm));
            });
            containerEl.style.display = 'grid';
        }

        if (emptyEl) { emptyEl.style.display = 'none'; }
    }

    // -----------------------------------------------------------------------
    // Fetch bookmarks from the API on page load
    // -----------------------------------------------------------------------

    function loadBookmarks() {
        fetch('/api/bookmarks.php', {
            method: 'GET',
            headers: { 'X-CSRF-Token': window.csrfToken || '' }
        })
        .then(function (res) {
            if (!res.ok) { throw new Error('HTTP ' + res.status); }
            return res.json();
        })
        .then(function (data) {
            renderBookmarks(data.bookmarks || []);
        })
        .catch(function (err) {
            if (skeletonEl) { skeletonEl.style.display = 'none'; }
            showError('Failed to load bookmarks. Please refresh the page.');
        });
    }

    // -----------------------------------------------------------------------
    // Task 15.5 — Delete dialog event handlers
    // -----------------------------------------------------------------------

    if (dialogCancel) {
        dialogCancel.addEventListener('click', function () {
            // Requirement 7.10: cancel → no action
            pendingDeleteId   = null;
            pendingDeleteCard = null;
            if (deleteDialog) { deleteDialog.classList.remove('is-open'); }
        });
    }

    if (dialogConfirm) {
        dialogConfirm.addEventListener('click', function () {
            if (pendingDeleteId === null) { return; }

            var idToDelete   = pendingDeleteId;
            var cardToRemove = pendingDeleteCard;

            pendingDeleteId   = null;
            pendingDeleteCard = null;
            if (deleteDialog) { deleteDialog.classList.remove('is-open'); }

            dialogConfirm.disabled = true;

            // Task 15.5: DELETE request with CSRF token
            fetch('/api/bookmarks.php', {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.csrfToken || ''
                },
                body: JSON.stringify({ id: idToDelete })
            })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
                if (result.ok) {
                    // Remove the card from the UI
                    if (cardToRemove && cardToRemove.parentNode) {
                        cardToRemove.parentNode.removeChild(cardToRemove);
                    }
                    // If no cards remain, show empty state
                    if (containerEl && containerEl.children.length === 0) {
                        containerEl.style.display = 'none';
                        if (emptyEl) { emptyEl.style.display = 'block'; }
                    }
                } else {
                    showError(result.data.error || 'Failed to delete bookmark.');
                }
            })
            .catch(function () {
                showError('Network error. Please try again.');
            })
            .finally(function () {
                dialogConfirm.disabled = false;
            });
        });
    }

    // Close dialog on overlay click
    if (deleteDialog) {
        deleteDialog.addEventListener('click', function (e) {
            if (e.target === deleteDialog) {
                pendingDeleteId   = null;
                pendingDeleteCard = null;
                deleteDialog.classList.remove('is-open');
            }
        });
    }

    // -----------------------------------------------------------------------
    // Task 15.14 — Bookmark notification email via EmailJS
    // -----------------------------------------------------------------------

    /**
     * Send a bookmark confirmation email if the user's preference is enabled.
     *
     * Called after a successful POST to api/bookmarks.php.
     *
     * @param {Object} bookmark  The newly created bookmark object.
     */
    function maybeSendBookmarkNotification(bookmark) {
        // Task 15.14: check window.notifyBookmarks preference
        if (!window.notifyBookmarks) { return; }

        // Ensure EmailJS is initialized and sendBookmarkNotification is available
        if (typeof sendBookmarkNotification === 'function') {
            var user = window.currentUser || {};
            sendBookmarkNotification(user, bookmark);
        } else if (window.emailjs && window.EMAILJS_SERVICE_ID && window.EMAILJS_TEMPLATE_BOOKMARK) {
            // Fallback: call EmailJS directly
            window.emailjs.send(
                window.EMAILJS_SERVICE_ID,
                window.EMAILJS_TEMPLATE_BOOKMARK,
                {
                    to_email:    (window.currentUser || {}).email || '',
                    agency:      bookmark.agency || '',
                    amount:      (typeof formatPeso === 'function') ? formatPeso(parseFloat(bookmark.amount || 0)) : bookmark.amount,
                    fiscal_year: bookmark.fiscal_year || ''
                }
            ).catch(function () {
                // Email failure is non-fatal — do not surface to user
            });
        }
    }

    /**
     * Public API: create a bookmark from the search/dashboard page.
     * Called by search.js / dashboard.js when the Bookmark button is clicked.
     *
     * @param {Object} record  Budget record to bookmark.
     * @returns {Promise}
     */
    window.createBookmark = function (record) {
        return fetch('/api/bookmarks.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': window.csrfToken || ''
            },
            body: JSON.stringify({
                agency:           record.agency           || '',
                program:          record.program          || '',
                fiscal_year:      record.fiscal_year      || '',
                amount:           record.amount           || record.appropriation || 0,
                expenditure_class:record.expenditure_class|| '',
                annotation:       ''
            })
        })
        .then(function (res) {
            return res.json().then(function (data) {
                if (!res.ok) {
                    throw Object.assign(new Error(data.error || 'Failed to create bookmark'), { status: res.status, data: data });
                }
                // Task 15.14: trigger notification email on success
                maybeSendBookmarkNotification(data.bookmark || {});
                return data;
            });
        });
    };

    // -----------------------------------------------------------------------
    // Initialise on DOMContentLoaded
    // -----------------------------------------------------------------------

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', loadBookmarks);
    } else {
        loadBookmarks();
    }

}());
