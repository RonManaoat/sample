/**
 * Share Modal — assets/js/share.js
 *
 * Handles the share modal lifecycle:
 *   - Opens when the Share button is clicked (Task 16.8)
 *   - Sends POST to api/share.php on "Create Link" click (Task 16.9)
 *   - Copies the shareable URL to clipboard on "Copy Link" click (Task 16.10)
 *   - Sends a share notification email via EmailJS (Task 16.11)
 *
 * Expects the following globals to be injected by the PHP page:
 *   window.csrfToken          — per-session CSRF token
 *   window.emailjsPublicKey   — EmailJS public key (for initialization)
 *   window.emailjsServiceId   — EmailJS service ID
 *   window.emailjsTemplateShare — EmailJS share template ID
 *
 * Requirements: 9.1, 9.2, 9.3, 9.4, 9.5, 9.6, 9.7
 */

(function () {
    'use strict';

    // -------------------------------------------------------------------------
    // Modal HTML template
    // Injected once into the DOM on first use.
    // -------------------------------------------------------------------------
    var MODAL_HTML = [
        '<div id="share-modal-overlay" class="share-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="share-modal-title" hidden>',
        '  <div class="share-modal">',
        '    <div class="share-modal__header">',
        '      <h2 class="share-modal__title" id="share-modal-title">Share Budget Record</h2>',
        '      <button type="button" class="share-modal__close" id="share-modal-close" aria-label="Close share modal">&times;</button>',
        '    </div>',
        '    <div class="share-modal__body">',
        '      <!-- Record details (Task 16.8) -->',
        '      <div class="share-modal__record" id="share-modal-record">',
        '        <div class="share-modal__field">',
        '          <span class="share-modal__label">Agency</span>',
        '          <span class="share-modal__value" id="share-modal-agency"></span>',
        '        </div>',
        '        <div class="share-modal__field">',
        '          <span class="share-modal__label">Program</span>',
        '          <span class="share-modal__value" id="share-modal-program"></span>',
        '        </div>',
        '        <div class="share-modal__field">',
        '          <span class="share-modal__label">Fiscal Year</span>',
        '          <span class="share-modal__value" id="share-modal-fiscal-year"></span>',
        '        </div>',
        '        <div class="share-modal__field">',
        '          <span class="share-modal__label">Amount</span>',
        '          <span class="share-modal__value" id="share-modal-amount"></span>',
        '        </div>',
        '        <div class="share-modal__field">',
        '          <span class="share-modal__label">Expenditure Class</span>',
        '          <span class="share-modal__value" id="share-modal-expenditure-class"></span>',
        '        </div>',
        '      </div>',
        '',
        '      <!-- Shareable URL section (shown after successful creation) -->',
        '      <div class="share-modal__url-section" id="share-modal-url-section" hidden>',
        '        <label class="share-modal__label" for="share-modal-url-input">Shareable Link</label>',
        '        <div class="share-modal__url-row">',
        '          <input type="text" id="share-modal-url-input" class="share-modal__url-input" readonly aria-label="Shareable URL">',
        '          <!-- Task 16.9: Copy Link button -->',
        '          <button type="button" class="share-modal__btn share-modal__btn--secondary" id="share-modal-copy-btn">',
        '            Copy Link',
        '          </button>',
        '        </div>',
        '        <p class="share-modal__copy-confirm" id="share-modal-copy-confirm" role="status" aria-live="polite" hidden>',
        '          ✓ Link copied to clipboard!',
        '        </p>',
        '        <p class="share-modal__copy-fallback" id="share-modal-copy-fallback" role="status" aria-live="polite" hidden>',
        '          Could not copy automatically. Please copy the link above manually.',
        '        </p>',
        '      </div>',
        '',
        '      <!-- Error message (shown on API failure) -->',
        '      <p class="share-modal__error" id="share-modal-error" role="alert" aria-live="assertive" hidden></p>',
        '',
        '      <!-- Task 16.11: Recipient email field -->',
        '      <div class="share-modal__email-section" id="share-modal-email-section" hidden>',
        '        <label class="share-modal__label" for="share-modal-email-input">Send link to email (optional)</label>',
        '        <div class="share-modal__email-row">',
        '          <input type="email" id="share-modal-email-input" class="share-modal__email-input" placeholder="recipient@example.com" aria-label="Recipient email address">',
        '          <button type="button" class="share-modal__btn share-modal__btn--secondary" id="share-modal-send-email-btn">',
        '            Send',
        '          </button>',
        '        </div>',
        '        <p class="share-modal__email-confirm" id="share-modal-email-confirm" role="status" aria-live="polite" hidden>',
        '          ✓ Email sent!',
        '        </p>',
        '        <p class="share-modal__email-error" id="share-modal-email-error" role="alert" aria-live="assertive" hidden></p>',
        '      </div>',
        '    </div>',
        '    <div class="share-modal__footer">',
        '      <!-- Task 16.8: "Create Link" button -->',
        '      <button type="button" class="share-modal__btn share-modal__btn--primary" id="share-modal-create-btn">',
        '        Create Link',
        '      </button>',
        '      <button type="button" class="share-modal__btn share-modal__btn--ghost" id="share-modal-cancel-btn">',
        '        Cancel',
        '      </button>',
        '    </div>',
        '  </div>',
        '</div>'
    ].join('\n');

    // -------------------------------------------------------------------------
    // Modal CSS (injected once)
    // -------------------------------------------------------------------------
    var MODAL_CSS = [
        '.share-modal-overlay {',
        '  position: fixed; inset: 0; z-index: 1000;',
        '  background-color: rgba(0,0,0,0.45);',
        '  display: flex; align-items: center; justify-content: center;',
        '  padding: 1rem;',
        '}',
        '.share-modal-overlay[hidden] { display: none; }',
        '.share-modal {',
        '  background: #fff; border-radius: 12px;',
        '  box-shadow: 0 8px 32px rgba(0,0,0,0.18);',
        '  width: 100%; max-width: 480px;',
        '  display: flex; flex-direction: column; gap: 0;',
        '  overflow: hidden;',
        '}',
        '.share-modal__header {',
        '  display: flex; align-items: center; justify-content: space-between;',
        '  padding: 1.25rem 1.5rem 0;',
        '}',
        '.share-modal__title {',
        '  font-size: 1.125rem; font-weight: 700; color: #1F3864;',
        '}',
        '.share-modal__close {',
        '  background: none; border: none; cursor: pointer;',
        '  font-size: 1.5rem; color: #6b7280; line-height: 1;',
        '  padding: 0.25rem; border-radius: 4px;',
        '  transition: color 0.15s;',
        '}',
        '.share-modal__close:hover { color: #1a1a1a; }',
        '.share-modal__body {',
        '  padding: 1.25rem 1.5rem;',
        '  display: flex; flex-direction: column; gap: 1rem;',
        '}',
        '.share-modal__record {',
        '  display: flex; flex-direction: column; gap: 0.625rem;',
        '  background: #F5F5F5; border-radius: 8px; padding: 1rem;',
        '}',
        '.share-modal__field { display: flex; flex-direction: column; gap: 0.125rem; }',
        '.share-modal__label {',
        '  font-size: 0.75rem; font-weight: 600; text-transform: uppercase;',
        '  letter-spacing: 0.05em; color: #6b7280;',
        '}',
        '.share-modal__value { font-size: 0.9375rem; font-weight: 500; color: #1a1a1a; }',
        '.share-modal__url-section { display: flex; flex-direction: column; gap: 0.5rem; }',
        '.share-modal__url-row { display: flex; gap: 0.5rem; }',
        '.share-modal__url-input {',
        '  flex: 1; padding: 0.5rem 0.75rem;',
        '  font-family: inherit; font-size: 0.875rem;',
        '  border: 1px solid #d1d5db; border-radius: 6px;',
        '  background: #f9fafb; color: #1a1a1a;',
        '}',
        '.share-modal__email-section { display: flex; flex-direction: column; gap: 0.5rem; }',
        '.share-modal__email-row { display: flex; gap: 0.5rem; }',
        '.share-modal__email-input {',
        '  flex: 1; padding: 0.5rem 0.75rem;',
        '  font-family: inherit; font-size: 0.875rem;',
        '  border: 1px solid #d1d5db; border-radius: 6px;',
        '  color: #1a1a1a;',
        '}',
        '.share-modal__email-input:focus, .share-modal__url-input:focus {',
        '  outline: none; border-color: #2E74B5;',
        '  box-shadow: 0 0 0 3px rgba(46,116,181,0.15);',
        '}',
        '.share-modal__copy-confirm, .share-modal__email-confirm {',
        '  font-size: 0.875rem; color: #2d7a2d; font-weight: 500;',
        '}',
        '.share-modal__copy-fallback, .share-modal__email-error {',
        '  font-size: 0.875rem; color: #6b7280;',
        '}',
        '.share-modal__error {',
        '  font-size: 0.875rem; color: #c0392b;',
        '  background: #FCE4D6; border-radius: 6px; padding: 0.625rem 0.875rem;',
        '}',
        '[hidden] { display: none !important; }',
        '.share-modal__footer {',
        '  display: flex; gap: 0.75rem; padding: 0 1.5rem 1.5rem;',
        '  justify-content: flex-end;',
        '}',
        '.share-modal__btn {',
        '  padding: 0.5rem 1.125rem;',
        '  font-family: inherit; font-size: 0.9375rem; font-weight: 500;',
        '  border-radius: 6px; border: none; cursor: pointer;',
        '  transition: background-color 0.15s, color 0.15s;',
        '}',
        '.share-modal__btn--primary { background: #1F3864; color: #fff; }',
        '.share-modal__btn--primary:hover { background: #2E74B5; }',
        '.share-modal__btn--primary:disabled { opacity: 0.5; cursor: not-allowed; }',
        '.share-modal__btn--secondary { background: #fff; color: #1F3864; border: 1px solid #1F3864; }',
        '.share-modal__btn--secondary:hover { background: #1F3864; color: #fff; }',
        '.share-modal__btn--ghost { background: transparent; color: #6b7280; }',
        '.share-modal__btn--ghost:hover { background: #f3f4f6; color: #1a1a1a; }'
    ].join('\n');

    // -------------------------------------------------------------------------
    // State
    // -------------------------------------------------------------------------
    var _modalInjected = false;
    var _currentRecord = null;  // { agency, program, fiscal_year, amount, expenditure_class }
    var _shareableUrl  = null;

    // -------------------------------------------------------------------------
    // DOM helpers
    // -------------------------------------------------------------------------
    function el(id) { return document.getElementById(id); }

    function setText(id, text) {
        var node = el(id);
        if (node) node.textContent = text || '';
    }

    function show(id) {
        var node = el(id);
        if (node) node.hidden = false;
    }

    function hide(id) {
        var node = el(id);
        if (node) node.hidden = true;
    }

    // -------------------------------------------------------------------------
    // Inject modal into DOM (once)
    // -------------------------------------------------------------------------
    function ensureModalInjected() {
        if (_modalInjected) return;

        // Inject CSS
        var style = document.createElement('style');
        style.textContent = MODAL_CSS;
        document.head.appendChild(style);

        // Inject HTML
        var wrapper = document.createElement('div');
        wrapper.innerHTML = MODAL_HTML;
        document.body.appendChild(wrapper.firstElementChild);

        // Wire up close / cancel buttons
        el('share-modal-close').addEventListener('click', closeModal);
        el('share-modal-cancel-btn').addEventListener('click', closeModal);

        // Close on overlay click
        el('share-modal-overlay').addEventListener('click', function (e) {
            if (e.target === el('share-modal-overlay')) closeModal();
        });

        // Close on Escape key
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });

        // Task 16.9: "Create Link" button
        el('share-modal-create-btn').addEventListener('click', handleCreateLink);

        // Task 16.10: "Copy Link" button
        el('share-modal-copy-btn').addEventListener('click', handleCopyLink);

        // Task 16.11: "Send" email button
        el('share-modal-send-email-btn').addEventListener('click', handleSendEmail);

        _modalInjected = true;
    }

    // -------------------------------------------------------------------------
    // Open modal — Task 16.8
    // -------------------------------------------------------------------------
    /**
     * Open the share modal for a given budget record.
     *
     * @param {Object} record  { agency, program, fiscal_year, amount, expenditure_class }
     */
    function openShareModal(record) {
        ensureModalInjected();

        _currentRecord = record;
        _shareableUrl  = null;

        // Populate record details
        setText('share-modal-agency',           record.agency           || '—');
        setText('share-modal-program',          record.program          || '—');
        setText('share-modal-fiscal-year',      record.fiscal_year      || '—');
        setText('share-modal-amount',           record.amount != null
            ? formatPeso(record.amount)
            : '—');
        setText('share-modal-expenditure-class', record.expenditure_class || '—');

        // Reset UI state
        hide('share-modal-url-section');
        hide('share-modal-email-section');
        hide('share-modal-error');
        hide('share-modal-copy-confirm');
        hide('share-modal-copy-fallback');
        hide('share-modal-email-confirm');
        hide('share-modal-email-error');

        var createBtn = el('share-modal-create-btn');
        if (createBtn) {
            createBtn.disabled = false;
            createBtn.textContent = 'Create Link';
        }

        // Show the modal
        el('share-modal-overlay').hidden = false;

        // Focus the close button for accessibility
        el('share-modal-close').focus();
    }

    // -------------------------------------------------------------------------
    // Close modal
    // -------------------------------------------------------------------------
    function closeModal() {
        if (!_modalInjected) return;
        el('share-modal-overlay').hidden = true;
        _currentRecord = null;
        _shareableUrl  = null;
    }

    // -------------------------------------------------------------------------
    // Task 16.9: Handle "Create Link" click
    // -------------------------------------------------------------------------
    function handleCreateLink() {
        if (!_currentRecord) return;

        var createBtn = el('share-modal-create-btn');
        hide('share-modal-error');

        // Disable button and show loading state
        createBtn.disabled = true;
        createBtn.textContent = 'Creating…';

        var csrfToken = (typeof window.csrfToken !== 'undefined') ? window.csrfToken : '';

        fetch('/api/share.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                agency:           _currentRecord.agency           || '',
                program:          _currentRecord.program          || '',
                fiscal_year:      _currentRecord.fiscal_year      || '',
                amount:           _currentRecord.amount           != null ? _currentRecord.amount : null,
                expenditure_class: _currentRecord.expenditure_class || ''
            })
        })
        .then(function (response) {
            return response.json().then(function (data) {
                return { ok: response.ok, data: data };
            });
        })
        .then(function (result) {
            if (result.ok && result.data && result.data.url) {
                // Task 16.9: Success — display the shareable URL
                _shareableUrl = result.data.url;

                var urlInput = el('share-modal-url-input');
                if (urlInput) urlInput.value = _shareableUrl;

                show('share-modal-url-section');
                show('share-modal-email-section');
                hide('share-modal-error');

                // Hide the "Create Link" button after success
                createBtn.hidden = true;
            } else {
                // Task 16.9: Failure — show error, keep "Create Link" available
                var errorMsg = (result.data && result.data.error)
                    ? result.data.error
                    : 'Failed to create share link. Please try again.';
                setText('share-modal-error', errorMsg);
                show('share-modal-error');

                createBtn.disabled = false;
                createBtn.textContent = 'Create Link';
            }
        })
        .catch(function () {
            // Network error
            setText('share-modal-error', 'Network error. Please check your connection and try again.');
            show('share-modal-error');

            createBtn.disabled = false;
            createBtn.textContent = 'Create Link';
        });
    }

    // -------------------------------------------------------------------------
    // Task 16.10: Handle "Copy Link" click
    // -------------------------------------------------------------------------
    function handleCopyLink() {
        if (!_shareableUrl) return;

        hide('share-modal-copy-confirm');
        hide('share-modal-copy-fallback');

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(_shareableUrl).then(function () {
                // Show brief confirmation
                show('share-modal-copy-confirm');
                setTimeout(function () {
                    hide('share-modal-copy-confirm');
                }, 3000);
            }).catch(function () {
                // Clipboard API failed — show fallback
                show('share-modal-copy-fallback');
            });
        } else {
            // Clipboard API not available
            show('share-modal-copy-fallback');
        }
    }

    // -------------------------------------------------------------------------
    // Task 16.11: Handle "Send" email button click
    // -------------------------------------------------------------------------
    function handleSendEmail() {
        if (!_shareableUrl || !_currentRecord) return;

        var emailInput = el('share-modal-email-input');
        var email = emailInput ? emailInput.value.trim() : '';

        hide('share-modal-email-confirm');
        hide('share-modal-email-error');

        if (!email) {
            setText('share-modal-email-error', 'Please enter a recipient email address.');
            show('share-modal-email-error');
            return;
        }

        // Basic email format check
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            setText('share-modal-email-error', 'Please enter a valid email address.');
            show('share-modal-email-error');
            return;
        }

        var sendBtn = el('share-modal-send-email-btn');
        if (sendBtn) {
            sendBtn.disabled = true;
            sendBtn.textContent = 'Sending…';
        }

        // Requirement 12.4: Send share notification email via EmailJS
        var serviceId  = (typeof window.emailjsServiceId       !== 'undefined') ? window.emailjsServiceId       : '';
        var templateId = (typeof window.emailjsTemplateShare   !== 'undefined') ? window.emailjsTemplateShare   : '';

        if (typeof emailjs === 'undefined' || !serviceId || !templateId) {
            setText('share-modal-email-error', 'Email service is not configured. Please copy the link manually.');
            show('share-modal-email-error');
            if (sendBtn) {
                sendBtn.disabled = false;
                sendBtn.textContent = 'Send';
            }
            return;
        }

        emailjs.send(serviceId, templateId, {
            to_email:    email,
            share_url:   _shareableUrl,
            agency:      _currentRecord.agency      || '',
            fiscal_year: _currentRecord.fiscal_year || ''
        }).then(function () {
            // Success
            show('share-modal-email-confirm');
            if (emailInput) emailInput.value = '';
            if (sendBtn) {
                sendBtn.disabled = false;
                sendBtn.textContent = 'Send';
            }
        }).catch(function () {
            // Task 16.11: Failure — display error within modal, URL remains visible
            setText('share-modal-email-error', 'Failed to send email. Please copy the link and share it manually.');
            show('share-modal-email-error');
            if (sendBtn) {
                sendBtn.disabled = false;
                sendBtn.textContent = 'Send';
            }
        });
    }

    // -------------------------------------------------------------------------
    // formatPeso helper (mirrors PHP formatPeso)
    // -------------------------------------------------------------------------
    function formatPeso(amount) {
        var num = parseFloat(amount);
        if (isNaN(num)) return '₱0.00';
        return '₱' + num.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    // -------------------------------------------------------------------------
    // Public API
    // -------------------------------------------------------------------------
    window.shareModal = {
        open:  openShareModal,
        close: closeModal
    };

    // -------------------------------------------------------------------------
    // Wire up Share buttons on DOMContentLoaded
    // -------------------------------------------------------------------------
    document.addEventListener('DOMContentLoaded', function () {
        // Delegate click events on any element with data-share-btn attribute
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-share-btn]');
            if (!btn) return;

            var record = {
                agency:           btn.dataset.agency           || '',
                program:          btn.dataset.program          || '',
                fiscal_year:      btn.dataset.fiscalYear       || '',
                amount:           btn.dataset.amount != null && btn.dataset.amount !== ''
                                    ? parseFloat(btn.dataset.amount)
                                    : null,
                expenditure_class: btn.dataset.expenditureClass || ''
            };

            openShareModal(record);
        });
    });

}());
