/**
 * assets/js/notifications.js
 *
 * EmailJS notification wrappers for CivicLens.
 *
 * Globals injected by PHP:
 *   window.EMAILJS_PUBLIC_KEY        — EmailJS public key
 *   window.EMAILJS_SERVICE_ID        — EmailJS service ID
 *   window.EMAILJS_TEMPLATE_BOOKMARK — template ID for bookmark notifications
 *   window.EMAILJS_TEMPLATE_SHARE    — template ID for share notifications
 *   window.EMAILJS_TEMPLATE_NEWDATA  — template ID for new-data notifications
 *
 * Requirements: 12.1, 12.2, 12.3, 12.4, 12.5, 12.6, 12.7
 */

'use strict';

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.1 — Initialize EmailJS SDK on page load
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Initialize the EmailJS SDK with the public key injected by PHP.
 * Called automatically when the script is loaded.
 */
function initEmailJS() {
    if (typeof emailjs === 'undefined') {
        // EmailJS SDK not loaded — skip silently (e.g. in test environments)
        return;
    }
    var publicKey = (typeof window !== 'undefined' && window.EMAILJS_PUBLIC_KEY)
        ? window.EMAILJS_PUBLIC_KEY
        : '';
    if (publicKey) {
        emailjs.init(publicKey);
    }
}

// Run initialization immediately when the script is parsed
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEmailJS);
    } else {
        // DOM already ready
        initEmailJS();
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.2 — sendEmail(templateId, params)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Send an email via EmailJS.
 *
 * @param {string} templateId  — EmailJS template ID
 * @param {Object} params      — Template variables
 * @returns {Promise}
 */
function sendEmail(templateId, params) {
    if (typeof emailjs === 'undefined') {
        return Promise.reject(new Error('EmailJS SDK is not loaded.'));
    }

    var serviceId = (typeof window !== 'undefined' && window.EMAILJS_SERVICE_ID)
        ? window.EMAILJS_SERVICE_ID
        : '';

    return emailjs.send(serviceId, templateId, params);
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.3 — sendBookmarkNotification(user, record)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Send a bookmark confirmation email.
 * Only sends if the user's notify_bookmarks preference is enabled.
 *
 * @param {{ email: string, name?: string, notify_bookmarks: boolean }} user
 * @param {{ agency?: string, amount?: number|string, fiscal_year?: string }} record
 * @returns {Promise|null}  null when preference is disabled
 */
function sendBookmarkNotification(user, record) {
    if (!user || !user.notify_bookmarks) {
        return null;
    }

    var templateId = (typeof window !== 'undefined' && window.EMAILJS_TEMPLATE_BOOKMARK)
        ? window.EMAILJS_TEMPLATE_BOOKMARK
        : '';

    var params = {
        to_email:    user.email   || '',
        to_name:     user.name    || user.email || '',
        agency:      record.agency      || '',
        amount:      record.amount      || '',
        fiscal_year: record.fiscal_year || '',
    };

    return sendEmail(templateId, params).catch(function (err) {
        _handleEmailError(err, 'bookmark');
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.4 — sendShareNotification(recipientEmail, url, agency, fiscalYear)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Send a share notification email to a recipient.
 *
 * @param {string} recipientEmail
 * @param {string} url
 * @param {string} agency
 * @param {string} fiscalYear
 * @returns {Promise}
 */
function sendShareNotification(recipientEmail, url, agency, fiscalYear) {
    var templateId = (typeof window !== 'undefined' && window.EMAILJS_TEMPLATE_SHARE)
        ? window.EMAILJS_TEMPLATE_SHARE
        : '';

    var params = {
        to_email:    recipientEmail || '',
        share_url:   url            || '',
        agency:      agency         || '',
        fiscal_year: fiscalYear     || '',
    };

    return sendEmail(templateId, params).catch(function (err) {
        _handleEmailError(err, 'share');
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.5 — sendNewDataNotification(user, datasetLabel, cachedAt)
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Send a new-data-available notification email.
 * Only sends if the user's notify_new_data preference is enabled.
 *
 * @param {{ email: string, name?: string, notify_new_data: boolean }} user
 * @param {string} datasetLabel
 * @param {string} cachedAt  — ISO timestamp of when the data was cached
 * @returns {Promise|null}  null when preference is disabled
 */
function sendNewDataNotification(user, datasetLabel, cachedAt) {
    if (!user || !user.notify_new_data) {
        return null;
    }

    var templateId = (typeof window !== 'undefined' && window.EMAILJS_TEMPLATE_NEWDATA)
        ? window.EMAILJS_TEMPLATE_NEWDATA
        : '';

    var params = {
        to_email:      user.email   || '',
        to_name:       user.name    || user.email || '',
        dataset_label: datasetLabel || '',
        cached_at:     cachedAt     || '',
    };

    return sendEmail(templateId, params).catch(function (err) {
        _handleEmailError(err, 'new-data');
    });
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.6 — Error handling: surface errors without crashing
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Handle an EmailJS send failure by surfacing a user-visible error message
 * in the relevant UI context without crashing the application.
 *
 * @param {Error|Object} err
 * @param {string}       context  — 'bookmark' | 'share' | 'new-data'
 */
function _handleEmailError(err, context) {
    var message = 'Email notification could not be sent. Please try again later.';

    // Try to find a context-specific container first, then fall back to a
    // generic notification area, then fall back to console.
    var containerId = null;
    if (context === 'share') {
        containerId = 'share-email-error';
    } else if (context === 'bookmark') {
        containerId = 'bookmark-email-error';
    } else if (context === 'new-data') {
        containerId = 'newdata-email-error';
    }

    if (typeof document !== 'undefined') {
        var container = containerId ? document.getElementById(containerId) : null;

        // Fall back to a generic notification area
        if (!container) {
            container = document.getElementById('email-notification-error');
        }

        if (container) {
            container.textContent = message;
            container.style.display = 'block';
            container.setAttribute('role', 'alert');
            return;
        }

        // Last resort: create a temporary banner at the top of the page
        var banner = document.createElement('div');
        banner.setAttribute('role', 'alert');
        banner.style.cssText = [
            'position:fixed',
            'top:0',
            'left:0',
            'right:0',
            'background:#FCE4D6',
            'color:#1a1a1a',
            'padding:0.75rem 1rem',
            'font-size:0.9375rem',
            'z-index:9999',
            'text-align:center',
        ].join(';');
        banner.textContent = message;
        document.body.insertBefore(banner, document.body.firstChild);

        // Auto-remove after 5 seconds
        setTimeout(function () {
            if (banner.parentNode) {
                banner.parentNode.removeChild(banner);
            }
        }, 5000);
    }

    // Always log for debugging
    if (typeof console !== 'undefined') {
        console.error('[CivicLens] EmailJS error (' + context + '):', err);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// Exports (for Jest / Node environments)
// ─────────────────────────────────────────────────────────────────────────────

if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        initEmailJS,
        sendEmail,
        sendBookmarkNotification,
        sendShareNotification,
        sendNewDataNotification,
        _handleEmailError,
    };
}
