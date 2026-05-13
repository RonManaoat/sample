/**
 * tests/notifications.test.js
 *
 * Jest unit tests (Task 19.7) for assets/js/notifications.js.
 *
 * Tests:
 *   - Preference gating: email not sent when notify_bookmarks or notify_new_data is disabled
 *   - EmailJS initialization called on page load
 *
 * Requirements: 12.1, 12.2, 12.3, 12.5, 12.6, 12.7
 * Testing framework: Jest
 */

'use strict';

// ─────────────────────────────────────────────────────────────────────────────
// Mock setup — simulate the emailjs global and window constants
// ─────────────────────────────────────────────────────────────────────────────

let mockEmailjsSend;
let mockEmailjsInit;

beforeEach(() => {
    // Reset mocks
    mockEmailjsSend = jest.fn().mockResolvedValue({ status: 200, text: 'OK' });
    mockEmailjsInit = jest.fn();

    // Set up global emailjs mock
    global.emailjs = {
        init: mockEmailjsInit,
        send: mockEmailjsSend,
    };

    // Set up window constants injected by PHP
    global.window = {
        EMAILJS_PUBLIC_KEY: 'test_public_key_123',
        EMAILJS_SERVICE_ID: 'service_test',
        EMAILJS_TEMPLATE_BOOKMARK: 'template_bookmark',
        EMAILJS_TEMPLATE_SHARE: 'template_share',
        EMAILJS_TEMPLATE_NEWDATA: 'template_newdata',
    };

    // Minimal document mock
    global.document = {
        readyState: 'complete',
        getElementById: jest.fn().mockReturnValue(null),
        createElement: jest.fn().mockReturnValue({
            setAttribute: jest.fn(),
            style: {},
            textContent: '',
            parentNode: null,
        }),
        body: {
            insertBefore: jest.fn(),
            firstChild: null,
        },
        addEventListener: jest.fn(),
    };
});

afterEach(() => {
    delete global.emailjs;
    delete global.window;
    delete global.document;
    jest.resetModules();
});

// ─────────────────────────────────────────────────────────────────────────────
// Load the module fresh for each test group
// ─────────────────────────────────────────────────────────────────────────────

function loadNotifications() {
    // Clear module cache to get a fresh load
    jest.resetModules();
    return require('../assets/js/notifications');
}

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — EmailJS initialization called on page load
// ─────────────────────────────────────────────────────────────────────────────

