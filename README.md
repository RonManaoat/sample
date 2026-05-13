# 🏛️ CivicLens

**See where the money goes.** A budget transparency platform that makes Philippine government spending data accessible, searchable, and understandable for every citizen.

![React](https://img.shields.io/badge/Frontend-React-61DAFB?logo=react&logoColor=white)
![Node.js](https://img.shields.io/badge/Backend-Node.js-339933?logo=node.js&logoColor=white)
![Express](https://img.shields.io/badge/Framework-Express.js-000000?logo=express&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-blue)
![Status](https://img.shields.io/badge/Status-Active-2D6A4F)

---

## 📑 Table of Contents

- [Overview](#overview)
- [Motivation](#motivation)
- [Features](#features)
- [Tech Stack](#tech-stack)
- [API Reference](#api-reference)
- [Project Structure](#project-structure)
- [Getting Started](#getting-started)
- [Environment Variables](#environment-variables)
- [Team](#team)
- [Acknowledgments](#acknowledgments)
- [License](#license)

---

## Overview

CivicLens is a civic technology web application focused on Dagupan City, Philippines. It fetches budget allocation data from the Department of Budget and Management (DBM) and presents it through an interactive dashboard with charts, filters, and search — making public financial information readable for ordinary citizens who don't have the time or expertise to parse raw government datasets.

The platform bridges the gap between open government data and civic awareness by transforming complex budget spreadsheets into clear, visual insights that anyone can understand.

---

## Motivation

The Philippine government publishes billions of pesos worth of budget data every fiscal year through the General Appropriations Act (GAA). This data is publicly available — but it's buried in PDF documents, raw CSV files, and technical portals that most citizens never access.

**Why this matters:**

- **Transparency builds trust.** When citizens can see exactly how public funds are allocated, it strengthens accountability between government and the people it serves.
- **Data without access is not transparency.** Publishing data in formats that require technical expertise to read doesn't serve the public interest. CivicLens makes that data human-readable.
- **Local context matters.** National budget figures are abstract. Showing how allocations affect Dagupan City — its schools, roads, health services — makes the data personally relevant.
- **Informed citizens make better decisions.** Whether it's voting, attending barangay assemblies, or engaging with local officials, understanding the budget empowers civic participation.

CivicLens exists because every Filipino deserves to know where their taxes go — without needing a finance degree to find out.

---

## Features

- 📊 **Interactive Dashboard** — KPI cards, bar charts, line charts, and stacked charts visualizing budget allocations across agencies and fiscal years
- 🔍 **Search & Filter** — Find specific agencies, programs, or fiscal years instantly with real-time filtering and filter chips
- 📱 **Responsive Design** — Full mobile support with a collapsible sidebar and touch-friendly interface
- 🌙 **Dark Mode** — System-aware dark theme that persists across sessions
- 🔖 **Bookmarks** — Save budget records of interest with personal annotations
- 🔗 **Share Cards** — Generate shareable links to specific budget records for social media or messaging
- 📧 **Email Notifications** — Get alerts when bookmarked data updates or new datasets are published
- 🔐 **Google OAuth** — Secure authentication without passwords
- 📤 **CSV Export** — Download filtered data for offline analysis
- 👤 **User Profiles** — Manage notification preferences and account settings
- 🛡️ **Admin Panel** — Manage data sources, users, and force-refresh cached data

---

## Tech Stack

| Layer | Technology | Purpose |
|-------|-----------|---------|
| **Frontend** | React | Component-based UI with real-time filtering and chart rendering |
| **Backend** | Node.js + Express.js | RESTful API server handling authentication, data proxying, and CRUD operations |
| **Charts** | Chart.js | Responsive, animated budget visualizations |
| **Authentication** | Google Identity Services | Passwordless OAuth 2.0 sign-in |
| **Database** | MySQL | User accounts, bookmarks, shared cards, and data source registry |
| **Email** | EmailJS | Client-side email notifications without SMTP configuration |
| **Data Source** | dbm.gov.ph | Philippine government open budget data via CKAN API |
| **Caching** | File-based JSON | Server-side cache with 6-hour freshness window and stale fallback |

---

## API Reference

### Data Source: dbm.gov.ph

CivicLens consumes budget data from the [Department of Budget and Management](https://www.dbm.gov.ph/) — the Philippine government agency responsible for formulating and overseeing the national budget.

### CKAN API

The data.gov.ph portal (powered by [CKAN](https://ckan.org/)) exposes datasets through a standard REST API:

```
GET https://data.gov.ph/api/3/action/package_show?id={slug}
```

**How CivicLens uses it:**

1. **Package metadata** — Fetches dataset info for each registered slug to locate the CSV resource URL
2. **CSV download** — Downloads the raw CSV file server-side to avoid CORS restrictions
3. **Parsing** — Converts CSV rows into structured JSON records with normalized field names
4. **Caching** — Stores parsed records in `/cache/{slug}.json` with a `fetched_at` timestamp
5. **Freshness** — Serves cached data for 6 hours; re-fetches on cache miss; falls back to stale cache if upstream is unavailable

### Registered Data Sources

| Slug | Description |
|------|-------------|
| `national-expenditure-program` | Agency-level appropriations and expenditures |
| `general-appropriations-act` | Enacted budget allocations by department |
| `budget-execution-documents` | Obligation and disbursement tracking |
| `saob` | Statement of Allotments, Obligations, and Balances |
| `allotment-release-orders` | Fund release records to agencies |

### Response Format

```json
{
  "data": [
    {
      "agency": "Department of Education",
      "program": "Basic Education",
      "fiscal_year": "2026",
      "appropriation": 924800000000,
      "obligations": 880000000000,
      "disbursements": 850000000000,
      "unobligated_balance": 44800000000,
      "expenditure_class": "PS",
      "sector": "Social Services"
    }
  ],
  "stale": false,
  "cached_at": null,
  "source": "national-expenditure-program"
}
```

---

## Project Structure

```
civiclens/
├── api/                    # Backend API endpoints
│   ├── proxy.php           # Data proxy with caching (CKAN → JSON)
│   ├── bookmarks.php       # Bookmark CRUD + rate limiting
│   ├── share.php           # Share card creation
│   ├── users.php           # User preferences API
│   ├── admin.php           # Admin operations (users, sources)
│   └── cache.php           # Force cache refresh (admin)
├── assets/
│   ├── css/
│   │   ├── style.css       # Global stylesheet
│   │   └── animations.css  # Shared animations & transitions
│   ├── js/
│   │   ├── dashboard.js    # Data fetch, KPI, filters, table
│   │   ├── charts.js       # Chart.js instance management
│   │   ├── search.js       # Search page logic
│   │   ├── bookmarks.js    # Bookmark card rendering
│   │   ├── share.js        # Share modal
│   │   ├── notifications.js# EmailJS wrappers
│   │   ├── profile.js      # Preferences form
│   │   ├── admin.js        # Admin panel logic
│   │   └── ui.js           # Shared UI utilities
│   └── img/
│       ├── logo-icon.svg
│       └── logo-horizontal-white.svg
├── cache/                  # Cached JSON data (gitignored)
├── includes/               # PHP utilities
│   ├── auth.php            # Authentication guards
│   ├── jwt.php             # HS256 JWT sign/verify
│   ├── csrf.php            # CSRF token management
│   ├── db.php              # PDO connection factory
│   └── helpers.php         # sanitizeHtml, formatPeso
├── tests/                  # PHPUnit + Jest test suites
├── index.php               # Landing page
├── login.php               # Google Sign-In (Identity Services)
├── dashboard.php           # Main budget dashboard
├── search.php              # Search with filter chips
├── bookmarks.php           # User bookmarks
├── profile.php             # User profile & preferences
├── share.php               # Public shared card view
├── admin.php               # Admin panel
├── 404.php                 # Custom error page
├── schema.sql              # Database schema
├── .env.php                # Environment config (gitignored)
├── .htaccess               # Security rules & routing
├── package.json            # Node.js dependencies
├── phpunit.xml             # PHPUnit configuration
└── README.md
```

---

## Getting Started

### Prerequisites

- [XAMPP](https://www.apachefriends.org/) (PHP 8.0+, MySQL 5.7+, Apache)
- [Node.js](https://nodejs.org/) 18+ (for running tests)
- A [Google Cloud](https://console.cloud.google.com/) project with OAuth 2.0 credentials

### Installation

```bash
# Clone the repository
git clone https://github.com/your-team/civiclens.git

# Move to your web server directory
cp -r civiclens /path/to/xampp/htdocs/

# Install Node.js dependencies (for testing)
cd civiclens
npm install

# Install PHP dependencies
php composer.phar install
```

### Database Setup

1. Start MySQL in XAMPP Control Panel
2. Open phpMyAdmin (`http://localhost/phpmyadmin`)
3. Import `schema.sql` — this creates the database and all tables
4. The 5 default data sources are seeded automatically

### Configuration

Copy and configure the environment file:

```php
// .env.php — fill in your values
define('GOOGLE_CLIENT_ID',     'your-client-id.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', '');  // Not needed for client-side OAuth
define('GOOGLE_REDIRECT_URI',  'http://localhost/civiclens/login.php');
define('JWT_SECRET',           'your-random-secret-string');
define('DB_HOST',              'localhost');
define('DB_NAME',              'civiclens');
define('DB_USER',              'root');
define('DB_PASS',              '');
```

### Running Locally

1. Start Apache and MySQL in XAMPP
2. Navigate to `http://localhost/civiclens/`
3. Sign in with Google to access the dashboard

### Running Tests

```bash
# JavaScript tests (Jest + fast-check)
npx jest --no-coverage

# PHP tests (PHPUnit)
php vendor/bin/phpunit --no-coverage
```

---

## Environment Variables

| Variable | Required | Description |
|----------|----------|-------------|
| `GOOGLE_CLIENT_ID` | Yes | OAuth 2.0 client ID from Google Cloud Console |
| `GOOGLE_CLIENT_SECRET` | No | Not required for client-side Identity Services flow |
| `GOOGLE_REDIRECT_URI` | Yes | Must match the authorized redirect URI in Google Console |
| `JWT_SECRET` | Yes | Random string used to sign session tokens (HS256) |
| `DB_HOST` | Yes | MySQL host (typically `localhost`) |
| `DB_NAME` | Yes | Database name (default: `civiclens`) |
| `DB_USER` | Yes | MySQL username |
| `DB_PASS` | Yes | MySQL password |
| `EMAILJS_PUBLIC_KEY` | No | EmailJS public key for notifications |
| `EMAILJS_SERVICE_ID` | No | EmailJS service identifier |
| `EMAILJS_TEMPLATE_BOOKMARK` | No | Template ID for bookmark notifications |
| `EMAILJS_TEMPLATE_SHARE` | No | Template ID for share notifications |
| `EMAILJS_TEMPLATE_NEWDATA` | No | Template ID for new data alerts |

---

## Team

Built by **Block 22-ITE-08** — School of Information Technology Education, Universidad de Dagupan.

| Name | Role |
|------|------|
| **Julius Akeem De Leon** | Project Lead / Full-Stack Developer |
| **Jannahley Calaguin** | Frontend Developer / UI Design |
| **Shaira Sagun** | Backend Developer / Database |
| **Chris Lawrence Mamaril** | API Integration / Data Processing |
| **Ron Eleazer Manaoat** | Testing / Documentation / DevOps |

---

## Acknowledgments

- **Universidad de Dagupan** — School of Information Technology Education, for the academic framework and guidance under the ITP07 capstone program
- **Department of Budget and Management (DBM)** — [dbm.gov.ph](https://www.dbm.gov.ph/) — for publishing open budget data that makes projects like this possible
- **data.gov.ph** — The Philippine government's open data portal, powered by CKAN
- **Open-source community** — Chart.js, PHPUnit, Jest, fast-check, and the countless contributors whose tools power this project

---

## License

This project is licensed under the **MIT License** — see the [LICENSE](LICENSE) file for details.

```
MIT License

Copyright (c) 2026 CivicLens Team — Universidad de Dagupan

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software, and to permit persons to whom the Software is
furnished to do so, subject to the following conditions:

The above copyright notice and this permission notice shall be included in all
copies or substantial portions of the Software.

THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT.
```

---

<p align="center">
  <strong>CivicLens</strong> — Transparency starts with access.<br>
  <em>ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan</em>
</p>
