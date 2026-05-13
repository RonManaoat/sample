<?php
/**
 * Share Card Public Page — share.php
 *
 * Publicly accessible (no authentication required).
 * Reads the "id" query parameter, increments view_count, and renders the
 * shared budget record card.
 *
 * Requirements: 9.8, 9.9, 9.10, 9.11, 9.12
 * Tasks: 16.3, 16.4, 16.5, 16.6, 16.7
 */

// Task 16.3: session_start() and require_once '.env.php' as first executable statements
session_start();
require_once '.env.php';

require_once 'includes/db.php';
require_once 'includes/helpers.php';

// -------------------------------------------------------------------------
// Task 16.3 — Read the "id" query parameter
// -------------------------------------------------------------------------
$shareId = trim((string) ($_GET['id'] ?? ''));

$card    = null;
$notFound = false;

if ($shareId === '') {
    // Task 16.6: Missing id parameter → not-found
    $notFound = true;
} else {
    // Task 16.3: Increment view_count and fetch the card in a single transaction
    try {
        $db = getDb();

        // Increment view_count using a parameterized query (Task 16.2 pattern)
        $updateStmt = $db->prepare(
            'UPDATE shared_cards SET view_count = view_count + 1 WHERE id = :id'
        );
        $updateStmt->execute([':id' => $shareId]);

        if ($updateStmt->rowCount() === 0) {
            // No matching record
            $notFound = true;
        } else {
            // Fetch the card data
            $selectStmt = $db->prepare(
                'SELECT id, agency, program, fiscal_year, amount, expenditure_class, view_count
                 FROM shared_cards
                 WHERE id = :id
                 LIMIT 1'
            );
            $selectStmt->execute([':id' => $shareId]);
            $card = $selectStmt->fetch();

            if ($card === false) {
                $notFound = true;
            }
        }
    } catch (\Exception $e) {
        // DB failure — treat as not found to avoid leaking error details
        $notFound = true;
    }
}

// Build the current page URL for the "Copy Link" button
$protocol    = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$host        = $_SERVER['HTTP_HOST'] ?? 'localhost';
$currentUrl  = $protocol . '://' . $host . '/share.php?id=' . urlencode($shareId);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 16.7: Browser tab title — Requirement 14.8 -->
    <title>Shared Budget Record — CivicLens</title>

    <!-- Inter font from Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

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

        html {
            font-size: 16px;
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

        .navbar__signin {
            text-decoration: none;
            color: var(--navy);
            font-weight: 500;
            font-size: 0.9375rem;
            padding: 0.375rem 0.75rem;
            border-radius: 6px;
            border: 1px solid var(--navy);
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .navbar__signin:hover {
            background-color: var(--navy);
            color: var(--white);
        }

        /* ── Main content ── */
        main {
            flex: 1;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 2.5rem 1rem;
        }

        /* ── Share card container ── */
        .share-wrapper {
            width: 100%;
            max-width: 560px;
        }

        /* ── Share card — Task 16.3, 16.4 ── */
        .share-card {
            background-color: var(--white);
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
            padding: 2rem;
            margin-bottom: 1.25rem;
        }

        /* Task 16.4: Logo in top left at 40px wide */
        .share-card__header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }

        .share-card__logo {
            width: 40px;
            height: auto;
            flex-shrink: 0;
        }

        .share-card__brand {
            font-weight: 700;
            font-size: 1rem;
            color: var(--navy);
        }

        .share-card__badge {
            display: inline-block;
            font-size: 0.6875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--blue);
            background-color: #EBF3FB;
            border-radius: 4px;
            padding: 0.125rem 0.5rem;
            margin-left: auto;
        }

        /* Record fields */
        .share-card__fields {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .share-card__field {
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
        }

        .share-card__label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-muted);
        }

        .share-card__value {
            font-size: 1rem;
            font-weight: 500;
            color: var(--text);
        }

        .share-card__value--amount {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--navy);
        }

        /* ── Actions row ── */
        .share-actions {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
            margin-top: 1.5rem;
        }

        /* Task 16.5: Copy Link button */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.5rem 1.125rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.9375rem;
            font-weight: 500;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
            text-decoration: none;
        }

        .btn--primary {
            background-color: var(--navy);
            color: var(--white);
        }

        .btn--primary:hover {
            background-color: var(--blue);
        }

        .btn--secondary {
            background-color: var(--white);
            color: var(--navy);
            border: 1px solid var(--navy);
        }

        .btn--secondary:hover {
            background-color: var(--navy);
            color: var(--white);
        }

        /* Copy confirmation message */
        #copy-confirm {
            display: none;
            font-size: 0.875rem;
            color: #2d7a2d;
            font-weight: 500;
            align-items: center;
            gap: 0.25rem;
        }

        #copy-confirm.is-visible {
            display: flex;
        }

        /* Copy fallback message */
        #copy-fallback {
            display: none;
            font-size: 0.875rem;
            color: var(--text-muted);
            margin-top: 0.5rem;
        }

        #copy-fallback.is-visible {
            display: block;
        }

        /* ── Not-found state — Task 16.6 ── */
        .not-found {
            background-color: var(--white);
            border-radius: 12px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.10);
            padding: 3rem 2rem;
            text-align: center;
        }

        .not-found__icon {
            font-size: 3rem;
            margin-bottom: 1rem;
        }

        .not-found__title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 0.5rem;
        }

        .not-found__message {
            font-size: 0.9375rem;
            color: var(--text-muted);
            margin-bottom: 1.5rem;
        }

        .not-found__link {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            color: var(--blue);
            font-weight: 500;
            text-decoration: none;
            font-size: 0.9375rem;
        }

        .not-found__link:hover {
            text-decoration: underline;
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

            main {
                padding: 1.5rem 1rem;
            }
        }
    </style>

