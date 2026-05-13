/**
 * tests/profile.test.js
 *
 * Jest unit tests for notification preference gating logic.
 *
 * Task 17.7: Verify that sendBookmarkNotification and sendNewDataNotification
 * respect the user's preference settings.
 *
 * Validates: Requirements 12.3, 12.6
 */

'use strict';

const {
    sendBookmarkNotification,
    sendNewDataNotification,
    sendEmail,
} = require('../assets/js/notifications');

// ─────────────────────────────────────────────────────────────────────────────
// Mock emailjs globally
// ─────────────────────────────────────────────────────────────────────────────

beforeEach(() => {
    // Set up a mock emailjs global
    global.emailjs = {
        init: jest.fn(),
        send: jest.fn().mockResolvedValue({ status: 200, text: 'OK' }),
    };

    // Set up window globals that notifications.js expects
    global.window = {
        EMAILJS_PUBLIC_KEY: 'test-public-key',
        EMAILJS_SERVICE_ID: 'test-service-id',
        EMAILJS_TEMPLATE_BOOKMARK: 'template-bookmark',
        EMAILJS_TEMPLATE_SHARE: 'template-share',
        EMAILJS_TEMPLATE_NEWDATA: 'template-newdata',
    };
});

afterEach(() => {
    delete global.emailjs;
    delete global.window;
});

// ─────────────────────────────────────────────────────────────────────────────
// Task 17.7: Unit tests for preference gating
// ─────────────────────────────────────────────────────────────────────────────

describe('Notification Preference Gating', () => {
    describe('sendBookmarkNotification', () => {
        const record = { agency: 'DepEd', amount: 1000000, fiscal_year: '2024' };

        test('sends email when notify_bookmarks is enabled', () => {
            const user = { email: 'user@test.com', name: 'Test', notify_bookmarks: true };
            const result = sendBookmarkNotification(user, record);
            // Should return a Promise (not null)
            expect(result).not.toBeNull();
            expect(result).toBeInstanceOf(Promise);
            expect(global.emailjs.send).toHaveBeenCalled();
        });

        test('does NOT send email when notify_bookmarks is disabled', () => {
            const user = { email: 'user@test.com', name: 'Test', notify_bookmarks: false };
            const result = sendBookmarkNotification(user, record);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });

        test('does NOT send email when user is null', () => {
            const result = sendBookmarkNotification(null, record);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });

        test('does NOT send email when notify_bookmarks is undefined', () => {
            const user = { email: 'user@test.com', name: 'Test' };
            const result = sendBookmarkNotification(user, record);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });
    });

    describe('sendNewDataNotification', () => {
        const datasetLabel = 'National Expenditure Program';
        const cachedAt = '2024-11-15T08:30:00+08:00';

        test('sends email when notify_new_data is enabled', () => {
            const user = { email: 'user@test.com', name: 'Test', notify_new_data: true };
            const result = sendNewDataNotification(user, datasetLabel, cachedAt);
            expect(result).not.toBeNull();
            expect(result).toBeInstanceOf(Promise);
            expect(global.emailjs.send).toHaveBeenCalled();
        });

        test('does NOT send email when notify_new_data is disabled', () => {
            const user = { email: 'user@test.com', name: 'Test', notify_new_data: false };
            const result = sendNewDataNotification(user, datasetLabel, cachedAt);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });

        test('does NOT send email when user is null', () => {
            const result = sendNewDataNotification(null, datasetLabel, cachedAt);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });

        test('does NOT send email when notify_new_data is undefined', () => {
            const user = { email: 'user@test.com', name: 'Test' };
            const result = sendNewDataNotification(user, datasetLabel, cachedAt);
            expect(result).toBeNull();
            expect(global.emailjs.send).not.toHaveBeenCalled();
        });
    });
});
