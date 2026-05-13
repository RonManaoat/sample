<?php
session_start();
require_once '.env.php';
require_once 'includes/auth.php';
require_once 'includes/csrf.php';
$user = requireAuth();
$csrfToken = generateCsrfToken();
$permissionMessage = $_SESSION['permission_message'] ?? null;
unset($_SESSION['permission_message']);
$greeting = 'Good ' . (date('H') < 12 ? 'morning' : (date('H') < 17 ? 'afternoon' : 'evening'));
$userName = htmlspecialchars($user['name'] ?? $user['email'] ?? 'User', ENT_QUOTES, 'UTF-8');
$userAvatar = htmlspecialchars($user['avatar'] ?? '', ENT_QUOTES, 'UTF-8');
$isAdmin = ($user['role'] ?? '') === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — CivicLens</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { font-size: 16px; }
        body { font-family: 'Inter', sans-serif; color: #1a1a1a; background: #f8f9fa; min-height: 100vh; }
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }

        /* App layout */
        .app { display: flex; min-height: 100vh; }

        /* Sidebar */
        .sidebar { width: 220px; background: #fff; border-right: 1px solid #e5e7eb; display: flex; flex-direction: column; padding: 1.5rem 0; position: fixed; top: 0; left: 0; bottom: 0; z-index: 50; }
        .sidebar__brand { display: flex; align-items: center; gap: 0.625rem; padding: 0 1.25rem 1.5rem; text-decoration: none; color: #1a1a1a; font-weight: 700; font-size: 1.125rem; }
        .sidebar__brand img { width: 28px; height: 28px; }
        .sidebar__nav { display: flex; flex-direction: column; gap: 0.25rem; padding: 0 0.75rem; flex: 1; }
        .sidebar__link { display: flex; align-items: center; gap: 0.75rem; padding: 0.625rem 1rem; border-radius: 8px; text-decoration: none; color: #6b7280; font-size: 0.9375rem; font-weight: 500; transition: all 0.15s; }
        .sidebar__link:hover { background: #f3f4f6; color: #1a1a1a; }
        .sidebar__link--active { background: #E8F5E9; color: #2D6A4F; font-weight: 600; }
        .sidebar__link svg { width: 20px; height: 20px; flex-shrink: 0; }
        .sidebar__bottom { padding: 0 0.75rem; margin-top: auto; }

        /* Main content */
        .main { flex: 1; margin-left: 220px; padding: 2rem 2.5rem; min-width: 0; overflow-x: hidden; }

        /* Header */
        .header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.5rem; gap: 1rem; flex-wrap: wrap; }
        .header__greeting { font-size: 1.5rem; font-weight: 700; color: #1a1a1a; }
        .header__greeting span { font-weight: 400; }
        .header__user { display: flex; align-items: center; gap: 0.75rem; }
        .header__avatar { width: 36px; height: 36px; border-radius: 50%; object-fit: cover; border: 2px solid #e5e7eb; }
        .header__name { font-size: 0.875rem; font-weight: 500; color: #1a1a1a; }
        .header__logout { font-size: 0.8125rem; color: #6b7280; text-decoration: none; padding: 0.25rem 0.625rem; border: 1px solid #e5e7eb; border-radius: 6px; transition: all 0.15s; }
        .header__logout:hover { background: #f3f4f6; }

        /* Section title */
        .section-title { font-size: 1.25rem; font-weight: 700; color: #1a1a1a; margin-bottom: 1.25rem; }
        .section-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1.25rem; flex-wrap: wrap; gap: 0.75rem; }

        /* KPI Grid - horizontal slider */
        .kpi-grid { display: flex; gap: 1rem; margin-bottom: 1.5rem; overflow-x: auto; padding-bottom: 0.5rem; scroll-snap-type: x mandatory; -webkit-overflow-scrolling: touch; }
        .kpi-grid::-webkit-scrollbar { height: 4px; }
        .kpi-grid::-webkit-scrollbar-track { background: #f3f4f6; border-radius: 4px; }
        .kpi-grid::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 4px; }
        .kpi-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.25rem 1.5rem; min-width: 220px; flex-shrink: 0; scroll-snap-align: start; }
        .kpi-card__label { font-size: 0.6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.08em; color: #6b7280; margin-bottom: 0.5rem; }
        .kpi-card__row { display: flex; align-items: center; gap: 0.75rem; }
        .kpi-card__value { font-size: 1.5rem; font-weight: 700; color: #1a1a1a; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .kpi-card__badge { display: inline-flex; align-items: center; gap: 0.2rem; font-size: 0.6875rem; font-weight: 600; padding: 0.2rem 0.5rem; border-radius: 999px; }
        .kpi-card__badge--up { background: #D1FAE5; color: #065F46; }
        .kpi-card__badge--down { background: #FEE2E2; color: #991B1B; }
        .kpi-card__sparkline { width: 100%; height: 28px; margin-top: 0.75rem; }

        /* Charts */
        .charts-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; margin-bottom: 1.5rem; }
        .chart-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.25rem; }
        .chart-card--full { grid-column: 1 / -1; }
        .chart-card__header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.75rem; }
        .chart-card__title { font-size: 0.875rem; font-weight: 600; color: #1a1a1a; }
        .chart-card__link { font-size: 0.75rem; color: #6b7280; text-decoration: none; }
        .chart-card__link:hover { color: #2D6A4F; }
        .chart-wrapper { position: relative; min-height: 240px; display: flex; align-items: center; justify-content: center; }
        .chart-wrapper canvas { max-width: 100%; }
        .chart-no-data { display: none; color: #6b7280; font-size: 0.875rem; }

        /* Table */
        .table-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1.25rem; margin-bottom: 1.5rem; }
        .table-card__header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 1rem; flex-wrap: wrap; gap: 0.75rem; }
        .table-card__title { font-size: 0.875rem; font-weight: 600; color: #1a1a1a; }
        .table-card__actions { display: flex; align-items: center; gap: 0.75rem; }
        .table-card__timestamp { font-size: 0.6875rem; color: #9ca3af; }
        #table-search { padding: 0.5rem 0.875rem; font-family: inherit; font-size: 0.8125rem; border: 1px solid #e5e7eb; border-radius: 8px; width: 280px; transition: border-color 0.15s; }
        #table-search:focus { outline: none; border-color: #2D6A4F; box-shadow: 0 0 0 3px rgba(45,106,79,0.1); }
        .table-wrapper { overflow-x: auto; border-radius: 8px; border: 1px solid #e5e7eb; }
        #data-table { width: 100%; border-collapse: collapse; font-size: 0.8125rem; min-width: 800px; }
        #data-table thead th { background: #f9fafb; color: #6b7280; font-weight: 600; font-size: 0.6875rem; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.75rem 1rem; text-align: left; border-bottom: 1px solid #e5e7eb; cursor: pointer; }
        #data-table thead th:hover { color: #1a1a1a; }
        #data-table tbody tr { border-bottom: 1px solid #f3f4f6; transition: background 0.1s; }
        #data-table tbody tr:hover { background: #f9fafb; }
        #data-table tbody td { padding: 0.75rem 1rem; color: #1a1a1a; white-space: nowrap; }
        #table-empty-state { display: none; }
        #table-empty-state td { text-align: center; color: #9ca3af; padding: 2.5rem 1rem; }

        /* Pagination */
        .pagination { display: flex; align-items: center; justify-content: flex-end; gap: 0.75rem; margin-top: 1rem; }
        .pagination__btn { padding: 0.375rem 0.875rem; font-family: inherit; font-size: 0.8125rem; font-weight: 500; color: #1a1a1a; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; cursor: pointer; transition: all 0.15s; }
        .pagination__btn:hover:not(:disabled) { background: #f3f4f6; }
        .pagination__btn:disabled { opacity: 0.4; cursor: not-allowed; }
        .pagination__info { font-size: 0.8125rem; color: #6b7280; }

        /* Export button */
        .btn-export { display: inline-flex; align-items: center; gap: 0.375rem; padding: 0.375rem 0.75rem; font-family: inherit; font-size: 0.75rem; font-weight: 500; color: #1a1a1a; background: #fff; border: 1px solid #e5e7eb; border-radius: 6px; cursor: pointer; transition: all 0.15s; }
        .btn-export:hover { background: #f3f4f6; }

        /* Data source badge */
        .data-source { display: flex; align-items: center; gap: 0.5rem; font-size: 0.75rem; color: #6b7280; margin-bottom: 1.25rem; }
        .data-source a { color: #2D6A4F; font-weight: 500; text-decoration: none; }
        .data-source a:hover { text-decoration: underline; }

        /* Alert banners */
        .alert-banner { display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 1rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.8125rem; }
        .alert-banner--warn { background: #FEF3C7; border: 1px solid #F59E0B; color: #92400E; }
        .alert-banner--error { background: #FEE2E2; border: 1px solid #EF4444; color: #991B1B; }
        .alert-banner__message { flex: 1; }
        .alert-banner__close { background: none; border: none; cursor: pointer; font-size: 1rem; color: inherit; opacity: 0.6; }

        /* Spinner */
        #loading-spinner { display: none; align-items: center; gap: 0.5rem; color: #6b7280; font-size: 0.8125rem; margin-bottom: 1rem; }
        .spinner__ring { width: 18px; height: 18px; border: 2px solid #e5e7eb; border-top-color: #2D6A4F; border-radius: 50%; animation: spin 0.7s linear infinite; }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* Filter sidebar */
        .filters { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; padding: 1rem 1.25rem; margin-bottom: 1.5rem; display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end; overflow-x: auto; }
        .filters__group { display: flex; flex-direction: column; gap: 0.25rem; }
        .filters__label { font-size: 0.6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: #6b7280; }
        .filters__select { padding: 0.4375rem 2rem 0.4375rem 0.625rem; font-family: inherit; font-size: 0.8125rem; border: 1px solid #e5e7eb; border-radius: 6px; appearance: none; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%236b7280' d='M6 8L1 3h10z'/%3E%3C/svg%3E") no-repeat right 0.5rem center; cursor: pointer; }
        .filters__select:focus { outline: none; border-color: #2D6A4F; }

        /* Mobile */
        .sidebar-toggle { display: none; }
        .navbar__hamburger { display: none; }
        @media (max-width: 1023px) { .charts-grid { grid-template-columns: 1fr; } }
        @media (max-width: 767px) {
            .sidebar { display: none; }
            .main { margin-left: 0; padding: 1rem; }
            .kpi-grid { gap: 0.75rem; }
            .kpi-card { min-width: 160px; }
            .sidebar-toggle { display: flex; align-items: center; gap: 0.5rem; background: #2D6A4F; color: #fff; border: none; border-radius: 6px; padding: 0.5rem 1rem; font-size: 0.8125rem; cursor: pointer; margin-bottom: 1rem; }
            #table-search { width: 100%; }
            .header { flex-direction: column; align-items: flex-start; gap: 0.75rem; margin-bottom: 1rem; }
            .header__greeting { font-size: 1.25rem; }
            .header__user { display: none; }
            .header__name { display: none; }
            .filters { flex-direction: column; gap: 0.75rem; }
            .filters__group { width: 100%; }
            .filters__select { width: 100%; }
            .data-source { font-size: 0.6875rem; flex-wrap: wrap; }
            .table-card__header { flex-direction: column; align-items: flex-start; }
            .table-card__actions { width: 100%; flex-wrap: wrap; }
            .chart-card__header { flex-direction: column; align-items: flex-start; gap: 0.25rem; }
            .footer { margin-left: 0; }
        }

        /* Footer */
        .footer { background: #1a1a1a; color: #fff; padding: 1.25rem 2rem; display: flex; align-items: center; justify-content: space-between; font-size: 0.8125rem; margin-left: 220px; }
        .footer img { height: 24px; }
        .footer__text { opacity: 0.7; }
        @media (max-width: 767px) { .footer { margin-left: 0; flex-direction: column; gap: 0.5rem; } }

        /* ── Dark Mode ── */
        [data-theme="dark"] body, [data-theme="dark"] { background: #0f1117; color: #e5e7eb; }
        [data-theme="dark"] .sidebar { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .sidebar__brand { color: #fff; }
        [data-theme="dark"] .sidebar__link { color: #9ca3af; }
        [data-theme="dark"] .sidebar__link:hover { background: #2d3140; color: #fff; }
        [data-theme="dark"] .sidebar__link--active { background: #1B4332; color: #6EE7B7; }
        [data-theme="dark"] .main { background: #0f1117; }
        [data-theme="dark"] .header__greeting { color: #f3f4f6; }
        [data-theme="dark"] .header__name { color: #e5e7eb; }
        [data-theme="dark"] .header__logout { color: #9ca3af; border-color: #374151; }
        [data-theme="dark"] .header__logout:hover { background: #1f2937; }
        [data-theme="dark"] .kpi-card { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .kpi-card__label { color: #9ca3af; }
        [data-theme="dark"] .kpi-card__value { color: #f3f4f6; }
        [data-theme="dark"] .chart-card { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .chart-card__title { color: #f3f4f6; }
        [data-theme="dark"] .chart-card__link { color: #6EE7B7; }
        [data-theme="dark"] .table-card { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .table-card__title { color: #f3f4f6; }
        [data-theme="dark"] #table-search { background: #0f1117; border-color: #374151; color: #e5e7eb; }
        [data-theme="dark"] #table-search:focus { border-color: #6EE7B7; box-shadow: 0 0 0 3px rgba(110,231,183,0.1); }
        [data-theme="dark"] .table-wrapper { border-color: #2d3140; }
        [data-theme="dark"] #data-table thead th { background: #1f2937; color: #9ca3af; border-color: #374151; }
        [data-theme="dark"] #data-table tbody tr { border-color: #2d3140; }
        [data-theme="dark"] #data-table tbody tr:hover { background: #1f2937; }
        [data-theme="dark"] #data-table tbody td { color: #e5e7eb; }
        [data-theme="dark"] .filters { background: #1a1d27; border-color: #2d3140; }
        [data-theme="dark"] .filters__label { color: #9ca3af; }
        [data-theme="dark"] .filters__select { background-color: #0f1117; border-color: #374151; color: #e5e7eb; }
        [data-theme="dark"] .data-source { color: #9ca3af; }
        [data-theme="dark"] .data-source a { color: #6EE7B7; }
        [data-theme="dark"] .pagination__btn { background: #1a1d27; border-color: #374151; color: #e5e7eb; }
        [data-theme="dark"] .pagination__btn:hover:not(:disabled) { background: #1f2937; }
        [data-theme="dark"] .btn-export { background: #1a1d27; border-color: #374151; color: #e5e7eb; }
        [data-theme="dark"] .btn-export:hover { background: #1f2937; }
        [data-theme="dark"] .alert-banner--warn { background: #422006; border-color: #92400E; color: #FDE68A; }
        [data-theme="dark"] .footer { background: #0a0b0e; }
        [data-theme="dark"] .chart-no-data { color: #6b7280; }
        [data-theme="dark"] .header__avatar { border-color: #374151; }
    </style>
    <link rel="stylesheet" href="assets/css/animations.css">
</head>
<body>
<div class="app">
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <a href="dashboard.php" class="sidebar__brand"><img src="assets/img/logo-icon.svg" alt="" width="28" height="28"> CivicLens</a>
        <nav class="sidebar__nav">
            <a href="dashboard.php" class="sidebar__link sidebar__link--active"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg> Dashboard</a>
            <a href="search.php" class="sidebar__link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg> Search</a>
            <a href="bookmarks.php" class="sidebar__link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg> Bookmarks</a>
            <a href="profile.php" class="sidebar__link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg> Profile</a>
            <?php if ($isAdmin): ?>
            <a href="admin.php" class="sidebar__link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.38.17.82.26 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg> Admin</a>
            <?php endif; ?>
        </nav>
        <div class="sidebar__bottom">
            <button class="sidebar__link" id="dark-mode-toggle" type="button" aria-label="Toggle dark mode">
                <svg id="dm-icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                <svg id="dm-icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                <span id="dm-label">Dark Mode</span>
            </button>
            <a href="logout.php" class="sidebar__link"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg> Log out</a>
        </div>
    </aside>

    <!-- Main content -->
    <div class="main">
        <!-- Mobile toggle -->
        <button class="sidebar-toggle" id="sidebar-toggle" type="button">☰ Menu</button>
        <!-- Hidden elements for JS compatibility -->
        <button id="navbar-hamburger" style="display:none"></button>
        <div id="navbar-right" style="display:none"></div>

        <!-- Header -->
        <header class="header">
            <h1 class="header__greeting"><?= $greeting ?>, <span><?= $userName ?></span></h1>
            <div class="header__user">
                <a href="logout.php" class="header__logout">Log out</a>
                <span class="header__name"><?= $userName ?></span>
                <img src="<?= $userAvatar ?>" alt="" class="header__avatar" onerror="this.src='assets/img/logo-icon.png'">
            </div>
        </header>

        <?php if ($permissionMessage): ?>
        <div class="alert-banner alert-banner--error"><span class="alert-banner__message"><?= htmlspecialchars($permissionMessage, ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php endif; ?>

        <div id="banner-container"></div>

        <!-- Data source -->
        <div class="data-source">📊 Data sourced from the <a href="https://www.dbm.gov.ph/" target="_blank">Department of Budget and Management (DBM)</a> — FY 2026 General Appropriations Act</div>

        <div id="loading-spinner"><span class="spinner__ring"></span> Loading budget data…</div>

        <!-- Filters -->
        <div class="filters" id="filter-bar">
            <div class="filters__group"><label class="filters__label" for="filter-sector">Sector</label><select id="filter-sector" class="filters__select"><option value="All">All</option></select></div>
            <div class="filters__group"><label class="filters__label" for="filter-fiscal-year">Fiscal Year</label><select id="filter-fiscal-year" class="filters__select"><option value="All">All</option></select></div>
            <div class="filters__group"><label class="filters__label" for="filter-agency">Agency</label><select id="filter-agency" class="filters__select"><option value="All">All</option></select></div>
            <div class="filters__group"><label class="filters__label" for="filter-expenditure-class">Expenditure Class</label><select id="filter-expenditure-class" class="filters__select"><option value="All">All</option></select></div>
        </div>

        <!-- KPI Cards -->
        <div class="kpi-grid stagger-children">
            <div class="kpi-card hover-glow"><div class="kpi-card__label">Total Appropriation</div><div class="kpi-card__row"><div class="kpi-card__value" id="kpi-appropriation"><span class="skeleton" style="display:inline-block;width:120px;height:1.75rem;background:#e5e7eb;border-radius:4px;"></span></div></div><canvas class="kpi-card__sparkline" id="sparkline-appropriation" height="28"></canvas></div>
            <div class="kpi-card hover-glow"><div class="kpi-card__label">Total Obligations</div><div class="kpi-card__row"><div class="kpi-card__value" id="kpi-obligations"><span class="skeleton" style="display:inline-block;width:120px;height:1.75rem;background:#e5e7eb;border-radius:4px;"></span></div></div><canvas class="kpi-card__sparkline" id="sparkline-obligations" height="28"></canvas></div>
            <div class="kpi-card hover-glow"><div class="kpi-card__label">Disbursements</div><div class="kpi-card__row"><div class="kpi-card__value" id="kpi-disbursements"><span class="skeleton" style="display:inline-block;width:120px;height:1.75rem;background:#e5e7eb;border-radius:4px;"></span></div></div><canvas class="kpi-card__sparkline" id="sparkline-disbursements" height="28"></canvas></div>
            <div class="kpi-card hover-glow"><div class="kpi-card__label">Unobligated Balance</div><div class="kpi-card__row"><div class="kpi-card__value" id="kpi-unobligated"><span class="skeleton" style="display:inline-block;width:120px;height:1.75rem;background:#e5e7eb;border-radius:4px;"></span></div></div><canvas class="kpi-card__sparkline" id="sparkline-unobligated" height="28"></canvas></div>
        </div>

        <!-- Charts -->
        <div class="charts-grid">
            <div class="chart-card"><div class="chart-card__header"><span class="chart-card__title">Top 10 Agencies by Budget</span><a href="search.php" class="chart-card__link">View all →</a></div><div class="chart-wrapper"><canvas id="chart-agency-bar"></canvas><p class="chart-no-data" id="chart-agency-bar-no-data">No data available</p></div></div>
            <div class="chart-card"><div class="chart-card__header"><span class="chart-card__title">Obligations vs Disbursements</span><a href="search.php" class="chart-card__link">View all →</a></div><div class="chart-wrapper"><canvas id="chart-obligations-line"></canvas><p class="chart-no-data" id="chart-obligations-line-no-data">No data available</p></div></div>
            <div class="chart-card chart-card--full"><div class="chart-card__header"><span class="chart-card__title">PS / MOOE / CO Expenditure per Agency</span><a href="search.php" class="chart-card__link">View all →</a></div><div class="chart-wrapper"><canvas id="chart-expenditure-stacked"></canvas><p class="chart-no-data" id="chart-expenditure-stacked-no-data">No data available</p></div></div>
        </div>

        <!-- Table -->
        <div class="table-card">
            <div class="table-card__header">
                <span class="table-card__title">Budget Records</span>
                <div class="table-card__actions">
                    <span id="last-updated" class="table-card__timestamp"></span>
                    <label for="table-search" class="sr-only">Search</label>
                    <input type="search" id="table-search" placeholder="Search agency, program, year..." autocomplete="off">
                    <button type="button" id="export-csv-btn" class="btn-export"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg> Export</button>
                </div>
            </div>
            <div class="table-wrapper"><table id="data-table"><thead><tr>
                <th data-sort data-column="agency">Agency</th>
                <th data-sort data-column="program">Program</th>
                <th data-sort data-column="fiscal_year">FY</th>
                <th data-sort data-column="appropriation">Appropriation</th>
                <th data-sort data-column="obligations">Obligations</th>
                <th data-sort data-column="disbursements">Disbursements</th>
                <th data-sort data-column="unobligated_balance">Unobligated</th>
                <th data-sort data-column="expenditure_class">Class</th>
                <th data-sort data-column="sector">Sector</th>
            </tr></thead><tbody id="table-body"></tbody><tfoot><tr id="table-empty-state"><td colspan="9">No records match your criteria.</td></tr></tfoot></table></div>
            <div id="pagination-controls" class="pagination"><button id="pagination-prev" class="pagination__btn" disabled>← Prev</button><span id="pagination-info" class="pagination__info">Page 1</span><button id="pagination-next" class="pagination__btn" disabled>Next →</button></div>
        </div>
    </div>
</div>

<!-- Footer -->
<footer class="footer"><img src="assets/img/logo-horizontal-white.svg" alt="CivicLens" height="24"><span class="footer__text">ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</span></footer>

<script>window.CSRF_TOKEN=<?= json_encode($csrfToken) ?>;window.EMAILJS_PUBLIC_KEY=<?= json_encode(defined('EMAILJS_PUBLIC_KEY')?EMAILJS_PUBLIC_KEY:'') ?>;</script>
<script src="assets/js/charts.js"></script>
<script src="assets/js/dashboard.js"></script>
<script>
(function(){
    // Export CSV
    var btn=document.getElementById('export-csv-btn');
    if(btn)btn.addEventListener('click',function(){
        var d=window.civicData||[];if(!d.length){alert('No data.');return;}
        var h=['Agency','Program','FY','Appropriation','Obligations','Disbursements','Unobligated','Class','Sector'];
        var rows=d.map(function(r){return['"'+(r.agency||'')+'"','"'+(r.program||'')+'"',r.fiscal_year||'',r.appropriation||0,r.obligations||0,r.disbursements||0,r.unobligated_balance||0,'"'+(r.expenditure_class||'')+'"','"'+(r.sector||'')+'"'].join(',');});
        var csv=h.join(',')+'\n'+rows.join('\n');
        var a=document.createElement('a');a.href=URL.createObjectURL(new Blob([csv],{type:'text/csv'}));a.download='civiclens-data.csv';document.body.appendChild(a);a.click();a.remove();
    });
    // Last updated
    var ts=document.getElementById('last-updated');
    var iv=setInterval(function(){if(window.civicData&&window.civicData.length){clearInterval(iv);if(ts)ts.textContent='Updated: '+new Date().toLocaleTimeString([],{hour:'2-digit',minute:'2-digit'});}},500);
    setTimeout(function(){clearInterval(iv);},15000);
    // Sparklines
    function spark(id,data,color){var c=document.getElementById(id);if(!c||!data||data.length<2)return;var ctx=c.getContext('2d');var w=c.offsetWidth||200;c.width=w;c.height=28;var max=Math.max.apply(null,data),min=Math.min.apply(null,data),range=max-min||1,step=w/(data.length-1);ctx.beginPath();ctx.strokeStyle=color;ctx.lineWidth=1.5;ctx.lineJoin='round';for(var i=0;i<data.length;i++){var x=i*step,y=28-((data[i]-min)/range)*24-2;i===0?ctx.moveTo(x,y):ctx.lineTo(x,y);}ctx.stroke();}
    var siv=setInterval(function(){if(window.civicData&&window.civicData.length){clearInterval(siv);var ag={};window.civicData.forEach(function(r){var a=r.agency||'X';if(!ag[a])ag[a]={ap:0,ob:0,di:0,un:0};ag[a].ap+=parseFloat(r.appropriation)||0;ag[a].ob+=parseFloat(r.obligations)||0;ag[a].di+=parseFloat(r.disbursements)||0;ag[a].un+=parseFloat(r.unobligated_balance)||0;});var k=Object.keys(ag);spark('sparkline-appropriation',k.map(function(a){return ag[a].ap;}),'#2D6A4F');spark('sparkline-obligations',k.map(function(a){return ag[a].ob;}),'#1F3864');spark('sparkline-disbursements',k.map(function(a){return ag[a].di;}),'#10B981');spark('sparkline-unobligated',k.map(function(a){return ag[a].un;}),'#F59E0B');}},500);
    setTimeout(function(){clearInterval(siv);},15000);
})();
</script>
<script>
// Dark mode toggle
(function(){
    var toggle = document.getElementById('dark-mode-toggle');
    var sunIcon = document.getElementById('dm-icon-sun');
    var moonIcon = document.getElementById('dm-icon-moon');
    var label = document.getElementById('dm-label');
    var saved = localStorage.getItem('civiclens-theme');

    function setDark(isDark) {
        document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
        if (sunIcon) sunIcon.style.display = isDark ? 'none' : '';
        if (moonIcon) moonIcon.style.display = isDark ? '' : 'none';
        if (label) label.textContent = isDark ? 'Light Mode' : 'Dark Mode';
        localStorage.setItem('civiclens-theme', isDark ? 'dark' : 'light');
    }

    // Apply saved preference or system preference
    if (saved === 'dark') { setDark(true); }
    else if (saved === 'light') { setDark(false); }
    else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) { setDark(true); }

    if (toggle) {
        toggle.addEventListener('click', function() {
            var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            setDark(!isDark);
        });
    }
})();
</script>
</body>
</html>
