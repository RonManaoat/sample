<?php
/**
 * Bookmarks Page — bookmarks.php
 *
 * Displays the authenticated user's saved bookmarks with inline annotation
 * editing and delete functionality.
 *
 * Requirements: 7.1, 7.4, 7.5, 7.6, 7.7, 7.8, 7.9, 7.10, 7.11, 14.3, 14.4,
 *               14.5, 14.6, 14.7, 14.8
 */

// Task 15.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

require_once 'includes/auth.php';
require_once 'includes/csrf.php';

$user      = requireAuth();
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 15.1: Browser tab title — Requirement 14.8 -->
    <title>Bookmarks — CivicLens</title>

    <!-- Requirement 14.2: Inter font from Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Shared stylesheet -->
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* ── CSS custom properties — Requirement 14.1 ── */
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

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        .sr-only {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }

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
            letter-spacing: -0.01em;
        }

        .navbar__brand img { height: 32px; width: auto; }

        .navbar__right {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .navbar__user {
            display: flex;
            align-items: center;
            gap: 0.625rem;
        }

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
            white-space: nowrap;
        }

        .navbar__logout:hover {
            background-color: var(--navy);
            color: var(--white);
        }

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
            transition: background-color 0.15s ease;
        }

        .navbar__hamburger:hover { background-color: var(--light-bg); }

        .navbar__hamburger span {
            display: block;
            width: 22px;
            height: 2px;
            background-color: var(--navy);
            border-radius: 2px;
            transition: transform 0.2s ease, opacity 0.2s ease;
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
            .navbar__user { width: 100%; }
            .navbar__logout { width: 100%; text-align: center; }
        }

        main { flex: 1; }

        /* ── Page content ── */
        .page-content {
            max-width: 900px;
            margin: 0 auto;
            padding: 2rem 1.5rem;
        }

        .page-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 1.5rem;
        }

        /* ── Skeleton loader — Requirement 14.5 ── */
        .skeleton {
            background: linear-gradient(
                90deg,
                #e5e7eb 25%,
                #f3f4f6 50%,
                #e5e7eb 75%
            );
            background-size: 200% 100%;
            animation: shimmer 1.4s ease-in-out infinite;
            border-radius: 4px;
        }

        @keyframes shimmer {
            0%   { background-position: 200% 0; }
            100% { background-position: -200% 0; }
        }

        .skeleton-card {
            background-color: var(--white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border-radius: 8px;
            padding: 1.25rem;
            margin-bottom: 1rem;
        }

        .skeleton-line {
            height: 1rem;
            border-radius: 4px;
            margin-bottom: 0.625rem;
        }

        .skeleton-line--wide  { width: 60%; }
        .skeleton-line--med   { width: 40%; }
        .skeleton-line--short { width: 25%; }

        /* ── Bookmark cards grid ── */
        #bookmarks-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 1rem;
        }

        /* ── Bookmark card ── */
        .bookmark-card {
            background-color: var(--white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border-radius: 8px;
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        .bookmark-card__agency {
            font-size: 1rem;
            font-weight: 700;
            color: var(--navy);
            line-height: 1.3;
        }

        .bookmark-card__meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .bookmark-card__badge {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.25rem 0.625rem;
            border-radius: 999px;
            background-color: #EEF2FF;
            color: var(--navy);
            white-space: nowrap;
        }

        .bookmark-card__amount {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--blue);
        }

        .bookmark-card__annotation {
            font-size: 0.875rem;
            color: var(--text-muted);
            font-style: italic;
            min-height: 1.25rem;
        }

        .bookmark-card__annotation--placeholder {
            color: #9ca3af;
        }

        /* ── Inline annotation editor ── */
        .annotation-editor {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .annotation-editor__textarea {
            width: 100%;
            padding: 0.5rem 0.75rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            color: var(--text);
            background-color: var(--white);
            border: 1px solid #d1d5db;
            border-radius: 6px;
            resize: vertical;
            min-height: 72px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .annotation-editor__textarea:focus {
            outline: none;
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(46, 116, 181, 0.15);
        }

        .annotation-editor__actions {
            display: flex;
            gap: 0.5rem;
            align-items: center;
        }

        .btn {
            padding: 0.375rem 0.875rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            font-weight: 500;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, opacity 0.15s ease;
        }

        .btn:disabled { opacity: 0.5; cursor: not-allowed; }

        .btn--primary {
            background-color: var(--navy);
            color: var(--white);
        }

        .btn--primary:hover:not(:disabled) { background-color: var(--blue); }

        .btn--danger {
            background-color: transparent;
            color: #dc2626;
            border: 1px solid #dc2626;
        }

        .btn--danger:hover:not(:disabled) {
            background-color: #dc2626;
            color: var(--white);
        }

        .btn--sm {
            padding: 0.25rem 0.625rem;
            font-size: 0.8125rem;
        }

        /* ── Inline feedback messages ── */
        .inline-msg {
            font-size: 0.8125rem;
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
        }

        .inline-msg--success {
            color: #166534;
            background-color: var(--success-bg);
        }

        .inline-msg--error {
            color: #991b1b;
            background-color: var(--error-bg);
        }

        /* ── Empty state — Requirement 14.7 ── */
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--text-muted);
        }

        .empty-state__icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            display: block;
        }

        .empty-state__title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 0.5rem;
        }

        .empty-state__text {
            font-size: 0.9375rem;
        }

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
            #bookmarks-container { grid-template-columns: 1fr; }
        }

        /* ── Confirmation dialog overlay ── */
        .dialog-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background-color: rgba(0, 0, 0, 0.45);
            z-index: 200;
            align-items: center;
            justify-content: center;
        }

        .dialog-overlay.is-open { display: flex; }

        .dialog {
            background-color: var(--white);
            border-radius: 10px;
            padding: 1.75rem;
            max-width: 420px;
            width: 90%;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.18);
        }

        .dialog__title {
            font-size: 1.0625rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 0.625rem;
        }

        .dialog__body {
            font-size: 0.9375rem;
            color: var(--text);
            margin-bottom: 1.25rem;
            line-height: 1.5;
        }

        .dialog__actions {
            display: flex;
            gap: 0.75rem;
            justify-content: flex-end;
        }

        .btn--outline {
            background-color: transparent;
            color: var(--navy);
            border: 1px solid var(--navy);
        }

        .btn--outline:hover:not(:disabled) {
            background-color: var(--navy);
            color: var(--white);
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

    <!-- Sticky navbar -->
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
                    src="<?= htmlspecialchars($user['avatar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($user['name'] ?? 'User', ENT_QUOTES, 'UTF-8') ?> avatar"
                    class="navbar__avatar"
                    width="32"
                    height="32"
                    onerror="this.src='/assets/img/logo-icon.png'"
                >
                <span class="navbar__username">
                    <?= htmlspecialchars($user['name'] ?? $user['email'] ?? 'User', ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <a href="logout.php" class="navbar__logout">Log out</a>
        </div>
    </nav>

    <main>
        <div class="page-content">
            <h1 class="page-title">My Bookmarks</h1>

            <!-- Task 15.2: Skeleton loader placeholders — Requirement 14.5 -->
            <div id="bookmarks-skeleton" aria-label="Loading bookmarks" aria-live="polite">
                <?php for ($i = 0; $i < 3; $i++): ?>
                <div class="skeleton-card" aria-hidden="true">
                    <div class="skeleton skeleton-line skeleton-line--wide"></div>
                    <div class="skeleton skeleton-line skeleton-line--med"></div>
                    <div class="skeleton skeleton-line skeleton-line--short"></div>
                    <div class="skeleton skeleton-line skeleton-line--wide" style="height:3rem;margin-top:0.5rem;"></div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Task 15.3 & 15.6: Bookmark cards container and empty state -->
            <div id="bookmarks-container" role="list" aria-label="Bookmarks" style="display:none;"></div>

            <!-- Task 15.6: Empty state — Requirement 14.7 -->
            <div id="bookmarks-empty" class="empty-state" style="display:none;" role="status">
                <span class="empty-state__icon" aria-hidden="true">🔖</span>
                <p class="empty-state__title">No bookmarks yet</p>
                <p class="empty-state__text">
                    Bookmark budget records from the
                    <a href="dashboard.php">Dashboard</a> or
                    <a href="search.php">Search</a> page to see them here.
                </p>
            </div>

            <!-- Error banner container -->
            <div id="error-banner" style="display:none;" role="alert" aria-live="assertive"
                 style="background-color:var(--error-bg);border:1px solid #f4b8a0;border-radius:8px;padding:0.875rem 1rem;margin-bottom:1rem;font-size:0.9375rem;">
            </div>
        </div>
    </main>

    <!-- Task 15.5: Delete confirmation dialog — Requirement 14.6 -->
    <div class="dialog-overlay" id="delete-dialog" role="dialog" aria-modal="true" aria-labelledby="dialog-title">
        <div class="dialog">
            <p class="dialog__title" id="dialog-title">Delete Bookmark</p>
            <p class="dialog__body" id="dialog-body">Are you sure you want to delete this bookmark? This action cannot be undone.</p>
            <div class="dialog__actions">
                <button type="button" class="btn btn--outline" id="dialog-cancel">Cancel</button>
                <button type="button" class="btn btn--danger" id="dialog-confirm">Delete</button>
            </div>
        </div>
    </div>

    <!-- Footer — Requirement 14.4 -->
    <footer class="footer" role="contentinfo">
        <img src="assets/img/logo-horizontal-white.svg" alt="CivicLens" class="footer__logo" height="30">
        <span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span>
    </footer>

    <!-- Inject CSRF token and user preferences for JS -->
    <script>
        window.csrfToken = <?= json_encode($csrfToken) ?>;
        window.notifyBookmarks = <?= json_encode((bool)($user['notify_bookmarks'] ?? true)) ?>;
        window.currentUser = {
            id:    <?= json_encode($user['id'] ?? null) ?>,
            email: <?= json_encode($user['email'] ?? '') ?>,
            name:  <?= json_encode($user['name'] ?? '') ?>
        };
    </script>

    <!-- EmailJS SDK -->
    <script src="https://cdn.jsdelivr.net/npm/@emailjs/browser@4/dist/email.min.js"></script>

    <!-- Bookmarks JS -->
    <script src="assets/js/dashboard-utils.js"></script>
    <script src="assets/js/bookmarks.js"></script>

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
    </script>

</body>
</html>
