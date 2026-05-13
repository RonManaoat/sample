# Design Document — CivicLens

## Overview

CivicLens is a PHP server-side-rendered web application that surfaces Philippine government budget data from the [data.gov.ph](https://data.gov.ph) CKAN open data portal. It targets civic-minded users who want to explore, bookmark, and share budget records without needing to navigate raw government datasets.

The system is intentionally built without a JavaScript framework. All page rendering is handled by PHP, with vanilla JavaScript used only for client-side interactivity (filtering, chart rendering, modals). This keeps the deployment footprint minimal — a standard XAMPP/Apache + MySQL stack is sufficient.

**Key design decisions:**

- **PHP SSR + vanilla JS**: Avoids build tooling complexity; pages are fully rendered on the server and progressively enhanced in the browser.
- **JWT in httpOnly cookie**: Provides stateless session management without exposing tokens to JavaScript, mitigating XSS token theft.
- **Server-side proxy with file cache**: Solves CORS restrictions on the CKAN API and reduces upstream load by caching CSV responses as JSON for 6 hours.
- **EmailJS (client-side SDK)**: Delivers email notifications without requiring a server-side SMTP configuration, using a public key injected by PHP.
- **PDO with parameterized queries**: All database access goes through PDO prepared statements to prevent SQL injection.

---

## Architecture

The application follows a classic multi-page application (MPA) architecture with a thin API layer for AJAX operations.

```mermaid
graph TD
    Browser["Browser (Vanilla JS + Chart.js)"]
    PHP["PHP Pages (SSR)"]
    API["PHP API Endpoints (/api/)"]
    Proxy["Data Proxy (/api/proxy.php)"]
    Cache["File Cache (/cache/*.json)"]
    MySQL["MySQL Database (PDO)"]
    CKAN["data.gov.ph CKAN API"]
    Google["Google OAuth 2.0"]
    EmailJS["EmailJS SDK (client-side)"]

    Browser -->|"Page requests"| PHP
    Browser -->|"AJAX (fetch)"| API
    Browser -->|"Data fetch"| Proxy
    Browser -->|"Email send"| EmailJS
    PHP -->|"Session / JWT verify"| MySQL
    API -->|"CRUD operations"| MySQL
    Proxy -->|"Cache HIT"| Cache
    Proxy -->|"Cache MISS → fetch"| CKAN
    Proxy -->|"Write JSON"| Cache
    PHP -->|"OAuth redirect"| Google
    Google -->|"code callback"| PHP
```

### Request Lifecycle

1. **Page load**: Browser requests a PHP page. PHP verifies the JWT cookie via `verifyJWT()`, populates session data, and renders HTML with embedded data and CSRF token.
2. **Data fetch**: JavaScript calls `api/proxy.php?source=<slug>` for each of the five priority slugs. The proxy checks the file cache; on a miss it fetches from CKAN, parses the CSV with PHP's built-in functions, writes JSON to `/cache/`, and returns the records.
3. **User actions**: Bookmarks, annotations, share cards, and profile updates are sent as `fetch()` AJAX calls to `/api/` endpoints with `X-CSRF-Token` headers.
4. **Email notifications**: JavaScript calls `emailjs.send()` directly from the browser using a public key injected by PHP into the page.

---

## Components and Interfaces

### PHP Pages

| File | Auth Required | Role | Description |
|---|---|---|---|
| `index.php` | No | — | Landing page |
| `login.php` | No | — | Google OAuth 2.0 callback handler |
| `logout.php` | Yes | any | Clears cookie, destroys session |
| `dashboard.php` | Yes | any | Main budget dashboard |
| `search.php` | Yes | any | Search and filter records |
| `bookmarks.php` | Yes | any | User bookmark management |
| `profile.php` | Yes | any | User profile and notification prefs |
| `share.php` | No | — | Public shared card view |
| `admin.php` | Yes | admin | Admin panel |
| `404.php` | No | — | Custom 404 error page |

### PHP API Endpoints (`/api/`)

| File | Methods | Auth | CSRF | Description |
|---|---|---|---|---|
| `proxy.php` | GET | JWT | No | Fetch/cache CKAN data |
| `bookmarks.php` | GET, POST, PUT, DELETE | JWT | POST/PUT/DELETE | Bookmark CRUD + rate limit |
| `share.php` | POST | JWT | Yes | Create shared card |
| `users.php` | GET, PUT | JWT | PUT | Profile and preferences |
| `admin.php` | GET, POST, PUT, DELETE | JWT (admin) | POST/PUT/DELETE | User and data source management |
| `cache.php` | POST | JWT (admin) | Yes | Force cache refresh |

### PHP Includes (`/includes/`)

| File | Description |
|---|---|
| `auth.php` | `verifyJWT()`, `requireAuth()`, `requireAdmin()` |
| `db.php` | PDO connection factory, returns singleton `$pdo` |
| `jwt.php` | `signJWT(payload)`, `verifyJWT(token)` — pure HS256 implementation |
| `csrf.php` | `generateCsrfToken()`, `validateCsrfToken()` |
| `helpers.php` | `sanitizeHtml()`, `formatPeso()`, shared utilities |

### JavaScript Modules (`/assets/js/`)

| File | Description |
|---|---|
| `dashboard.js` | Data fetch orchestration, KPI computation, filter/search logic, table pagination |
| `charts.js` | Chart.js instance management (create, destroy, re-render) |
| `bookmarks.js` | Bookmark card rendering, inline annotation editing, delete confirmation |
| `search.js` | Search page filter chips, result card rendering |
| `share.js` | Share modal, link copy, EmailJS share notification |
| `profile.js` | Preferences form submission |
| `admin.js` | Admin table rendering, data source management |
| `notifications.js` | EmailJS initialization and send wrappers |
| `ui.js` | Skeleton loaders, navbar hamburger, sidebar toggle, confirmation dialogs |

### Key JavaScript Interfaces

```javascript
// Global data store populated after proxy fetches settle
window.civicData = []; // Array of budget record objects

// Filter state (managed by dashboard.js / search.js)
window.activeFilters = {
  sector: 'All',
  fiscalYear: 'All',
  agency: 'All',
  expenditureClass: 'All'
};

// Chart instance registry (managed by charts.js)
const chartInstances = {
  agencyBar: null,
  obligationsLine: null,
  expenditureStacked: null
};

// EmailJS wrapper (notifications.js)
function sendEmail(templateId, params) { /* returns Promise */ }
```

---

## Data Models

### MySQL Schema

```sql
-- Users table
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  google_id     VARCHAR(255) NOT NULL UNIQUE,
  name          VARCHAR(255) NOT NULL,
  email         VARCHAR(255) NOT NULL UNIQUE,
  avatar        VARCHAR(512),
  role          ENUM('user', 'admin') NOT NULL DEFAULT 'user',
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  notify_bookmarks  TINYINT(1) NOT NULL DEFAULT 1,
  notify_new_data   TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Bookmarks table
CREATE TABLE bookmarks (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  agency        VARCHAR(255) NOT NULL,
  program       VARCHAR(255),
  fiscal_year   VARCHAR(10),
  amount        DECIMAL(20, 2),
  expenditure_class VARCHAR(50),
  annotation    TEXT,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_user_created (user_id, created_at)
);

-- Shared cards table
CREATE TABLE shared_cards (
  id            CHAR(36) PRIMARY KEY,          -- UUID v4
  user_id       INT UNSIGNED NOT NULL,
  agency        VARCHAR(255) NOT NULL,
  program       VARCHAR(255),
  fiscal_year   VARCHAR(10),
  amount        DECIMAL(20, 2),
  expenditure_class VARCHAR(50),
  view_count    INT UNSIGNED NOT NULL DEFAULT 0,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Data sources table
CREATE TABLE data_sources (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label         VARCHAR(255) NOT NULL,
  slug          VARCHAR(255) NOT NULL UNIQUE,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  last_fetched  TIMESTAMP NULL,
  last_status   ENUM('ok', 'failed', 'never') NOT NULL DEFAULT 'never'
);
```

### JWT Payload Structure

```json
{
  "id": 42,
  "email": "user@example.com",
  "role": "user",
  "iat": 1700000000,
  "exp": 1700604800
}
```

### Proxy Response Structure

```json
{
  "data": [
    {
      "agency": "Department of Education",
      "program": "Basic Education Program",
      "fiscal_year": "2024",
      "appropriation": 850000000000.00,
      "obligations": 820000000000.00,
      "disbursements": 790000000000.00,
      "unobligated_balance": 30000000000.00,
      "expenditure_class": "MOOE",
      "sector": "Social Services"
    }
  ],
  "stale": false,
  "cached_at": null,
  "source": "national-expenditure-program"
}
```

When `stale: true`, `cached_at` contains an ISO 8601 timestamp of the last successful cache write.

### Cache File Structure (`/cache/<slug>.json`)

```json
{
  "fetched_at": "2024-11-15T08:30:00+08:00",
  "records": [ /* array of parsed record objects */ ]
}
```

### File System Layout

```
/
├── index.php
├── login.php
├── logout.php
├── dashboard.php
├── search.php
├── bookmarks.php
├── profile.php
├── share.php
├── admin.php
├── 404.php
├── .env.php              ← environment constants (gitignored)
├── .htaccess             ← deny access to .env.php, /cache/, route 404
├── .gitignore
├── /assets/
│   ├── /css/
│   │   └── style.css
│   ├── /js/
│   │   ├── dashboard.js
│   │   ├── charts.js
│   │   ├── bookmarks.js
│   │   ├── search.js
│   │   ├── share.js
│   │   ├── profile.js
│   │   ├── admin.js
│   │   ├── notifications.js
│   │   └── ui.js
│   └── /img/
│       ├── logo-icon.png
│       └── logo-horizontal-white.png
├── /includes/
│   ├── auth.php
│   ├── db.php
│   ├── jwt.php
│   ├── csrf.php
│   └── helpers.php
├── /api/
│   ├── proxy.php
│   ├── bookmarks.php
│   ├── share.php
│   ├── users.php
│   ├── admin.php
│   └── cache.php
└── /cache/
    └── .gitkeep
```

---

## Correctness Properties

*A property is a characteristic or behavior that should hold true across all valid executions of a system — essentially, a formal statement about what the system should do. Properties serve as the bridge between human-readable specifications and machine-verifiable correctness guarantees.*

### Property 1: OAuth State Validation

*For any* OAuth callback request, the system should accept the request and proceed with token exchange if and only if the `state` parameter in the callback exactly matches the `state` value stored in the PHP session at the time the OAuth redirect was initiated; any mismatch should result in rejection.

**Validates: Requirements 1.2, 1.3**

---

### Property 2: JWT Accept/Reject Invariant

*For any* JWT token presented to `verifyJWT()`, the function should return the decoded payload if and only if the token has a valid HS256 signature (using `JWT_SECRET`), a non-expired `exp` claim, and a well-formed payload; any token that fails any of these conditions should return `false`.

**Validates: Requirements 2.1, 2.3, 2.7**

---

### Property 3: Data Merge Completeness

*For any* set of proxy fetch results (some successful, some failed), `window.civicData` after merging should contain exactly the union of records from all successful fetches and no records from failed fetches.

**Validates: Requirements 4.3, 4.4**

---

### Property 4: KPI Aggregation Correctness

*For any* collection of budget records in `window.civicData`, each KPI card value (Total Appropriation, Total Obligations, Disbursements, Unobligated Balance) should equal the arithmetic sum of the corresponding numeric field across all records in the collection.

**Validates: Requirements 4.5**

---

### Property 5: Filter Correctness

*For any* filter state (sector, fiscal year, agency, expenditure class) and any dataset, every record displayed after filtering should satisfy all active filter conditions simultaneously (AND semantics), and no record that satisfies all active conditions should be omitted.

**Validates: Requirements 4.9, 8.4**

---

### Property 6: Search Filter Correctness

*For any* search term and any dataset, every record displayed in the search results should contain the search term (case-insensitive) in at least one of: agency name, program name, or fiscal year; and no matching record should be omitted.

**Validates: Requirements 4.10, 8.3**

---

### Property 7: Chart Instance Uniqueness

*For any* sequence of chart render calls on a given canvas element, after each render completes there should be exactly one active Chart.js instance registered for that canvas (or zero if the data is empty and no chart was created).

**Validates: Requirements 5.4**

---

### Property 8: Peso Currency Formatting

*For any* non-negative numeric value, the formatted output should begin with the `₱` symbol, use commas as thousands separators, and end with exactly two decimal digits (e.g., `₱1,234,567.89`).

**Validates: Requirements 5.6**

---

### Property 9: Cache Freshness Determination

*For any* cache file with a recorded `fetched_at` timestamp, the proxy should classify the cache as fresh if and only if the elapsed time since `fetched_at` is strictly less than 6 hours; otherwise it should classify the cache as stale.

**Validates: Requirements 6.3, 6.4**

---

### Property 10: Bookmark Rate Limit Enforcement

*For any* user and any bookmark creation request, the system should accept the request if the user has fewer than 30 bookmarks recorded within the preceding 60-minute rolling window, and reject it with HTTP 429 if the user has 30 or more bookmarks in that window.

**Validates: Requirements 7.3, 13.11**

---

### Property 11: Annotation HTML Sanitization

*For any* annotation string submitted by a user, the value stored in the database should contain no HTML tags (i.e., `strip_tags()` applied to the stored value should equal the stored value itself).

**Validates: Requirements 7.12, 13.4**

---

### Property 12: HTML Output Escaping

*For any* user-supplied string rendered into an HTML page, the rendered output should not contain any unescaped instances of `<`, `>`, `&`, `"`, or `'`; each should appear only as its `htmlspecialchars` equivalent (`&lt;`, `&gt;`, `&amp;`, `&quot;`, `&#039;`).

**Validates: Requirements 13.3**

---

### Property 13: CSRF Token Enforcement

*For any* POST, PUT, or DELETE request to an API endpoint, the system should process the request if and only if the `X-CSRF-Token` header value exactly matches the per-session CSRF token; any request with a missing or mismatched token should receive HTTP 403 and no processing should occur.

**Validates: Requirements 13.6, 13.7**

---

### Property 14: Notification Preference Gating

*For any* user with a given notification preference (bookmark or new-data), an email notification of the corresponding type should be sent if and only if the preference is enabled; no email of that type should be sent when the preference is disabled, regardless of what action triggered the notification.

**Validates: Requirements 12.3, 12.6**

---

### Property 15: Share Card View Count Monotonicity

*For any* valid shared card, each distinct page load of `share.php?id=<id>` should increment the `view_count` for that card by exactly 1, so that after N page loads the view count equals its initial value plus N.

**Validates: Requirements 9.9**

---

## Error Handling

### Authentication Errors

| Condition | Behavior |
|---|---|
| Missing `civiclens_token` cookie | Redirect to `index.php` |
| Expired or invalid JWT | Delete cookie, redirect to `index.php` |
| Non-admin accessing admin page | Redirect to `dashboard.php` with permission message |
| `verifyJWT()` returns false in API | HTTP 401 `{"error": "Unauthorized"}` |

### OAuth Errors

| Condition | Behavior |
|---|---|
| `error` param in callback | Display error message + "Try again" link |
| `error=access_denied` | Display "Account unavailable" + "Try again" link |
| State mismatch | Display security mismatch error + "Try again" link |
| Token exchange failure | Display error + "Try again" link, no session created |
| Userinfo fetch failure | Display error + "Try again" link, no session created |
| DB upsert failure | Display error + "Try again" link, no cookie set |

### Proxy / Data Errors

| Condition | Behavior |
|---|---|
| No CSV resource in CKAN metadata | HTTP 503 `{"error": "No data source available for slug"}` |
| Upstream fetch fails, stale cache exists | Return stale data with `X-Cache: STALE` and `stale: true` in body |
| Upstream fetch fails, no cache | HTTP 503 `{"error": "Data unavailable"}` |
| All five slug fetches fail | Display error banner; no KPI cards, charts, or table rows rendered |
| One or more slug fetches fail | Display error banner identifying failed slugs; merge successful records |

### API Errors

| Condition | HTTP Status | Response |
|---|---|---|
| Missing/invalid CSRF token | 403 | `{"error": "Invalid CSRF token"}` |
| Missing/invalid JWT | 401 | `{"error": "Unauthorized"}` |
| Bookmark rate limit exceeded | 429 | `{"error": "Rate limit exceeded. Try again later."}` |
| Database operation failure | 500 | `{"error": "Internal server error"}` (no SQL details) |
| Resource not found | 404 | `{"error": "Not found"}` |

### Client-Side Errors

- **EmailJS send failure**: Display inline error message in the relevant modal or page section; do not crash the application.
- **Annotation update failure**: Display error message and restore the previous annotation text in the UI.
- **Share creation failure**: Display error within the modal; keep "Create Link" button available for retry.
- **Clipboard copy failure**: Display a fallback message prompting the user to copy the URL manually.

### Security Error Suppression

Database errors returned to the client must never include SQL query text, table names, column names, or credential information. PHP error display (`display_errors`) must be off in production; errors are logged server-side only.

---

## Testing Strategy

### Overview

The testing strategy uses two complementary approaches:

1. **Unit / example-based tests** — verify specific behaviors, edge cases, and integration points with concrete inputs and expected outputs.
2. **Property-based tests** — verify universal invariants across a wide range of generated inputs, catching edge cases that example tests miss.

### Property-Based Testing Library

**Language**: PHP (server-side logic) + JavaScript (client-side logic)

- **PHP properties**: [eris](https://github.com/giorgiosironi/eris) (PHPUnit extension for property-based testing) or a lightweight custom generator using PHPUnit's data providers with randomized inputs.
- **JavaScript properties**: [fast-check](https://fast-check.dev/) (property-based testing for JavaScript/TypeScript).

Each property test must run a **minimum of 100 iterations**.

Each property test must be tagged with a comment in the format:
`// Feature: civiclens, Property <N>: <property_text>`

### Unit Test Coverage

**PHP (PHPUnit)**:

- `jwt.php`: `signJWT` / `verifyJWT` round-trip, expired token rejection, tampered signature rejection.
- `csrf.php`: Token generation uniqueness, token validation (match/mismatch).
- `helpers.php`: `sanitizeHtml()` strips tags, `formatPeso()` formats correctly.
- `auth.php`: `requireAuth()` redirects on missing/invalid token, `requireAdmin()` redirects non-admin.
- `proxy.php`: Cache freshness logic (6-hour threshold), stale fallback behavior, CSV-to-JSON parsing.
- `bookmarks.php` (API): Rate limit counting query, annotation sanitization before insert.

**JavaScript (Jest + fast-check)**:

- `dashboard.js`: Data merge logic, KPI summation, filter application, search filtering.
- `charts.js`: Chart instance lifecycle (create, destroy, re-create).
- `notifications.js`: Preference gating (email not sent when disabled).
- `helpers.js`: `formatPeso()` formatting invariant.

### Property Test Implementations

**Property 1 — OAuth State Validation** (PHP/PHPUnit):
```php
// Feature: civiclens, Property 1: OAuth state validation
// Generate random state strings; verify only exact match passes
forAll(string())->check(function($state) {
    $_SESSION['oauth_state'] = $state;
    $this->assertTrue(validateOAuthState($state));       // match → pass
    $this->assertFalse(validateOAuthState($state . 'x')); // mismatch → fail
});
```

**Property 2 — JWT Accept/Reject Invariant** (PHP/PHPUnit):
```php
// Feature: civiclens, Property 2: JWT accept/reject invariant
// Generate random payloads; sign then verify should round-trip
forAll(validPayload())->check(function($payload) {
    $token = signJWT($payload);
    $decoded = verifyJWT($token);
    $this->assertEquals($payload['id'], $decoded['id']);
    $this->assertEquals($payload['email'], $decoded['email']);
});
// Also: tampered tokens must return false
forAll(string())->check(function($garbage) {
    $this->assertFalse(verifyJWT($garbage));
});
```

**Property 3 — Data Merge Completeness** (JavaScript/fast-check):
```javascript
// Feature: civiclens, Property 3: Data merge completeness
fc.assert(fc.property(
  fc.array(fc.record({ slug: fc.string(), records: fc.array(budgetRecord()) })),
  fc.array(fc.string()),  // failed slugs
  (successes, failures) => {
    const merged = mergeProxyResults(successes, failures);
    const expectedCount = successes.reduce((n, s) => n + s.records.length, 0);
    return merged.length === expectedCount;
  }
), { numRuns: 100 });
```

**Property 4 — KPI Aggregation Correctness** (JavaScript/fast-check):
```javascript
// Feature: civiclens, Property 4: KPI aggregation correctness
fc.assert(fc.property(
  fc.array(budgetRecord(), { minLength: 0, maxLength: 500 }),
  (records) => {
    const kpis = computeKPIs(records);
    const expectedAppropriation = records.reduce((s, r) => s + r.appropriation, 0);
    return Math.abs(kpis.totalAppropriation - expectedAppropriation) < 0.01;
  }
), { numRuns: 100 });
```

**Property 5 — Filter Correctness** (JavaScript/fast-check):
```javascript
// Feature: civiclens, Property 5: Filter correctness
fc.assert(fc.property(
  fc.array(budgetRecord(), { minLength: 1 }),
  filterState(),
  (records, filters) => {
    const result = applyFilters(records, filters);
    return result.every(r => matchesAllFilters(r, filters)) &&
           records.filter(r => matchesAllFilters(r, filters)).length === result.length;
  }
), { numRuns: 100 });
```

**Property 8 — Peso Currency Formatting** (JavaScript/fast-check):
```javascript
// Feature: civiclens, Property 8: Peso currency formatting
fc.assert(fc.property(
  fc.float({ min: 0, max: 1e15, noNaN: true }),
  (amount) => {
    const formatted = formatPeso(amount);
    return formatted.startsWith('₱') &&
           /^\₱[\d,]+\.\d{2}$/.test(formatted);
  }
), { numRuns: 100 });
```

**Property 11 — Annotation HTML Sanitization** (PHP/PHPUnit):
```php
// Feature: civiclens, Property 11: Annotation HTML sanitization
forAll(htmlString())->check(function($input) {
    $sanitized = sanitizeAnnotation($input);
    $this->assertEquals($sanitized, strip_tags($sanitized));
});
```

**Property 12 — HTML Output Escaping** (PHP/PHPUnit):
```php
// Feature: civiclens, Property 12: HTML output escaping
forAll(string())->check(function($input) {
    $escaped = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
    $this->assertStringNotContainsString('<', $escaped);
    $this->assertStringNotContainsString('>', $escaped);
    $this->assertStringNotContainsString('"', $escaped);
});
```

**Property 13 — CSRF Token Enforcement** (PHP/PHPUnit):
```php
// Feature: civiclens, Property 13: CSRF token enforcement
forAll(string(), string())->check(function($sessionToken, $requestToken) {
    $_SESSION['csrf_token'] = $sessionToken;
    if ($sessionToken === $requestToken) {
        $this->assertTrue(validateCsrfToken($requestToken));
    } else {
        $this->assertFalse(validateCsrfToken($requestToken));
    }
});
```

### Integration Tests

The following behaviors require integration tests (1–3 examples each) rather than property tests:

- **OAuth flow end-to-end**: Mock Google endpoints; verify full login → JWT cookie → redirect flow.
- **Proxy cache behavior**: Verify `X-Cache: HIT`, `MISS`, and `STALE` headers with real file system interactions.
- **Bookmark rate limit**: Insert 29 bookmarks, verify 30th succeeds; insert 30th, verify 31st returns HTTP 429.
- **Admin panel access control**: Verify non-admin redirect and admin access.
- **Share card view count**: Load `share.php` twice; verify `view_count` incremented by 2.
- **EmailJS notification gating**: Mock `emailjs.send`; verify it is called when preference is enabled and not called when disabled.

### Smoke Tests

- `.env.php` is not accessible via HTTP (returns 403).
- `/cache/` directory is not accessible via HTTP (returns 403 or 404).
- `404.php` is served for non-existent routes with HTTP 404 status.
- All five priority CKAN slugs are registered in the `data_sources` table on fresh install.
