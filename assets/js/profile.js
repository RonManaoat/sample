/**
 * assets/js/profile.js
 *
 * Handles the notification preferences form submission on the profile page.
 * Sends updated preferences to api/users.php via fetch() with the CSRF token.
 *
 * Requirements: 10.4
 */

'use strict';

/**
 * Submit the preferences form to the API.
 *
 * @param {boolean} notifyBookmarks
 * @param {boolean} notifyNewData
 * @param {string}  csrfToken
 * @returns {Promise<{success: boolean, error?: string}>}
 */
function submitPreferences(notifyBookmarks, notifyNewData, csrfToken) {
    return fetch('/api/users.php', {
        method: 'PUT',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrfToken || '',
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            notify_bookmarks: notifyBookmarks,
            notify_new_data:  notifyNewData,
        }),
    }).then(function (response) {
        return response.json().then(function (data) {
            if (!response.ok) {
                return { success: false, error: data.error || 'Request failed' };
            }
            return { success: true };
        });
    }).catch(function () {
        return { success: false, error: 'Network error. Please try again.' };
    });
}

/**
 * Show a message element briefly.
 *
 * @param {HTMLElement} el
 * @param {number}      duration  — ms to keep visible (0 = indefinite)
 */
function showMessage(el, duration) {
    if (!el) { return; }
    el.classList.add('msg--visible');
    if (duration > 0) {
        setTimeout(function () {
            el.classList.remove('msg--visible');
        }, duration);
    }
}

/**
 * Hide a message element.
 *
 * @param {HTMLElement} el
 */
function hideMessage(el) {
    if (!el) { return; }
    el.classList.remove('msg--visible');
}

// ─────────────────────────────────────────────────────────────────────────────
// DOM event binding (only in browser)
// ─────────────────────────────────────────────────────────────────────────────

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', function () {
        var form       = document.getElementById('preferences-form');
        var successMsg = document.getElementById('preferences-success');
        var errorMsg   = document.getElementById('preferences-error');
        var saveBtn    = document.getElementById('save-preferences-btn');

        if (!form) { return; }

        form.addEventListener('submit', function (e) {
            e.preventDefault();

            // Hide previous messages
            hideMessage(successMsg);
            hideMessage(errorMsg);

            // Disable button during request
            if (saveBtn) { saveBtn.disabled = true; }

            var notifyBookmarks = document.getElementById('notify-bookmarks').checked;
            var notifyNewData   = document.getElementById('notify-new-data').checked;
            var csrfToken       = (typeof window !== 'undefined' && window.csrfToken)
                ? window.csrfToken
                : '';

            submitPreferences(notifyBookmarks, notifyNewData, csrfToken)
                .then(function (result) {
                    if (saveBtn) { saveBtn.disabled = false; }

                    if (result.success) {
                        showMessage(successMsg, 4000);
                    } else {
                        if (errorMsg) {
                            errorMsg.textContent = result.error || 'Failed to save preferences. Please try again.';
                        }
                        showMessage(errorMsg, 5000);
                    }
                });
        });
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Exports (for Jest / Node environments)
// ─────────────────────────────────────────────────────────────────────────────

if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        submitPreferences,
        showMessage,
        hideMessage,
    };
}
