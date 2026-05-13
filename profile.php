<?php
/**
 * Profile Page — profile.php
 *
 * Displays the authenticated user's profile information and notification
 * preference settings.
 *
 * Requirements: 10.1, 10.2, 10.3, 10.4, 10.5, 14.3, 14.4, 14.8
 */

// Task 17.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

require_once 'includes/auth.php';
require_once 'includes/csrf.php';
require_once 'includes/db.php';

// Task 17.1: requireAuth() — Requirement 10.1
$user      = requireAuth();
$csrfToken = generateCsrfToken();

// Task 17.2 & 17.3: Fetch user details from the database
$dbError       = false;
$notifyBookmarks = false;
$notifyNewData   = false;
$createdAt       = '';
$userName        = $user['name'] ?? $user['email'] ?? 'User';
$userEmail       = $user['email'] ?? '';
$userAvatar      = $user['avatar'] ?? '';

try {
    $db   = getDb();
    $stmt = $db->prepare(
        'SELECT notify_bookmarks, notify_new_data, created_at, name, email, avatar
         FROM users WHERE id = :id'
    );
    $stmt->execute([':id' => (int) $user['id']]);
    $row = $stmt->fetch();

    if ($row) {
        $notifyBookmarks = (bool) $row['notify_bookmarks'];
        $notifyNewData   = (bool) $row['notify_new_data'];
        $createdAt       = $row['created_at'] ?? '';
        $userName        = $row['name'] ?: $userName;
        $userEmail       = $row['email'] ?: $userEmail;
        $userAvatar      = $row['avatar'] ?: $userAvatar;
    }
} catch (\Exception $e) {
    // Task 17.3: If the database read fails, default both to unchecked and display an error
    $dbError         = true;
    $notifyBookmarks = false;
    $notifyNewData   = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 17.1: Browser tab title — Requirement 14.8 -->
    <title>Profile — CivicLens</title>

    <!-- Requirement 14.2: Inter font from Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Shared stylesheet -->
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        :root {
            --navy:       #1F3864;
            --blue:       #2E74B5;
            --light-bg:   #F5F5F5;
            --white:      #FFFFFF;
            --warn:       #FFF2CC;
            --error-bg:   #FCE4D6;
            --success-bg: #E2EFDA;
            --text:       #1a1a1a;
            --text-muted: #6b7280;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { font-size: 16px; scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            font-weight: 400;
            color: var(--text);
            background-color: var(--light-bg);
            line-height: 1.6;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }

        /* ── Sticky Navbar — Requirement 14.3 ── */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background-color: var(--white);
            border-bottom: 2px solid var(--navy);
            height: 64px;
            display: flex;
            align-items: center;
            padding: 0 2rem;
            justify-content: space-between;
        }

        .navbar__brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            color: var(--navy);
            font-weight: 700;
            font-size: 1.25rem;
        }

        .navbar__brand img { height: 32px; width: auto; }

        .navbar__right { display: flex; align-items: center; gap: 1rem; }

        .navbar__user { display: flex; align-items: center; gap: 0.625rem; }

        .navbar__avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--navy);
            flex-shrink: 0;
        }

        .navbar__username {
            font-weight: 500;
            font-size: 0.9375rem;
            color: var(--navy);
            white-space: nowrap;
        }

        .navbar__logout {
            text-decoration: none;
            color: var(--navy);
            font-weight: 500;
            font-size: 0.9375rem;
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            border: 1px solid var(--navy);
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .navbar__logout:hover { background-color: var(--navy); color: var(--white); }

        .navbar__hamburger {
            display: none;
            flex-direction: column;
            justify-content: center;
            gap: 5px;
            background: none;
            border: none;
            cursor: pointer;
            padding: 0.375rem;
            border-radius: 6px;
        }

        .navbar__hamburger span {
            display: block;
            width: 22px;
            height: 2px;
            background-color: var(--navy);
            border-radius: 2px;
        }

        @media (max-width: 767px) {
            .navbar__hamburger { display: flex; }
            .navbar__right {
                display: none;
                position: absolute;
                top: 64px;
                left: 0;
                right: 0;
                background-color: var(--white);
                border-bottom: 2px solid var(--navy);
                flex-direction: column;
                align-items: flex-start;
                padding: 1rem 2rem;
                gap: 0.75rem;
                z-index: 99;
            }
            .navbar__right.is-open { display: flex; }
        }

        main { flex: 1; }

        /* ── Page content ── */
        .page-content {
            max-width: 700px;
            margin: 0 auto;
            padding: 2rem 1.5rem;
        }

        .page-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 1.5rem;
        }

        /* ── Profile card ── */
        .profile-card {
            background-color: var(--white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border-radius: 8px;
            padding: 2rem;
            margin-bottom: 1.5rem;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 1.25rem;
            margin-bottom: 1.5rem;
        }

        .profile-avatar {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--navy);
            flex-shrink: 0;
        }

        .profile-info { flex: 1; }

        .profile-name {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 0.25rem;
        }

        .profile-email {
            font-size: 0.9375rem;
            color: var(--text-muted);
            margin-bottom: 0.25rem;
        }

        .profile-date {
            font-size: 0.8125rem;
            color: var(--text-muted);
        }

        /* ── Preferences form ── */
        .preferences-section {
            border-top: 1px solid #e5e7eb;
            padding-top: 1.5rem;
        }

        .preferences-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 1rem;
        }

        .checkbox-group {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 0.625rem;
            font-size: 0.9375rem;
            cursor: pointer;
        }

        .checkbox-label input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--navy);
            cursor: pointer;
        }

        .btn {
            padding: 0.5rem 1rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            font-weight: 500;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, opacity 0.15s ease;
        }

        .btn:disabled { opacity: 0.5; cursor: not-allowed; }

        .btn--primary { background-color: var(--navy); color: var(--white); }
        .btn--primary:hover:not(:disabled) { background-color: var(--blue); }

        .btn--danger {
            background-color: #C00000;
            color: var(--white);
        }
        .btn--danger:hover:not(:disabled) { background-color: #a00000; }

        /* ── Messages ── */
        .msg {
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
            border-radius: 6px;
            margin-top: 0.75rem;
            display: none;
        }

        .msg--success { background-color: var(--success-bg); color: #166534; }
        .msg--error   { background-color: var(--error-bg); color: #991b1b; }
        .msg--visible { display: block; }

        /* ── Revoke section ── */
        .revoke-section {
            border-top: 1px solid #e5e7eb;
            padding-top: 1.5rem;
            margin-top: 1.5rem;
        }

        .revoke-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: #991b1b;
            margin-bottom: 0.75rem;
        }

        .revoke-description {
            font-size: 0.9375rem;
            color: var(--text-muted);
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .revoke-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .revoke-link {
            font-size: 0.875rem;
            color: var(--blue);
            text-decoration: underline;
        }

        .revoke-link:hover { color: var(--navy); }

        /* ── Footer — Requirement 14.4 ── */
        .footer {
            background-color: var(--navy);
            color: var(--white);
            padding: 1.5rem 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .footer__logo { height: 30px; width: auto; }

        .footer__text {
            font-size: 0.875rem;
            color: var(--white);
            opacity: 0.85;
        }

        @media (max-width: 767px) {
            .footer { flex-direction: column; align-items: flex-start; }
            .page-content { padding: 1.25rem 1rem; }
            .profile-header { flex-direction: column; text-align: center; }
        }
            [data-theme="dark"] body, [data-theme="dark"] { background: #0f1117; color: #e5e7eb; }
        [data-theme="dark"] .navbar { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .navbar__brand { color: #fff; }
        [data-theme="dark"] .footer { background: #0a0b0e; }
        [data-theme="dark"] .page-content, [data-theme="dark"] .admin-content { color: #e5e7eb; }
        [data-theme="dark"] .page-title, [data-theme="dark"] h1, [data-theme="dark"] h2 { color: #f3f4f6; }
        [data-theme="dark"] .bookmark-card, [data-theme="dark"] .result-card, [data-theme="dark"] .admin-section, [data-theme="dark"] .profile-card { background: #1a1d27; border-color: #2d3140; box-shadow: none; }
        [data-theme="dark"] input, [data-theme="dark"] select, [data-theme="dark"] textarea { background: #0f1117; border-color: #374151; color: #e5e7eb; }
        [data-theme="dark"] .admin-table thead th { background: #1f2937; color: #9ca3af; }
        [data-theme="dark"] .admin-table tbody tr:hover { background: #1f2937; }
        [data-theme="dark"] .admin-table tbody td { color: #e5e7eb; border-color: #2d3140; }
    </style>

<script>(function(){var s=localStorage.getItem('civiclens-theme');if(s==='dark'||(!s&&window.matchMedia('(prefers-color-scheme:dark)').matches)){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <link rel="stylesheet" href="assets/css/animations.css">
</head>
<body>

    <!-- Sticky navbar — Requirement 14.3 -->
    <nav class="navbar" role="navigation" aria-label="Main navigation">
        <a href="dashboard.php" class="navbar__brand" aria-label="CivicLens home">
            <img src="assets/img/logo-icon.svg" alt="CivicLens icon" width="32" height="32">
            CivicLens
        </a>

        <button
            class="navbar__hamburger"
            id="navbar-hamburger"
            aria-label="Toggle navigation"
            aria-expanded="false"
            aria-controls="navbar-right"
            type="button"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>

        <div class="navbar__right" id="navbar-right">
            <div class="navbar__user">
                <img
                    src="<?= htmlspecialchars($userAvatar, ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?> avatar"
                    class="navbar__avatar"
                    width="32"
                    height="32"
                    onerror="this.src='/assets/img/logo-icon.png'"
                >
                <span class="navbar__username">
                    <?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <a href="logout.php" class="navbar__logout">Log out</a>
        </div>
    </nav>

    <main>
        <div class="page-content">
            <h1 class="page-title">My Profile</h1>

            <div class="profile-card">
                <!-- Task 17.2: User profile information -->
                <div class="profile-header">
                    <img
                        src="<?= htmlspecialchars($userAvatar, ENT_QUOTES, 'UTF-8') ?>"
                        alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?> avatar"
                        class="profile-avatar"
                        width="72"
                        height="72"
                        onerror="this.src='/assets/img/logo-icon.png'"
                    >
                    <div class="profile-info">
                        <p class="profile-name"><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="profile-email"><?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?></p>
                        <p class="profile-date">Member since <?= htmlspecialchars($createdAt ? date('F j, Y', strtotime($createdAt)) : 'Unknown', ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </div>

                <!-- Task 17.3: Notification preferences -->
                <div class="preferences-section">
                    <h2 class="preferences-title">Notification Preferences</h2>

                    <?php if ($dbError): ?>
                    <div class="msg msg--error msg--visible" role="alert">
                        Unable to load your preferences. Defaults have been applied.
                    </div>
                    <?php endif; ?>

                    <form id="preferences-form" aria-label="Notification preferences">
                        <div class="checkbox-group">
                            <label class="checkbox-label">
                                <input
                                    type="checkbox"
                                    id="notify-bookmarks"
                                    name="notify_bookmarks"
                                    <?= $notifyBookmarks ? 'checked' : '' ?>
                                >
                                Bookmark notifications
                            </label>
                            <label class="checkbox-label">
                                <input
                                    type="checkbox"
                                    id="notify-new-data"
                                    name="notify_new_data"
                                    <?= $notifyNewData ? 'checked' : '' ?>
                                >
                                New data notifications
                            </label>
                        </div>

                        <button type="submit" class="btn btn--primary" id="save-preferences-btn">
                            Save Preferences
                        </button>
                    </form>

                    <div id="preferences-success" class="msg msg--success" role="status" aria-live="polite">
                        Preferences saved successfully.
                    </div>
                    <div id="preferences-error" class="msg msg--error" role="alert" aria-live="assertive">
                        Failed to save preferences. Please try again.
                    </div>
                </div>

                <!-- Task 17.4: Revoke Access section -->
                <div class="revoke-section">
                    <h2 class="revoke-title">Revoke Access</h2>
                    <p class="revoke-description">
                        Revoking access will sign you out and remove your session. To fully disconnect
                        CivicLens from your Google account, visit the Google permissions page.
                    </p>
                    <div class="revoke-actions">
                        <button type="button" class="btn btn--danger" id="revoke-btn">
                            Revoke Access
                        </button>
                        <a
                            href="https://myaccount.google.com/permissions"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="revoke-link"
                        >
                            Google Account Permissions ↗
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer — Requirement 14.4 -->
    <footer class="footer" role="contentinfo">
        <img src="assets/img/logo-horizontal-white.svg" alt="CivicLens" class="footer__logo" height="30">
        <span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span>
    </footer>

    <!-- Inject CSRF token for JS -->
    <script>
        window.csrfToken = <?= json_encode($csrfToken) ?>;
    </script>

    <!-- Profile JS -->
    <script src="assets/js/profile.js"></script>

    <script>
        // Hamburger toggle
        (function () {
            var btn   = document.getElementById('navbar-hamburger');
            var right = document.getElementById('navbar-right');
            if (!btn || !right) { return; }
            btn.addEventListener('click', function () {
                var open = right.classList.toggle('is-open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        }());

        // Task 17.4: Revoke Access button
        (function () {
            var revokeBtn = document.getElementById('revoke-btn');
            if (!revokeBtn) { return; }
            revokeBtn.addEventListener('click', function () {
                // Clear the authentication cookie by setting it to expired
                document.cookie = 'civiclens_token=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;';
                // Redirect to index.php (session will be destroyed server-side on next request)
                window.location.href = '/logout.php';
            });
        }());
    </script>

</body>
</html>