<script>(function(){var s=localStorage.getItem('civiclens-theme');if(s==='dark'||(!s&&window.matchMedia('(prefers-color-scheme:dark)').matches)){document.documentElement.setAttribute('data-theme','dark');}})();</script>
    <link rel="stylesheet" href="assets/css/animations.css">
</head>
<body>

    <!-- Sticky navbar — Requirement 14.3 -->
    <nav class="navbar" role="navigation" aria-label="Main navigation">
        <a href="index.php" class="navbar__brand" aria-label="CivicLens home">
            <img src="assets/img/logo-icon.svg" alt="CivicLens icon" width="32" height="32">
            CivicLens
        </a>
        <a href="index.php" class="navbar__signin">Sign in</a>
    </nav>

    <main>
        <div class="share-wrapper">

            <?php if ($notFound): ?>
            <!-- Task 16.6: Not-found state — Requirement 9.12 -->
            <div class="not-found" role="main" aria-label="Record not found">
                <div class="not-found__icon" aria-hidden="true">🔍</div>
                <h1 class="not-found__title">Record Not Found</h1>
                <p class="not-found__message">
                    This shared budget record does not exist or the link may be invalid.
                </p>
                <a href="index.php" class="not-found__link">
                    ← Return to CivicLens
                </a>
            </div>

            <?php else: ?>
            <!-- Task 16.3, 16.4: Share card — Requirements 9.9, 9.10 -->
            <article class="share-card" aria-label="Shared budget record">

                <!-- Task 16.4: logo-icon.png at 40px wide in top left — Requirement 9.10 -->
                <div class="share-card__header">
                    <img
                        src="assets/img/logo-icon.svg"
                        alt="CivicLens"
                        class="share-card__logo"
                        width="40"
                    >
                    <span class="share-card__brand">CivicLens</span>
                    <span class="share-card__badge">Budget Record</span>
                </div>

                <!-- Record fields — Requirement 9.9 -->
                <div class="share-card__fields">

                    <div class="share-card__field">
                        <span class="share-card__label">Agency</span>
                        <span class="share-card__value">
                            <?= htmlspecialchars($card['agency'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>

                    <?php if (!empty($card['program'])): ?>
                    <div class="share-card__field">
                        <span class="share-card__label">Program</span>
                        <span class="share-card__value">
                            <?= htmlspecialchars($card['program'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                    <?php endif; ?>

                    <div class="share-card__field">
                        <span class="share-card__label">Fiscal Year</span>
                        <span class="share-card__value">
                            <?= htmlspecialchars($card['fiscal_year'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>

                    <?php if ($card['amount'] !== null): ?>
                    <div class="share-card__field">
                        <span class="share-card__label">Amount</span>
                        <span class="share-card__value share-card__value--amount">
                            <?= htmlspecialchars(formatPeso((float) $card['amount']), ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($card['expenditure_class'])): ?>
                    <div class="share-card__field">
                        <span class="share-card__label">Expenditure Class</span>
                        <span class="share-card__value">
                            <?= htmlspecialchars($card['expenditure_class'], ENT_QUOTES, 'UTF-8') ?>
                        </span>
                    </div>
                    <?php endif; ?>

                </div>

                <!-- Task 16.5: Copy Link button — Requirement 9.11 -->
                <div class="share-actions">
                    <button
                        type="button"
                        class="btn btn--primary"
                        id="copy-link-btn"
                        aria-label="Copy shareable link to clipboard"
                    >
                        📋 Copy Link
                    </button>

                    <a href="index.php" class="btn btn--secondary">
                        View Dashboard
                    </a>
                </div>

                <!-- Copy confirmation message -->
                <p id="copy-confirm" role="status" aria-live="polite">
                    ✓ Link copied to clipboard!
                </p>

                <!-- Copy fallback message (shown when clipboard API fails) -->
                <p id="copy-fallback" role="status" aria-live="polite">
                    Could not copy automatically. Please copy this link manually:<br>
                    <strong id="fallback-url"></strong>
                </p>

            </article>
            <?php endif; ?>

        </div>
    </main>

    <!-- Footer — Requirement 14.4 -->
    <footer class="footer" role="contentinfo">
        <img
            src="assets/img/logo-horizontal-white.svg"
            alt="CivicLens"
            class="footer__logo"
            height="30"
        >
        <span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span>
    </footer>

    <?php if (!$notFound): ?>
    <script>
        // Task 16.5: Copy Link button — copies current page URL to clipboard
        // Requirement 9.11
        (function () {
            var currentUrl = <?= json_encode($currentUrl, JSON_UNESCAPED_SLASHES) ?>;
            var copyBtn     = document.getElementById('copy-link-btn');
            var confirmMsg  = document.getElementById('copy-confirm');
            var fallbackMsg = document.getElementById('copy-fallback');
            var fallbackUrl = document.getElementById('fallback-url');

            if (!copyBtn) return;

            copyBtn.addEventListener('click', function () {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(currentUrl).then(function () {
                        // Show confirmation briefly
                        confirmMsg.classList.add('is-visible');
                        fallbackMsg.classList.remove('is-visible');
                        setTimeout(function () {
                            confirmMsg.classList.remove('is-visible');
                        }, 3000);
                    }).catch(function () {
                        // Clipboard API failed — show fallback
                        showFallback(currentUrl);
                    });
                } else {
                    // Clipboard API not available
                    showFallback(currentUrl);
                }
            });

            function showFallback(url) {
                fallbackUrl.textContent = url;
                fallbackMsg.classList.add('is-visible');
                confirmMsg.classList.remove('is-visible');
            }
        }());
    </script>
    <?php endif; ?>

</body>
</html>
