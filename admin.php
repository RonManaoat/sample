<?php
// Task 18.1: session_start() and require_once '.env.php' must be the first executable statements
session_start();
require_once '.env.php';

require_once 'includes/auth.php';
require_once 'includes/csrf.php';
require_once 'includes/db.php';

// Require admin role — redirects non-admin to dashboard.php (Requirements 11.1, 11.2)
$user = requireAdmin();
$csrfToken = generateCsrfToken();

// Fetch users for server-side rendering (Requirement 11.3)
$users = [];
try {
    $db = getDb();
    $stmt = $db->query('SELECT id, name, email, role, is_active, last_login FROM users ORDER BY name ASC');
    $users = $stmt->fetchAll();
} catch (\Exception $e) {
    // Suppress DB errors — do not expose details
}

// Fetch data sources for server-side rendering (Requirement 11.4)
$dataSources = [];
try {
    $db = getDb();
    $stmt = $db->query('SELECT id, label, slug, is_active, last_fetched, last_status FROM data_sources ORDER BY label ASC');
    $dataSources = $stmt->fetchAll();
} catch (\Exception $e) {
    // Suppress DB errors — do not expose details
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Task 18.1: Browser tab title — Requirement 14.8 -->
    <title>Admin — CivicLens</title>

    <!-- Requirement 14.2: Inter font from Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Shared stylesheet -->
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Admin page specific styles */
        .admin-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 2rem 1.5rem;
        }

        .admin-content h1 {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--navy);
            margin-bottom: 2rem;
        }

        .admin-section {
            background-color: var(--white);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            border-radius: 8px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .admin-section__title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--navy);
            margin-bottom: 1rem;
        }

        /* Tables */
        .admin-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }

        .admin-table thead th {
            background-color: var(--navy);
            color: var(--white);
            font-weight: 600;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 0.625rem 0.875rem;
            text-align: left;
            white-space: nowrap;
        }

        .admin-table tbody tr:nth-child(odd) {
            background-color: #FFFFFF;
        }

        .admin-table tbody tr:nth-child(even) {
            background-color: #F8FAFF;
        }

        .admin-table tbody tr:hover {
            background-color: #E8F0FE;
        }

        .admin-table tbody td {
            padding: 0.5rem 0.875rem;
            border-bottom: 1px solid #e5e7eb;
            color: var(--text);
            vertical-align: middle;
        }

        .admin-table .empty-state {
            text-align: center;
            color: var(--text-muted);
            padding: 2rem 1rem;
            font-size: 0.9375rem;
        }

        /* Toggle switch */
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 40px;
            height: 22px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            border-radius: 22px;
            transition: background-color 0.2s ease;
        }

        .toggle-slider::before {
            content: '';
            position: absolute;
            height: 16px;
            width: 16px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            border-radius: 50%;
            transition: transform 0.2s ease;
        }

        .toggle-switch input:checked + .toggle-slider {
            background-color: var(--blue);
        }

        .toggle-switch input:checked + .toggle-slider::before {
            transform: translateX(18px);
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.375rem;
            padding: 0.375rem 0.75rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.8125rem;
            font-weight: 500;
            border-radius: 6px;
            border: 1px solid transparent;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
            white-space: nowrap;
        }

        .btn--primary {
            background-color: var(--navy);
            color: var(--white);
            border-color: var(--navy);
        }

        .btn--primary:hover {
            background-color: var(--blue);
            border-color: var(--blue);
        }

        .btn--danger {
            background-color: #dc2626;
            color: var(--white);
            border-color: #dc2626;
        }

        .btn--danger:hover {
            background-color: #b91c1c;
            border-color: #b91c1c;
        }

        .btn--secondary {
            background-color: var(--white);
            color: var(--navy);
            border-color: var(--navy);
        }

        .btn--secondary:hover {
            background-color: var(--navy);
            color: var(--white);
        }

        /* Add Data Source form */
        .add-source-form {
            display: flex;
            align-items: flex-end;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .add-source-form .form-group {
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .add-source-form label {
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--text);
        }

        .add-source-form input[type="text"] {
            padding: 0.4375rem 0.625rem;
            font-family: 'Inter', sans-serif;
            font-size: 0.875rem;
            color: var(--text);
            background-color: var(--white);
            border: 1px solid #d1d5db;
            border-radius: 6px;
            min-width: 200px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .add-source-form input[type="text"]:focus {
            outline: none;
            border-color: var(--blue);
            box-shadow: 0 0 0 3px rgba(46, 116, 181, 0.15);
        }

        /* Status badges */
        .status-badge {
            display: inline-block;
            padding: 0.125rem 0.5rem;
            border-radius: 4px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-badge--ok {
            background-color: var(--success-bg);
            color: #166534;
        }

        .status-badge--failed {
            background-color: var(--error-bg);
            color: #9a3412;
        }

        .status-badge--never {
            background-color: #f3f4f6;
            color: var(--text-muted);
        }

        /* Message banners */
        .admin-message {
            padding: 0.75rem 1rem;
            border-radius: 6px;
            font-size: 0.875rem;
            margin-bottom: 1rem;
            display: none;
        }

        .admin-message--success {
            background-color: var(--success-bg);
            color: #166534;
            border: 1px solid #86efac;
        }

        .admin-message--error {
            background-color: var(--error-bg);
            color: #9a3412;
            border: 1px solid #f4b8a0;
        }

        /* Table wrapper for overflow */
        .table-wrapper {
            overflow-x: auto;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
        }

        @media (max-width: 767px) {
            .add-source-form {
                flex-direction: column;
                align-items: stretch;
            }

            .add-source-form input[type="text"] {
                min-width: unset;
                width: 100%;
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

        <!-- Right-side: user info + logout -->
        <div class="navbar__right" id="navbar-right">
            <div class="navbar__user">
                <img
                    src="<?= htmlspecialchars($user['avatar'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                    alt="<?= htmlspecialchars($user['name'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?> avatar"
                    class="navbar__avatar"
                    width="32"
                    height="32"
                    onerror="this.src='/assets/img/logo-icon.png'"
                >
                <span class="navbar__username">
                    <?= htmlspecialchars($user['name'] ?? $user['email'] ?? 'Admin', ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <a href="logout.php" class="navbar__logout">Log out</a>
        </div>
    </nav>

    <main>
        <div class="admin-content">
            <h1>Admin Panel</h1>

            <!-- Message container for AJAX feedback -->
            <div id="admin-message" class="admin-message" role="alert" aria-live="polite"></div>

            <!-- Task 18.2: Users Table — Requirement 11.3, 11.8 -->
            <section class="admin-section" aria-label="Users management">
                <h2 class="admin-section__title">Users</h2>
                <div class="table-wrapper">
                    <table class="admin-table" id="users-table" aria-label="Users table">
                        <thead>
                            <tr>
                                <th scope="col">Name</th>
                                <th scope="col">Email</th>
                                <th scope="col">Role</th>
                                <th scope="col">Last Login</th>
                                <th scope="col">Active</th>
                            </tr>
                        </thead>
                        <tbody id="users-tbody">
                            <?php if (empty($users)): ?>
                            <tr class="empty-state-row">
                                <td colspan="5" class="empty-state">No users found.</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($users as $u): ?>
                            <tr data-user-id="<?= (int)$u['id'] ?>">
                                <td><?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($u['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($u['role'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($u['last_login'] ?? 'Never', ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <label class="toggle-switch" aria-label="Toggle active status for <?= htmlspecialchars($u['name'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input
                                            type="checkbox"
                                            class="user-active-toggle"
                                            data-user-id="<?= (int)$u['id'] ?>"
                                            <?= $u['is_active'] ? 'checked' : '' ?>
                                        >
                                        <span class="toggle-slider"></span>
                                    </label>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Task 18.3: Data Sources Table — Requirements 11.4, 11.9 -->
            <section class="admin-section" aria-label="Data sources management">
                <h2 class="admin-section__title">Data Sources</h2>
                <div class="table-wrapper">
                    <table class="admin-table" id="sources-table" aria-label="Data sources table">
                        <thead>
                            <tr>
                                <th scope="col">Label</th>
                                <th scope="col">CKAN Slug</th>
                                <th scope="col">Active</th>
                                <th scope="col">Last Fetched</th>
                                <th scope="col">Status</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="sources-tbody">
                            <?php if (empty($dataSources)): ?>
                            <tr class="empty-state-row">
                                <td colspan="6" class="empty-state">No data sources configured.</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($dataSources as $src): ?>
                            <tr data-source-id="<?= (int)$src['id'] ?>">
                                <td><?= htmlspecialchars($src['label'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><code><?= htmlspecialchars($src['slug'], ENT_QUOTES, 'UTF-8') ?></code></td>
                                <td>
                                    <label class="toggle-switch" aria-label="Toggle active status for <?= htmlspecialchars($src['label'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input
                                            type="checkbox"
                                            class="source-active-toggle"
                                            data-source-id="<?= (int)$src['id'] ?>"
                                            <?= $src['is_active'] ? 'checked' : '' ?>
                                        >
                                        <span class="toggle-slider"></span>
                                    </label>
                                </td>
                                <td><?= htmlspecialchars($src['last_fetched'] ?? 'Never', ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php
                                    $statusClass = 'status-badge--' . ($src['last_status'] ?? 'never');
                                    ?>
                                    <span class="status-badge <?= $statusClass ?>"><?= htmlspecialchars($src['last_status'] ?? 'never', ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="btn btn--secondary force-refresh-btn"
                                        data-slug="<?= htmlspecialchars($src['slug'], ENT_QUOTES, 'UTF-8') ?>"
                                    >Force Refresh</button>
                                    <button
                                        type="button"
                                        class="btn btn--danger remove-source-btn"
                                        data-source-id="<?= (int)$src['id'] ?>"
                                        data-source-label="<?= htmlspecialchars($src['label'], ENT_QUOTES, 'UTF-8') ?>"
                                        data-source-slug="<?= htmlspecialchars($src['slug'], ENT_QUOTES, 'UTF-8') ?>"
                                    >Remove</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Task 18.4: Add Data Source form — Requirement 11.5 -->
            <section class="admin-section" aria-label="Add data source">
                <h2 class="admin-section__title">Add Data Source</h2>
                <form id="add-source-form" class="add-source-form" novalidate>
                    <div class="form-group">
                        <label for="source-label">Label</label>
                        <input type="text" id="source-label" name="label" placeholder="e.g. National Expenditure Program" required>
                    </div>
                    <div class="form-group">
                        <label for="source-slug">CKAN Package Slug</label>
                        <input type="text" id="source-slug" name="slug" placeholder="e.g. national-expenditure-program" required>
                    </div>
                    <button type="submit" class="btn btn--primary">Add Source</button>
                </form>
            </section>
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

    <!-- Inject CSRF token — Requirement 13.5 -->
    <script>
        window.CSRF_TOKEN = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    </script>

    <!-- UI utilities (confirmation dialog) -->
    <script src="assets/js/ui.js"></script>

    <!-- Task 18.7: Admin panel JavaScript -->
    <script src="assets/js/admin.js"></script>

</body>
</html>
