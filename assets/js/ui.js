/**
 * UI Utilities — assets/js/ui.js
 *
 * Task 20.10: Skeleton loader show/hide functions, navbar hamburger toggle,
 * sidebar toggle, and confirmation dialog show/confirm/cancel functions.
 *
 * Task 20.11: Confirmation dialog used for all destructive actions (delete
 * bookmark, remove data source) — calls the appropriate callback on confirm
 * or cancels on dismiss.
 *
 * Requirements: 14.5, 14.6, 14.9
 */

'use strict';

var CivicUI = (function () {

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 20.10 — Skeleton Loader Show/Hide
    // Requirement 14.5: Animated skeleton loader placeholders
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Show skeleton loader elements within a container.
     *
     * @param {string|HTMLElement} containerOrId - Element or element ID containing skeletons.
     */
    function showSkeleton(containerOrId) {
        var el = typeof containerOrId === 'string'
            ? document.getElementById(containerOrId)
            : containerOrId;

        if (el) {
            el.style.display = '';
            el.classList.remove('is-hidden');
            el.setAttribute('aria-busy', 'true');
        }
    }

    /**
     * Hide skeleton loader elements within a container.
     *
     * @param {string|HTMLElement} containerOrId - Element or element ID containing skeletons.
     */
    function hideSkeleton(containerOrId) {
        var el = typeof containerOrId === 'string'
            ? document.getElementById(containerOrId)
            : containerOrId;

        if (el) {
            el.style.display = 'none';
            el.classList.add('is-hidden');
            el.setAttribute('aria-busy', 'false');
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 20.10 — Navbar Hamburger Toggle
    // Requirement 14.9: Below 768px, hide navbar links and show hamburger;
    // toggle visibility on click
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Initialize the navbar hamburger toggle.
     * Binds click event to the hamburger button to show/hide the navbar links.
     */
    function initHamburgerToggle() {
        var btn  = document.getElementById('navbar-hamburger');
        var menu = document.getElementById('navbar-right');

        if (!btn || !menu) { return; }

        // Prevent duplicate bindings
        if (btn.getAttribute('data-hamburger-bound')) { return; }
        btn.setAttribute('data-hamburger-bound', '1');

        btn.addEventListener('click', function () {
            var isOpen = menu.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        // Close menu when clicking outside on mobile
        document.addEventListener('click', function (e) {
            if (!btn.contains(e.target) && !menu.contains(e.target)) {
                menu.classList.remove('is-open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 20.10 — Sidebar Toggle
    // Requirement 14.9 / 4.12: Collapse sidebar on mobile, show toggle button
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Initialize the sidebar toggle for mobile viewports.
     * Binds click event to the sidebar toggle button.
     */
    function initSidebarToggle() {
        var toggleBtn = document.getElementById('sidebar-toggle');
        var sidebar   = document.getElementById('sidebar');

        if (!toggleBtn || !sidebar) { return; }

        // Prevent duplicate bindings
        if (toggleBtn.getAttribute('data-sidebar-bound')) { return; }
        toggleBtn.setAttribute('data-sidebar-bound', '1');

        toggleBtn.addEventListener('click', function () {
            var isOpen = sidebar.classList.toggle('is-open');
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Task 20.10 & 20.11 — Confirmation Dialog
    // Requirement 14.6: Confirmation dialog for all destructive actions
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Internal state for the confirmation dialog.
     */
    var _dialogState = {
        onConfirm: null,
        onCancel:  null,
        overlayEl: null,
        initialized: false
    };

    /**
     * Get or create the confirmation dialog overlay element.
     * If a dialog with id="confirm-dialog" exists in the DOM, use it.
     * Otherwise, create one dynamically.
     *
     * @returns {HTMLElement} The dialog overlay element.
     */
    function getDialogOverlay() {
        if (_dialogState.overlayEl) {
            return _dialogState.overlayEl;
        }

        // Check for existing dialog in the DOM
        var existing = document.getElementById('confirm-dialog');
        if (existing) {
            _dialogState.overlayEl = existing;
            return existing;
        }

        // Create the dialog dynamically
        var overlay = document.createElement('div');
        overlay.className = 'dialog-overlay';
        overlay.id = 'confirm-dialog';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'confirm-dialog-title');

        overlay.innerHTML =
            '<div class="dialog">' +
                '<p class="dialog__title" id="confirm-dialog-title">Confirm Action</p>' +
                '<p class="dialog__body" id="confirm-dialog-body">Are you sure you want to proceed?</p>' +
                '<div class="dialog__actions">' +
                    '<button type="button" class="btn btn--secondary" id="confirm-dialog-cancel">Cancel</button>' +
                    '<button type="button" class="btn btn--destructive" id="confirm-dialog-confirm">Confirm</button>' +
                '</div>' +
            '</div>';

        document.body.appendChild(overlay);
        _dialogState.overlayEl = overlay;
        return overlay;
    }

    /**
     * Initialize dialog event listeners (called once).
     */
    function initDialogListeners() {
        if (_dialogState.initialized) { return; }
        _dialogState.initialized = true;

        // Use event delegation on the body for dialog buttons
        document.addEventListener('click', function (e) {
            var overlay = _dialogState.overlayEl;
            if (!overlay || !overlay.classList.contains('is-open')) { return; }

            var target = e.target;

            // Cancel button clicked
            if (target.id === 'confirm-dialog-cancel' || target.id === 'dialog-cancel') {
                dismissDialog();
                return;
            }

            // Confirm button clicked
            if (target.id === 'confirm-dialog-confirm' || target.id === 'dialog-confirm') {
                var callback = _dialogState.onConfirm;
                dismissDialog();
                if (typeof callback === 'function') {
                    callback();
                }
                return;
            }

            // Click on overlay background (outside dialog box) → dismiss
            if (target === overlay) {
                dismissDialog();
            }
        });

        // Escape key closes the dialog
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                var overlay = _dialogState.overlayEl;
                if (overlay && overlay.classList.contains('is-open')) {
                    dismissDialog();
                }
            }
        });
    }

    /**
     * Show the confirmation dialog.
     *
     * Task 20.11: Used for all destructive actions (delete bookmark, remove
     * data source). Calls the appropriate callback on confirm or cancels on dismiss.
     *
     * @param {Object}   options
     * @param {string}   options.title     - Dialog title text.
     * @param {string}   options.message   - Dialog body message.
     * @param {string}   [options.confirmText='Confirm'] - Text for the confirm button.
     * @param {string}   [options.cancelText='Cancel']   - Text for the cancel button.
     * @param {Function} options.onConfirm - Callback invoked when the user confirms.
     * @param {Function} [options.onCancel] - Callback invoked when the user cancels.
     */
    function showConfirmDialog(options) {
        options = options || {};

        var overlay = getDialogOverlay();
        initDialogListeners();

        // Store callbacks
        _dialogState.onConfirm = options.onConfirm || null;
        _dialogState.onCancel  = options.onCancel  || null;

        // Update dialog content
        var titleEl   = overlay.querySelector('.dialog__title') ||
                        document.getElementById('confirm-dialog-title');
        var bodyEl    = overlay.querySelector('.dialog__body') ||
                        document.getElementById('confirm-dialog-body');
        var confirmBtn = overlay.querySelector('#confirm-dialog-confirm') ||
                         overlay.querySelector('#dialog-confirm');
        var cancelBtn  = overlay.querySelector('#confirm-dialog-cancel') ||
                         overlay.querySelector('#dialog-cancel');

        if (titleEl)   { titleEl.textContent   = options.title   || 'Confirm Action'; }
        if (bodyEl)    { bodyEl.textContent     = options.message || 'Are you sure you want to proceed?'; }
        if (confirmBtn) { confirmBtn.textContent = options.confirmText || 'Confirm'; }
        if (cancelBtn)  { cancelBtn.textContent  = options.cancelText  || 'Cancel'; }

        // Show the overlay
        overlay.classList.add('is-open');

        // Focus the confirm button for accessibility
        if (confirmBtn) {
            setTimeout(function () { confirmBtn.focus(); }, 50);
        }
    }

    /**
     * Dismiss (close) the confirmation dialog and invoke the cancel callback.
     */
    function dismissDialog() {
        var overlay = _dialogState.overlayEl;
        if (overlay) {
            overlay.classList.remove('is-open');
        }

        var cancelCallback = _dialogState.onCancel;
        _dialogState.onConfirm = null;
        _dialogState.onCancel  = null;

        if (typeof cancelCallback === 'function') {
            cancelCallback();
        }
    }

    /**
     * Programmatically confirm the dialog (trigger the confirm callback).
     */
    function confirmDialog() {
        var callback = _dialogState.onConfirm;
        dismissDialog();
        if (typeof callback === 'function') {
            callback();
        }
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Auto-initialization on DOMContentLoaded
    // ═══════════════════════════════════════════════════════════════════════════

    function init() {
        initHamburgerToggle();
        initSidebarToggle();
        initDialogListeners();
        getDialogOverlay(); // Ensure dialog element exists
    }

    // Initialize when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Public API
    // ═══════════════════════════════════════════════════════════════════════════

    return {
        showSkeleton:      showSkeleton,
        hideSkeleton:      hideSkeleton,
        initHamburger:     initHamburgerToggle,
        initSidebar:       initSidebarToggle,
        showConfirmDialog: showConfirmDialog,
        dismissDialog:     dismissDialog,
        confirmDialog:     confirmDialog
    };

})();

// Expose globally for use by other scripts
window.CivicUI = CivicUI;
