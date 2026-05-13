<?php
session_start();
require_once '.env.php';
require_once 'includes/csrf.php';
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CivicLens</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #1F3864;
            --blue: #2E74B5;
            --green: #2D6A4F;
            --bg: #f8f9fa;
            --card-bg: #ffffff;
            --card-border: #e5e7eb;
            --text: #1a1a1a;
            --text-muted: #6b7280;
            --footer-bg: #1F3864;
        }

        [data-theme="dark"] {
            --bg: #0f1117;
            --card-bg: #1a1d27;
            --card-border: #2d3140;
            --text: #e5e7eb;
            --text-muted: #9ca3af;
            --footer-bg: #0a0b0e;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { font-size: 16px; scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            color: var(--text);
            background: var(--bg);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Navbar */
        .navbar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: var(--card-bg);
            border-bottom: 1px solid var(--card-border);
            height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
        }

        .navbar__brand {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            text-decoration: none;
            color: var(--navy);
            font-weight: 700;
            font-size: 1.125rem;
        }

        [data-theme="dark"] .navbar__brand { color: #ffffff; }

        .navbar__brand img { height: 28px; width: 28px; }

        .navbar__signin {
            text-decoration: none;
            color: var(--navy);
            font-weight: 500;
            font-size: 0.9375rem;
            padding: 0.5rem 1rem;
            border-radius: 8px;
            border: 1px solid var(--card-border);
            transition: background 0.15s, color 0.15s;
        }

        .navbar__signin:hover { background: var(--navy); color: #fff; }
        [data-theme="dark"] .navbar__signin { color: #e5e7eb; border-color: #374151; }
        [data-theme="dark"] .navbar__signin:hover { background: #2E74B5; color: #fff; border-color: #2E74B5; }

        /* Hero */
        .hero {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 5rem 2rem 4rem;
        }

        .hero__logo {
            width: 72px;
            height: 72px;
            margin-bottom: 1.5rem;
        }

        .hero__title {
            font-size: 3rem;
            font-weight: 700;
            color: var(--navy);
            letter-spacing: -0.03em;
            margin-bottom: 0.5rem;
        }

        [data-theme="dark"] .hero__title { color: #ffffff; }

        .hero__tagline {
            font-size: 1.25rem;
            font-weight: 500;
            color: var(--blue);
            margin-bottom: 1rem;
        }

        [data-theme="dark"] .hero__tagline { color: #6EE7B7; }

        .hero__description {
            font-size: 1rem;
            color: var(--text-muted);
            max-width: 480px;
            margin-bottom: 2.5rem;
        }

        .btn-google {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            background: var(--navy);
            color: #ffffff;
            text-decoration: none;
            font-weight: 600;
            font-size: 1rem;
            padding: 0.875rem 2rem;
            border-radius: 8px;
            transition: background 0.15s, box-shadow 0.15s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .btn-google:hover {
            background: var(--blue);
            box-shadow: 0 4px 16px rgba(46,116,181,0.25);
        }

        .btn-google svg { flex-shrink: 0; }

        /* Features */
        .features {
            padding: 4rem 2rem;
            background: var(--card-bg);
            border-top: 1px solid var(--card-border);
        }

        .features__inner {
            max-width: 820px;
            margin: 0 auto;
        }

        .features__heading {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--navy);
            text-align: center;
            margin-bottom: 2rem;
        }

        [data-theme="dark"] .features__heading { color: #ffffff; }

        .features__grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        .feature-card {
            background: var(--bg);
            border: 1px solid var(--card-border);
            border-radius: 12px;
            padding: 1.75rem;
            transition: box-shadow 0.15s;
        }

        .feature-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
        }

        [data-theme="dark"] .feature-card { background: #0f1117; }

        .feature-card__icon {
            width: 36px;
            height: 36px;
            background: #E8F5E9;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 1rem;
        }

        [data-theme="dark"] .feature-card__icon { background: #1B4332; }

        .feature-card__icon svg { width: 20px; height: 20px; color: var(--green); }
        [data-theme="dark"] .feature-card__icon svg { color: #6EE7B7; }

        .feature-card__title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 0.5rem;
        }

        .feature-card__text {
            font-size: 0.9375rem;
            color: var(--text-muted);
            line-height: 1.6;
        }

        /* Footer */
        .footer {
            background: var(--footer-bg);
            color: #ffffff;
            text-align: center;
            padding: 1.5rem 2rem;
            font-size: 0.875rem;
            opacity: 0.9;
        }

        /* Dark mode toggle */
        .theme-toggle {
            background: none;
            border: 1px solid var(--card-border);
            border-radius: 8px;
            padding: 0.5rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            transition: background 0.15s;
            margin-left: 0.75rem;
        }

        .theme-toggle:hover { background: var(--bg); }
        [data-theme="dark"] .theme-toggle:hover { background: #2d3140; }
        .theme-toggle svg { width: 18px; height: 18px; }

        .navbar__right { display: flex; align-items: center; }

        /* Responsive */
        @media (max-width: 767px) {
            .hero__title { font-size: 2.25rem; }
            .hero { padding: 3rem 1.5rem 2.5rem; }
            .features__grid { grid-template-columns: 1fr; }
            .features { padding: 3rem 1.5rem; }
            .navbar { padding: 0 1.25rem; }
        }
    </style>
    <script>
        window.csrfToken = <?= json_encode($csrfToken) ?>;
    </script>
    <link rel="stylesheet" href="assets/css/animations.css">
</head>
<body>
<div class="bg-animated"></div>
<div class="bg-dots"></div>

<nav class="navbar" role="navigation" aria-label="Main navigation">
    <a href="index.php" class="navbar__brand" aria-label="CivicLens home">
        <img src="assets/img/logo-icon.svg" alt="CivicLens" width="28" height="28">
        CivicLens
    </a>
    <div class="navbar__right">
        <a href="login.php" class="navbar__signin">Sign in</a>
        <button class="theme-toggle" id="theme-toggle" aria-label="Toggle dark mode" title="Toggle dark mode">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0112.003 21c-5.385 0-9.75-4.365-9.75-9.75 0-4.514 3.063-8.31 7.222-9.422a.75.75 0 01.958.884 8.25 8.25 0 0011.339 11.339.75.75 0 01.884.958z"/>
            </svg>
        </button>
    </div>
</nav>

<main>
    <section class="hero" aria-labelledby="hero-title">
        <img src="assets/img/logo-icon.svg" alt="CivicLens logo" class="hero__logo" width="72" height="72">
        <h1 class="hero__title" id="hero-title">CivicLens</h1>
        <p class="hero__tagline">See where the money goes.</p>
        <p class="hero__description">
            Explore Philippine government budget data from DBM and data.gov.ph.
            Track spending, compare agencies, and share insights — all in one place.
        </p>
        <a href="login.php" class="btn-google btn-animated" aria-label="Sign in with Google">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59a14.5 14.5 0 010-9.18l-7.98-6.19a24.01 24.01 0 000 21.56l7.98-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                <path fill="none" d="M0 0h48v48H0z"/>
            </svg>
            Sign in with Google
        </a>
    </section>

    <section class="features" aria-labelledby="features-heading">
        <div class="features__inner">
            <h2 class="features__heading" id="features-heading">Powered by Open Data</h2>
            <div class="features__grid stagger-children">
                <article class="feature-card hover-lift">
                    <div class="feature-card__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.332A48.36 48.36 0 0012 9.75a48.36 48.36 0 00-7.5.582V21"/>
                        </svg>
                    </div>
                    <h3 class="feature-card__title">Department of Budget and Management</h3>
                    <p class="feature-card__text">
                        The DBM formulates and oversees the Philippine national budget. CivicLens
                        visualizes their published appropriation, obligation, and disbursement records
                        so you can see how public funds are allocated across agencies.
                    </p>
                </article>
                <article class="feature-card hover-lift">
                    <div class="feature-card__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75"/>
                        </svg>
                    </div>
                    <h3 class="feature-card__title">data.gov.ph Open Data Portal</h3>
                    <p class="feature-card__text">
                        The Philippine government's CKAN-powered open data portal provides free,
                        machine-readable datasets. CivicLens fetches and caches budget data
                        server-side, giving you fast, searchable access without raw CSV files.
                    </p>
                </article>
            </div>
        </div>
    </section>
</main>

<footer class="footer" role="contentinfo">
    ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan
</footer>

<script>
(function() {
    const toggle = document.getElementById('theme-toggle');
    const html = document.documentElement;
    const stored = localStorage.getItem('civiclens-theme') || localStorage.getItem('civiclens-theme');
    if (stored === 'dark' || (!stored && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
        html.setAttribute('data-theme', 'dark');
    }
    toggle.addEventListener('click', function() {
        const isDark = html.getAttribute('data-theme') === 'dark';
        if (isDark) {
            html.removeAttribute('data-theme');
            localStorage.setItem('civiclens-theme', 'light');
        } else {
            html.setAttribute('data-theme', 'dark');
            localStorage.setItem('civiclens-theme', 'dark');
        }
    });

    // Scroll reveal
    const reveals = document.querySelectorAll('.feature-card');
    reveals.forEach(el => el.classList.add('reveal'));
    const observer = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
            }
        });
    }, { threshold: 0.1 });
    reveals.forEach(el => observer.observe(el));
})();
</script>

</body>
</html>