describe('EmailJS Initialization (Task 19.1)', () => {
    test('initEmailJS calls emailjs.init with the public key from window', () => {
        const { initEmailJS } = loadNotifications();
        initEmailJS();
        expect(mockEmailjsInit).toHaveBeenCalledWith('test_public_key_123');
    });

    test('initEmailJS does not call emailjs.init when public key is empty', () => {
        global.window.EMAILJS_PUBLIC_KEY = '';
        const { initEmailJS } = loadNotifications();
        initEmailJS();
        expect(mockEmailjsInit).not.toHaveBeenCalled();
    });

    test('initEmailJS does not throw when emailjs global is undefined', () => {
        delete global.emailjs;
        const { initEmailJS } = loadNotifications();
        expect(() => initEmailJS()).not.toThrow();
    });

    test('initialization is triggered automatically when script loads (DOM ready)', () => {
        // When document.readyState is 'complete', initEmailJS runs immediately
        // on module load. We verify emailjs.init was called during require().
        loadNotifications();
        expect(mockEmailjsInit).toHaveBeenCalledWith('test_public_key_123');
    });

    test('initialization registers DOMContentLoaded listener when DOM is loading', () => {
        global.document.readyState = 'loading';
        loadNotifications();
        expect(global.document.addEventListener).toHaveBeenCalledWith(
            'DOMContentLoaded',
            expect.any(Function)
        );
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — Preference gating: bookmark notification
// ─────────────────────────────────────────────────────────────────────────────

describe('sendBookmarkNotification — preference gating (Task 19.3)', () => {
    test('does NOT send email when user.notify_bookmarks is false', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_bookmarks: false };
        const record = { agency: 'DepEd', amount: 1000000, fiscal_year: '2024' };

        const result = sendBookmarkNotification(user, record);

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user.notify_bookmarks is undefined', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test' };
        const record = { agency: 'DepEd', amount: 1000000, fiscal_year: '2024' };

        const result = sendBookmarkNotification(user, record);

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user.notify_bookmarks is 0 (falsy)', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_bookmarks: 0 };
        const record = { agency: 'DepEd', amount: 1000000, fiscal_year: '2024' };

        const result = sendBookmarkNotification(user, record);

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user is null', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const result = sendBookmarkNotification(null, { agency: 'DepEd' });

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('SENDS email when user.notify_bookmarks is true', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test User', notify_bookmarks: true };
        const record = { agency: 'DepEd', amount: 1000000, fiscal_year: '2024' };

        const result = sendBookmarkNotification(user, record);

        expect(result).not.toBeNull();
        expect(result).toBeInstanceOf(Promise);
        expect(mockEmailjsSend).toHaveBeenCalledWith(
            'service_test',
            'template_bookmark',
            expect.objectContaining({
                to_email: 'user@example.com',
                agency: 'DepEd',
                amount: 1000000,
                fiscal_year: '2024',
            })
        );
    });

    test('SENDS email when user.notify_bookmarks is 1 (truthy)', () => {
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_bookmarks: 1 };
        const record = { agency: 'DOH', amount: 500000, fiscal_year: '2023' };

        sendBookmarkNotification(user, record);

        expect(mockEmailjsSend).toHaveBeenCalledTimes(1);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — Preference gating: new data notification
// ─────────────────────────────────────────────────────────────────────────────

describe('sendNewDataNotification — preference gating (Task 19.5)', () => {
    test('does NOT send email when user.notify_new_data is false', () => {
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_new_data: false };

        const result = sendNewDataNotification(user, 'NEP Dataset', '2024-01-15T08:00:00Z');

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user.notify_new_data is undefined', () => {
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test' };

        const result = sendNewDataNotification(user, 'NEP Dataset', '2024-01-15T08:00:00Z');

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user.notify_new_data is 0 (falsy)', () => {
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_new_data: 0 };

        const result = sendNewDataNotification(user, 'NEP Dataset', '2024-01-15T08:00:00Z');

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('does NOT send email when user is null', () => {
        const { sendNewDataNotification } = loadNotifications();
        const result = sendNewDataNotification(null, 'NEP Dataset', '2024-01-15T08:00:00Z');

        expect(result).toBeNull();
        expect(mockEmailjsSend).not.toHaveBeenCalled();
    });

    test('SENDS email when user.notify_new_data is true', () => {
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test User', notify_new_data: true };

        const result = sendNewDataNotification(user, 'NEP Dataset', '2024-01-15T08:00:00Z');

        expect(result).not.toBeNull();
        expect(result).toBeInstanceOf(Promise);
        expect(mockEmailjsSend).toHaveBeenCalledWith(
            'service_test',
            'template_newdata',
            expect.objectContaining({
                to_email: 'user@example.com',
                dataset_label: 'NEP Dataset',
                cached_at: '2024-01-15T08:00:00Z',
            })
        );
    });

    test('SENDS email when user.notify_new_data is 1 (truthy)', () => {
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', name: 'Test', notify_new_data: 1 };

        sendNewDataNotification(user, 'GAA Dataset', '2024-02-01T10:00:00Z');

        expect(mockEmailjsSend).toHaveBeenCalledTimes(1);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — sendEmail core function
// ─────────────────────────────────────────────────────────────────────────────

describe('sendEmail — core function (Task 19.2)', () => {
    test('calls emailjs.send with the service ID and template ID', () => {
        const { sendEmail } = loadNotifications();
        const params = { to_email: 'test@example.com', agency: 'DepEd' };

        sendEmail('template_test', params);

        expect(mockEmailjsSend).toHaveBeenCalledWith('service_test', 'template_test', params);
    });

    test('returns a Promise', () => {
        const { sendEmail } = loadNotifications();
        const result = sendEmail('template_test', {});

        expect(result).toBeInstanceOf(Promise);
    });

    test('rejects with error when emailjs global is undefined', () => {
        delete global.emailjs;
        const { sendEmail } = loadNotifications();

        return expect(sendEmail('template_test', {})).rejects.toThrow('EmailJS SDK is not loaded.');
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — sendShareNotification
// ─────────────────────────────────────────────────────────────────────────────

describe('sendShareNotification (Task 19.4)', () => {
    test('sends email with share template and correct params', () => {
        const { sendShareNotification } = loadNotifications();

        sendShareNotification('recipient@example.com', 'https://civiclens.test/share?id=abc', 'DPWH', '2024');

        expect(mockEmailjsSend).toHaveBeenCalledWith(
            'service_test',
            'template_share',
            expect.objectContaining({
                to_email: 'recipient@example.com',
                share_url: 'https://civiclens.test/share?id=abc',
                agency: 'DPWH',
                fiscal_year: '2024',
            })
        );
    });

    test('returns a Promise', () => {
        const { sendShareNotification } = loadNotifications();
        const result = sendShareNotification('test@example.com', 'http://url', 'Agency', '2024');

        expect(result).toBeInstanceOf(Promise);
    });
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 19.7 — Error handling (Task 19.6)
// ─────────────────────────────────────────────────────────────────────────────

describe('Error handling — does not crash the application (Task 19.6)', () => {
    test('sendBookmarkNotification catches emailjs.send failure without throwing', async () => {
        mockEmailjsSend.mockRejectedValue(new Error('Network error'));
        const { sendBookmarkNotification } = loadNotifications();
        const user = { email: 'user@example.com', notify_bookmarks: true };
        const record = { agency: 'DepEd', amount: 1000, fiscal_year: '2024' };

        // Should not throw — the .catch() in the implementation handles it
        await expect(sendBookmarkNotification(user, record)).resolves.not.toThrow();
    });

    test('sendShareNotification catches emailjs.send failure without throwing', async () => {
        mockEmailjsSend.mockRejectedValue(new Error('Service unavailable'));
        const { sendShareNotification } = loadNotifications();

        await expect(
            sendShareNotification('test@example.com', 'http://url', 'Agency', '2024')
        ).resolves.not.toThrow();
    });

    test('sendNewDataNotification catches emailjs.send failure without throwing', async () => {
        mockEmailjsSend.mockRejectedValue(new Error('Timeout'));
        const { sendNewDataNotification } = loadNotifications();
        const user = { email: 'user@example.com', notify_new_data: true };

        await expect(
            sendNewDataNotification(user, 'Dataset', '2024-01-01T00:00:00Z')
        ).resolves.not.toThrow();
    });
});
