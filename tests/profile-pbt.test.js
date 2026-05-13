/**
 * tests/profile-pbt.test.js
 *
 * Property-based test for Property 14: Notification Preference Gating.
 *
 * // Feature: civiclens, Property 14: Notification Preference Gating
 *
 * For any user with a given notification preference (bookmark or new-data),
 * an email notification of the corresponding type should be sent if and only
 * if the preference is enabled; no email of that type should be sent when the
 * preference is disabled, regardless of what action triggered the notification.
 *
 * **Validates: Requirements 12.3, 12.6**
 */

'use strict';

const fc = require('fast-check');
const {
    sendBookmarkNotification,
    sendNewDataNotification,
} = require('../assets/js/notifications');

// ─────────────────────────────────────────────────────────────────────────────
// Setup: mock emailjs globally before each test
// ─────────────────────────────────────────────────────────────────────────────

beforeEach(() => {
    global.emailjs = {
        init: jest.fn(),
        send: jest.fn().mockResolvedValue({ status: 200, text: 'OK' }),
    };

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
// Generators
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Generate a user object with arbitrary email, name, and preference booleans.
 */
const userArb = fc.record({
    email: fc.emailAddress(),
    name: fc.string({ minLength: 1, maxLength: 50 }),
    notify_bookmarks: fc.boolean(),
    notify_new_data: fc.boolean(),
});

/**
 * Generate a budget record with arbitrary agency, amount, and fiscal year.
 */
const recordArb = fc.record({
    agency: fc.string({ minLength: 1, maxLength: 100 }),
    amount: fc.double({ min: 0, max: 1e15, noNaN: true }),
    fiscal_year: fc.stringOf(fc.constantFrom('2020', '2021', '2022', '2023', '2024', '2025')),
});

/**
 * Generate a dataset label and cached-at timestamp.
 */
const datasetLabelArb = fc.string({ minLength: 1, maxLength: 100 });
const cachedAtArb = fc.date().map(d => d.toISOString());

// ─────────────────────────────────────────────────────────────────────────────
// Property 14: Notification Preference Gating
// ─────────────────────────────────────────────────────────────────────────────

describe('Property 14: Notification Preference Gating', () => {
    // Feature: civiclens, Property 14: Notification Preference Gating

    test('bookmark notification is sent if and only if notify_bookmarks is enabled', () => {
        fc.assert(
            fc.property(userArb, recordArb, (user, record) => {
                // Reset mock call count
                global.emailjs.send.mockClear();

                const result = sendBookmarkNotification(user, record);

                if (user.notify_bookmarks) {
                    // Preference enabled → email MUST be sent (result is a Promise)
                    if (result === null) return false;
                    if (global.emailjs.send.mock.calls.length !== 1) return false;
                } else {
                    // Preference disabled → email MUST NOT be sent (result is null)
                    if (result !== null) return false;
                    if (global.emailjs.send.mock.calls.length !== 0) return false;
                }

                return true;
            }),
            { numRuns: 20 }
        );
    });

    test('new data notification is sent if and only if notify_new_data is enabled', () => {
        fc.assert(
            fc.property(userArb, datasetLabelArb, cachedAtArb, (user, label, cachedAt) => {
                // Reset mock call count
                global.emailjs.send.mockClear();

                const result = sendNewDataNotification(user, label, cachedAt);

                if (user.notify_new_data) {
                    // Preference enabled → email MUST be sent (result is a Promise)
                    if (result === null) return false;
                    if (global.emailjs.send.mock.calls.length !== 1) return false;
                } else {
                    // Preference disabled → email MUST NOT be sent (result is null)
                    if (result !== null) return false;
                    if (global.emailjs.send.mock.calls.length !== 0) return false;
                }

                return true;
            }),
            { numRuns: 20 }
        );
    });
});
