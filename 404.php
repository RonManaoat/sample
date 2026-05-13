<?php
// Task 21.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

// Task 21.2: Set HTTP response code to 404 — Requirement 14.3
http_response_code(404);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 21: Browser tab title — Requirement 14.8 -->
    <title>404 — CivicLens</title>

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
            --text:       #1a1a1a;
            --text-muted: #6b7280;
        }

        /* ── Base ── */
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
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

        /* ── Sticky Navbar — Requirement 14.3, Task 21.5 ── */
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

        .navbar__links {
            display: flex;
            align-items: center;
            gap: 1rem;
            list-style: none;
        }

        .navbar__links a {
            text-decoration: none;
            color: var(--navy);
            font-weight: 500;
            font-size: 0.9375rem;
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            transition: background-color 0.15s ease;
        }

        .navbar__links a:hover {
            background-color: var(--light-bg);
        }

        /* ── Main content grows to fill space above footer ── */
        main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        /* ── 404 content — Task 21.3, 21.4 ── */
        .not-found {
            text-align: center;
            padding: 4rem 2rem;
        }

        .not-found__logo {
            display: block;
            width: 64px;
            height: auto;
            margin: 0 auto 1.5rem;
        }

        .not-found__heading {
            font-size: 2rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 0.75rem;
        }

        .not-found__message {
            font-size: 1rem;
            color: var(--text-muted);
            max-width: 400px;
            margin: 0 auto 2rem;
        }

        .not-found__link {
            display: inline-block;
            background-color: var(--blue);
            color: var(--white);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9375rem;
            padding: 0.625rem 1.5rem;
            border-radius: 8px;
            transition: background-color 0.15s ease;
        }

        .not-found__link:hover {
            background-color: var(--navy);
        }

        /* ── Footer — Requirement 14.4, Task 21.5 ── */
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

    <!-- Task 21.5: Sticky navbar consistent with other pages — Requirement 14.3 -->
    <nav class="navbar" role="navigation" aria-label="Main navigation">
        <a href="index.php" class="navbar__brand" aria-label="CivicLens home">
            <img src="assets/img/logo-icon.svg" alt="CivicLens icon" width="32" height="32">
            CivicLens
        </a>
        <ul class="navbar__links">
            <li>
                <a href="index.php">Home</a>
            </li>
        </ul>
    </nav>

    <main>
        <!-- Task 21.3: logo-icon.png at 64px wide, centered — Task 21.4: not-found message and link -->
        <div class="not-found">
            <img
                src="assets/img/logo-icon.svg"
                alt="CivicLens logo"
                class="not-found__logo"
                width="64"
                height="64"
            >
            <h1 class="not-found__heading">Page Not Found</h1>
            <p class="not-found__message">
                The page you're looking for doesn't exist or has been moved.
            </p>
            <a href="index.php" class="not-found__link">Go to Home</a>
        </div>
    </main>

    <!-- Task 21.5: Footer consistent with other pages — Requirement 14.4 -->
    <footer class="footer" role="contentinfo">
        <img
            src="assets/img/logo-horizontal-white.svg"
            alt="CivicLens"
            class="footer__logo"
            height="30"
        >
        <span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span>
    </footer>

</body>
</html>
