<?php
// Task 14.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

require_once 'includes/auth.php';
require_once 'includes/csrf.php';
$user = requireAuth();
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 14.5: Browser tab title — Requirement 14.8 -->
    <title>Search — CivicLens</title>

    <!-- Requirement 14.2: Inter font from Google Fonts at weights 400, 500, 600, 700 -->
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

        /* ── Base ── */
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

        html {
            font-size: 16px;
            scroll-behavior: smooth;
        }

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

        .navbar__brand img {
            height: 32px;
            width: auto;
        }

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

        /* ── Hamburger button — Requirement 14.9 ── */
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

        .navbar__hamburger:hover {
            background-color: var(--light-bg);
        }

        .navbar__hamburger span {
            display: block;
            width: 22px;
            height: 2px;
            background-color: var(--navy);
            border-radius: 2px;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        /* ── Responsive navbar — Requirement 14.9 ── */
        @media (max-width: 767px) {
            .navbar__hamburger {
                display: flex;
            }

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

            .navbar__right.is-open {
                display: flex;
            }

            .navbar__user {
                width: 100%;
            }

            .navbar__logout {
                width: 100%;
                text-align: center;
            }
        }

        /* ── Main content grows to fill space above footer ── */
        main {
            flex: 1;
            padding: 1.5rem 2rem;
            max-width: 1200px;
            width: 100%;
            margin: 0 auto;
        }

        @media (max-width: 767px) {
            main {
                padding: 1rem;
            }
        }

        /* ── Page heading ── */
        .search-heading {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 1.25rem;
        }

        /* ── Alert / error banner ── */
        .alert-banner {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            background-color: var(--error-bg);
            border: 1px solid #f4b8a0;
            border-radius: 8px;
            padding: 0.875rem 1rem;
            margin-bottom: 1.25rem;
            font-size: 0.9375rem;
            color: var(--text);
            line-height: 1.5;
        }

        .alert-banner--warn {
            background-color: var(--warn);
            border-color: #e6c84a;
        }

        .alert-banner__message {
            flex: 1;
        }

        .alert-banner__close {
            flex-shrink: 0;
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            font-size: 1.125rem;
            line-height: 1;
            padding: 0.125rem 0.25rem;
            border-radius: 4px;
            transition: color 0.15s ease, background-color 0.15s ease;
        }

        .alert-banner__close:hover {
            color: var(--text);
            background-color: rgba(0, 0, 0, 0.06);
        }

        /* ── Loading spinner — Requirement 8.2 ── */
        #loading-spinner {
            display: none;
            align-items: center;
            gap: 0.625rem;
            margin-bottom: 1.25rem;
            color: var(--text-muted);
            font-size: 0.875rem;
            font-weight: 500;
        }

        .spinner__ring {
            width: 20px;
            height: 20px;
            border: 2px solid #e5e7eb;
            border-top-color: var(--blue);
            border-radius: 50%;
            animation: spin 0.7s linear infinite;
            flex-shrink: 0;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* ── Search input — Requirement 8.3 ── */
        .search-bar {
            margin-bottom: 1.25rem;
        }

        #search-input {
            width: 100%;
            max-width: 600px;
            padding: 0.625rem 1rem;
            font-family: 'Inter', sans-serif;
            font-size: 1rem;
            color: var(--text);
            background-color: var(--white);
            border: 1px solid #d1d5db;
            border-radius: 8px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        #search-input:focus {
            outline: none;
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(46, 116, 181, 0.15);
        }

        #search-input::placeholder {
            color: var(--text-muted);
        }

        /* ── Filter chip groups — Requirement 8.4 ── */
        .filter-chips {
            display: flex;
            flex-direction: column;
            gap: 0.875rem;
            margin-bottom: 1.5rem;
        }

        .filter-chips__group {
            display: flex;
            align-items: flex-start;
            gap: 0.625rem;
            flex-wrap: wrap;
        }

        .filter-chips__label {
            font-size: 0.8125rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
            min-width: 60px;
            padding-top: 0.375rem;
            flex-shrink: 0;
        }

        .filter-chips__list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        /* Individual chip — Requirement 8.4 */
        .chip {
            display: inline-flex;
            align-items: center;
            padding: 0.3125rem 0.75rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--navy);
            background-color: var(--white);
            border: 1px solid #d1d5db;
            border-radius: 999px;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
            user-select: none;
        }

        .chip:hover {
            border-color: var(--blue);
            color: var(--blue);
        }

        .chip.is-active {
            background-color: var(--navy);
            border-color: var(--navy);
            color: var(--white);
        }

        .chip.is-active:hover {
            background-color: var(--blue);
            border-color: var(--blue);
        }

        /* ── Results container — Requirement 8.6 ── */
        #results-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 1rem;
        }

        @media (max-width: 767px) {
            #results-container {
                grid-template-columns: 1fr;
            }
        }

        /* ── Result card — Requirement 8.6 ── */
        .result-card {
            background-color: var(--white);
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            padding: 1.25rem;
            display: flex;
            flex-direction: column;
            gap: 0.625rem;
        }

        .result-card__agency {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
        }

        .result-card__program {
            font-size: 1rem;
            font-weight: 600;
            color: var(--navy);
            line-height: 1.4;
        }

        .result-card__meta {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem 1rem;
            font-size: 0.875rem;
            color: var(--text-muted);
        }

        .result-card__meta-item {
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }

        .result-card__meta-label {
            font-weight: 500;
            color: var(--text);
        }

        .result-card__amount {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--navy);
        }

        .result-card__actions {
            display: flex;
            gap: 0.625rem;
            margin-top: 0.25rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.4375rem 0.875rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.8125rem;
            font-weight: 500;
            border-radius: 6px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
            white-space: nowrap;
        }

        .btn--bookmark {
            background-color: var(--white);
            color: var(--navy);
            border-color: var(--navy);
        }

        .btn--bookmark:hover {
            background-color: var(--navy);
            color: var(--white);
        }

        .btn--share {
            background-color: var(--blue);
            color: var(--white);
            border-color: var(--blue);
        }

        .btn--share:hover {
            background-color: #255f96;
            border-color: #255f96;
        }

        /* ── Empty state — Requirement 8.5 ── */
        #empty-state {
            display: none;
            text-align: center;
            padding: 3rem 1rem;
            color: var(--text-muted);
            font-size: 1rem;
            grid-column: 1 / -1;
        }

        .empty-state__icon {
            font-size: 2.5rem;
            margin-bottom: 0.75rem;
        }

        .empty-state__text {
            font-weight: 500;
        }

        /* ── Banner container ── */
        #banner-container {
            margin-bottom: 0.5rem;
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

        .footer__logo {
            height: 30px;
            width: auto;
        }

        .footer__text {
            font-size: 0.875rem;
            color: var(--white);
            opacity: 0.85;
        }

        @media (max-width: 767px) {
            .footer {
                flex-direction: column;
                align-items: flex-start;
            }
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

        <!-- Hamburger button (visible on mobile only) — Requirement 14.9 -->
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
        <h1 class="search-heading">Search Budget Records</h1>

        <!-- Dynamic banner container (error / stale banners injected by JS) -->
        <div id="banner-container" aria-live="polite"></div>

        <!-- Task 14.2: Loading spinner — Requirement 8.2 -->
        <div id="loading-spinner" role="status" aria-live="polite" aria-label="Loading budget data">
            <span class="spinner__ring" aria-hidden="true"></span>
            <span>Loading budget data…</span>
        </div>

        <!-- Task 14.2: Search input — Requirement 8.3 -->
        <div class="search-bar">
            <label for="search-input" class="sr-only">Search budget records</label>
            <input
                type="search"
                id="search-input"
                placeholder="Search by agency, program, or fiscal year…"
                aria-label="Search budget records"
                autocomplete="off"
            >
        </div>

        <!-- Task 14.2: Filter chip groups — Requirement 8.4 -->
        <div class="filter-chips" aria-label="Filter options">
            <!-- Year chips -->
            <div class="filter-chips__group">
                <span class="filter-chips__label" id="chips-year-label">Year</span>
                <div
                    class="filter-chips__list"
                    id="chips-year"
                    role="group"
                    aria-labelledby="chips-year-label"
                ></div>
            </div>

            <!-- Agency chips -->
            <div class="filter-chips__group">
                <span class="filter-chips__label" id="chips-agency-label">Agency</span>
                <div
                    class="filter-chips__list"
                    id="chips-agency"
                    role="group"
                    aria-labelledby="chips-agency-label"
                ></div>
            </div>

            <!-- Sector chips -->
            <div class="filter-chips__group">
                <span class="filter-chips__label" id="chips-sector-label">Sector</span>
                <div
                    class="filter-chips__list"
                    id="chips-sector"
                    role="group"
                    aria-labelledby="chips-sector-label"
                ></div>
            </div>
        </div>

        <!-- Task 14.3: Results container and empty-state placeholder — Requirements 8.5, 8.6 -->
        <div id="results-container" aria-label="Search results" aria-live="polite">
            <!-- Result cards injected by search.js -->

            <!-- Task 14.3: Empty-state message — Requirement 8.5, 14.7 -->
            <div id="empty-state" role="status" aria-live="polite">
                <div class="empty-state__icon" aria-hidden="true">🔍</div>
                <p class="empty-state__text">No records match your search.</p>
            </div>
        </div>
    </main>

    <!-- Footer — Requirement 14.4 -->
    <footer class="footer" role="contentinfo">
        <img
            src="assets/img/logo-horizontal-white.svg"
            alt="CivicLens logo"
            class="footer__logo"
            height="30"
        >
        <span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span>
    </footer>

    <!-- Task 14.4: Inject CSRF token and EMAILJS_PUBLIC_KEY as JS variables — Requirement 13.5 -->
    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        window.EMAILJS_PUBLIC_KEY = <?= json_encode(defined('EMAILJS_PUBLIC_KEY') ? EMAILJS_PUBLIC_KEY : '') ?>;
    </script>

    <!-- Hamburger toggle script -->
    <script>
        (function () {
            var hamburger = document.getElementById('navbar-hamburger');
            var navRight  = document.getElementById('navbar-right');
            if (hamburger && navRight) {
                hamburger.addEventListener('click', function () {
                    var isOpen = navRight.classList.toggle('is-open');
                    hamburger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                });
            }
        })();
    </script>

    <!-- Task 14.6–14.11: Search page JavaScript -->
    <script src="assets/js/search.js"></script>

</body>
</html>
