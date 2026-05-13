# CivicLens Implementation Tasks

## Overview

This document lists all implementation tasks for the CivicLens feature spec. Tasks are organized by functional area and follow the file structure defined in the design document. Each task references the relevant requirements and, where applicable, the correctness properties verified by property-based tests.

**Testing frameworks:** PHPUnit (PHP unit + property tests) | Jest + fast-check (JavaScript unit + property tests)

---

## Task 1: Project Setup and Infrastructure

**Requirements:** 15.1, 15.2, 15.3, 15.4, 15.5, 15.6, 15.7, 15.8

Set up the project directory structure, environment configuration, and server configuration files.

- [x] 1.1 Create the full directory structure: /assets/css/, /assets/js/, /assets/img/, /includes/, /api/, /cache/
- [x] 1.2 Create .env.php with all required constants as empty strings (GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET, GOOGLE_REDIRECT_URI, JWT_SECRET, DB_HOST, DB_NAME, DB_USER, DB_PASS, EMAILJS_PUBLIC_KEY, EMAILJS_SERVICE_ID, EMAILJS_TEMPLATE_BOOKMARK, EMAILJS_TEMPLATE_SHARE, EMAILJS_TEMPLATE_NEWDATA)
- [x] 1.3 Create .gitignore excluding .env.php, /cache/*.json, and /logs/
- [x] 1.4 Create /cache/.gitkeep so the cache directory is tracked by Git while its JSON contents are ignored
- [x] 1.5 Create .htaccess with rules to: deny direct HTTP access to .env.php (return 403), deny direct HTTP access to /cache/ directory (return 403), and route requests for non-existent files/directories to 404.php with HTTP 404
- [x] 1.6 Create the MySQL schema by executing the four CREATE TABLE statements from the design document: users, bookmarks, shared_cards, data_sources
- [x] 1.7 Seed the data_sources table with the five priority CKAN slugs: national-expenditure-program, general-appropriations-act, budget-execution-documents, saob, allotment-release-orders
- [x] 1.8 Place logo-icon.png and logo-horizontal-white.png in /assets/img/


---

## Task 2: PHP Utilities — jwt.php

**Requirements:** 1.10, 1.11, 2.1, 2.3, 2.6, 2.7, 2.8, 13.8

Implement the pure HS256 JWT sign and verify functions.

- [x] 2.1 Create /includes/jwt.php with signJWT(payload) that encodes header and payload as base64url JSON, computes an HMAC-SHA256 signature using JWT_SECRET, and returns the three-part dot-separated token string
- [x] 2.2 Implement verifyJWT(token) that splits the token, verifies the HMAC-SHA256 signature, checks that the exp claim is in the future, and returns the decoded payload array on success or false on any failure
- [x] 2.3 Ensure verifyJWT returns false for malformed tokens, expired tokens, tokens with tampered payloads, and tokens with invalid signatures
- [-] 2.4 Write PHPUnit unit tests for jwt.php: sign-then-verify round-trip, expired token rejection, tampered signature rejection, garbage input returns false
- [x] 2.5 Write property-based test for Property 2 (JWT Accept/Reject Invariant): for any valid payload, signJWT then verifyJWT returns the original id and email; for any garbage string, verifyJWT returns false

**PBT:** Property 2 — JWT Accept/Reject Invariant
**Validates: Requirements 2.1, 2.3, 2.7**


---

## Task 3: PHP Utilities — csrf.php

**Requirements:** 13.5, 13.6, 13.7

Implement per-session CSRF token generation and validation.

- [x] 3.1 Create /includes/csrf.php with generateCsrfToken() that generates a cryptographically random token, stores it in $_SESSION['csrf_token'], and returns it
- [x] 3.2 Implement validateCsrfToken(token) that compares the provided token against $_SESSION['csrf_token'] using hash_equals() and returns true on match or false on mismatch or missing session token
- [x] 3.3 Write PHPUnit unit tests: token generation produces unique values across calls, validateCsrfToken returns true on exact match and false on any mismatch
- [x] 3.4 Write property-based test for Property 13 (CSRF Token Enforcement): for any pair of session token and request token strings, validateCsrfToken returns true if and only if they are equal

**PBT:** Property 13 — CSRF Token Enforcement
**Validates: Requirements 13.6, 13.7**

---

## Task 4: PHP Utilities — db.php

**Requirements:** 13.1, 13.2, 15.2

Implement the PDO connection factory.

- [x] 4.1 Create /includes/db.php that reads DB_HOST, DB_NAME, DB_USER, DB_PASS from .env.php constants and returns a singleton PDO instance with error mode set to ERRMODE_EXCEPTION and default fetch mode set to FETCH_ASSOC
- [x] 4.2 Configure the PDO connection with charset=utf8mb4 in the DSN
- [x] 4.3 Ensure db.php does not expose connection credentials or PDO error details in any output

---

## Task 5: PHP Utilities — helpers.php

**Requirements:** 5.6, 7.12, 13.3, 13.4

Implement shared utility functions.

- [x] 5.1 Create /includes/helpers.php with sanitizeHtml(input) that applies strip_tags() to the input and returns the result
- [x] 5.2 Implement formatPeso(amount) that formats a numeric value as Philippine Peso currency with the peso sign, comma thousands separators, and exactly two decimal places (e.g., 1234567.89 becomes P1,234,567.89)
- [x] 5.3 Write PHPUnit unit tests for sanitizeHtml: strips script tags, strips anchor tags, passes plain text unchanged
- [x] 5.4 Write PHPUnit unit tests for formatPeso: zero formats as P0.00, integer formats correctly, decimal formats correctly
- [x] 5.5 Write property-based test for Property 11 (Annotation HTML Sanitization): for any HTML string input, sanitizeHtml output equals strip_tags applied to itself
- [x] 5.6 Write property-based test for Property 12 (HTML Output Escaping): for any string input, htmlspecialchars with ENT_QUOTES and UTF-8 produces output containing no unescaped <, >, &, ", or ' characters

**PBT:** Property 11 — Annotation HTML Sanitization
**Validates: Requirements 7.12, 13.4**

**PBT:** Property 12 — HTML Output Escaping
**Validates: Requirements 13.3**

---

## Task 6: PHP Utilities — auth.php

**Requirements:** 2.1, 2.2, 2.3, 2.4, 2.5, 2.7, 2.8, 6.1, 6.2

Implement authentication guards used by all protected pages and API endpoints.

- [x] 6.1 Create /includes/auth.php with requireAuth() that reads the civiclens_token cookie, calls verifyJWT(), and on failure deletes the cookie and redirects to index.php
- [x] 6.2 Implement requireAdmin() that calls requireAuth() first, then checks that the decoded role equals 'admin', and on failure redirects to dashboard.php with a permission message stored in the session
- [x] 6.3 Ensure verifyJWT() is re-exported or accessible from auth.php for use in API endpoints, returning false on any failure
- [x] 6.4 Write PHPUnit unit tests: requireAuth redirects on missing cookie, requireAuth redirects on expired token, requireAdmin redirects non-admin to dashboard


---

## Task 7: Landing Page — index.php

**Requirements:** 3.1, 3.2, 3.3, 3.4, 3.5, 14.3, 14.4, 14.8

Implement the public landing page.

- [x] 7.1 Create index.php that calls session_start() and require_once '.env.php' as the first executable statements, then generates a CSRF token and renders the page without requiring authentication
- [x] 7.2 Render a sticky navbar with the CivicLens logo and a "Sign in" link to login.php
- [x] 7.3 Render a hero section with logo-icon.png at 80px wide centered above the headline, the CivicLens name, a single-line tagline, and a description of no more than 50 words
- [x] 7.4 Render a "Sign in with Google" button that links to login.php
- [x] 7.5 Render an explainer section with at least one paragraph about the Department of Budget and Management (no more than 75 words) and at least one paragraph about the data.gov.ph open data portal (no more than 75 words)
- [x] 7.6 Render a footer with navy background, white text, logo-horizontal-white.png at height 30px, and the text "ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan"
- [x] 7.7 Set the browser tab title to "CivicLens"

---

## Task 8: Google OAuth 2.0 Login Flow — login.php

**Requirements:** 1.1, 1.2, 1.3, 1.4, 1.5, 1.6, 1.7, 1.8, 1.9, 1.10, 1.11, 1.12, 1.13, 1.14, 15.5

Implement the full Google OAuth 2.0 login and callback handler.

- [x] 8.1 Create login.php that calls session_start() and require_once '.env.php' as the first executable statements
- [x] 8.2 When no "code" query parameter is present, generate a random state string, store it in $_SESSION['oauth_state'], and redirect the browser to the Google OAuth 2.0 consent screen URL with scopes "openid email profile", client_id, redirect_uri, response_type=code, and the state parameter
- [x] 8.3 When a "code" parameter is present, verify that the "state" query parameter exactly matches $_SESSION['oauth_state']; on mismatch, display a security mismatch error message and a "Try again" link to login.php
- [x] 8.4 When state is valid, POST to https://oauth2.googleapis.com/token with the code, client_id, client_secret, redirect_uri, and grant_type=authorization_code; on non-200 response or missing access_token, display an error message and a "Try again" link
- [x] 8.5 When token exchange succeeds, fetch the user profile from https://www.googleapis.com/oauth2/v2/userinfo using the access token; on failure or missing id field, display an error message and a "Try again" link
- [x] 8.6 When a valid user profile is received, upsert the user row in the users table (INSERT ... ON DUPLICATE KEY UPDATE) setting name, email, avatar, and last_login; on DB failure, display an error message and a "Try again" link
- [x] 8.7 When the upsert succeeds, sign a JWT with payload {id, email, role, iat, exp: now + 604800} using signJWT() and store it in an httpOnly, SameSite=Strict, path=/ cookie named civiclens_token (add Secure flag when HTTPS), then redirect to dashboard.php
- [x] 8.8 When Google returns an "error" query parameter, display an error message and a "Try again" link; when error=access_denied, display an "Account unavailable" message
- [x] 8.9 Write property-based test for Property 1 (OAuth State Validation): for any random state string, validateOAuthState returns true on exact match and false on any mismatch

**PBT:** Property 1 — OAuth State Validation
**Validates: Requirements 1.2, 1.3**

---

## Task 9: Logout — logout.php

**Requirements:** 2.9

Implement the logout handler.

- [x] 9.1 Create logout.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAuth()
- [x] 9.2 Set the civiclens_token cookie to an expired value (expiry in the past) to delete it from the browser
- [x] 9.3 Call session_destroy() to destroy the PHP session
- [x] 9.4 Redirect to index.php


---

## Task 10: Data Proxy and Caching — api/proxy.php

**Requirements:** 6.1, 6.2, 6.3, 6.4, 6.5, 6.6, 6.7, 6.8, 6.9, 6.10, 13.10

Implement the server-side data proxy with file-based caching.

- [x] 10.1 Create api/proxy.php that calls session_start() and require_once '../.env.php' as the first executable statements, then verifies the JWT cookie using verifyJWT(); on failure return HTTP 401 with JSON error body
- [x] 10.2 Read the "source" query parameter and validate it against the active slugs in the data_sources table; on invalid slug return HTTP 400
- [x] 10.3 Check whether /cache/{slug}.json exists and was written within the past 6 hours; if fresh, return its records with header X-Cache: HIT
- [x] 10.4 On cache miss, fetch the CKAN package metadata for the slug from the data.gov.ph API and extract the URL of the first CSV resource; if no CSV resource is found, return HTTP 503 with JSON error body
- [x] 10.5 Fetch the CSV file server-side using file_get_contents or cURL, parse it into structured records using PHP's built-in CSV functions, write the records as JSON to /cache/{slug}.json with a fetched_at timestamp, and return the records with header X-Cache: MISS
- [x] 10.6 If the upstream fetch fails and a stale cache file exists, return the stale cache contents with header X-Cache: STALE and include stale:true and cached_at in the response body
- [x] 10.7 If the upstream fetch fails and no cache file exists, return HTTP 503 with JSON error body
- [x] 10.8 Update the last_fetched and last_status columns in the data_sources table after each fetch attempt
- [x] 10.9 Write PHPUnit unit tests: cache freshness logic (6-hour threshold), stale fallback behavior, CSV-to-JSON parsing
- [x] 10.10 Write property-based test for Property 9 (Cache Freshness Determination): for any fetched_at timestamp, the proxy classifies the cache as fresh if and only if elapsed time is strictly less than 6 hours

**PBT:** Property 9 — Cache Freshness Determination
**Validates: Requirements 6.3, 6.4**

---

## Task 11: Dashboard Page — dashboard.php

**Requirements:** 4.1, 4.2, 4.3, 4.4, 4.5, 4.6, 4.7, 4.8, 4.9, 4.10, 4.11, 4.12, 14.3, 14.4, 14.5, 14.8, 14.10, 14.11

Implement the main authenticated dashboard page (PHP SSR shell).

- [x] 11.1 Create dashboard.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAuth()
- [x] 11.2 Render the sticky navbar with the CivicLens logo, user avatar, user name, and a logout link
- [x] 11.3 Render a sidebar with filter controls for Sector, Fiscal Year, Agency, and Expenditure Class, each defaulting to "All"; include a mobile toggle button for viewports below 768px
- [x] 11.4 Render four KPI card placeholders (Total Appropriation, Total Obligations, Disbursements, Unobligated Balance) with skeleton loader markup
- [x] 11.5 Render three chart canvas elements: agency bar chart, obligations vs disbursements line chart, and expenditure stacked bar chart; each with a "No data available" fallback message
- [x] 11.6 Render a paginated HTML table with 25 rows per page, sortable column headers, alternating row colors (white and #F8FAFF), hover highlight (#E8F0FE), and a sticky header row; include a search input above the table
- [x] 11.7 Inject the CSRF token and EMAILJS_PUBLIC_KEY into the page as JavaScript variables
- [x] 11.8 Set the browser tab title to "Dashboard — CivicLens"
- [x] 11.9 Display a permission message from the session if present (for non-admin redirect from admin.php)

---

## Task 12: Dashboard JavaScript — assets/js/dashboard.js

**Requirements:** 4.2, 4.3, 4.4, 4.5, 4.6, 4.7, 4.8, 4.9, 4.10, 4.11, 4.12

Implement the client-side data orchestration, KPI computation, filter logic, and table rendering.

- [x] 12.1 On DOMContentLoaded, show the loading spinner and fire five parallel fetch() calls to api/proxy.php for each of the five priority slugs
- [x] 12.2 When all five fetch calls settle, merge all successfully returned records into window.civicData and hide the loading spinner
- [x] 12.3 When one or more fetch calls fail, display an error banner identifying the failed slugs; merge successful records into window.civicData
- [x] 12.4 When all five fetch calls fail, display an error banner and render no KPI cards, charts, or table rows
- [x] 12.5 When any proxy response includes stale:true, display a yellow banner showing the cached_at timestamp
- [x] 12.6 Implement computeKPIs(records) that sums appropriation, obligations, disbursements, and unobligated_balance across all records and returns an object with the four totals
- [x] 12.7 Render the four KPI cards using the computed totals, formatted with formatPeso(); replace skeleton loaders with actual values
- [x] 12.8 Implement applyFilters(records, filters) that applies AND semantics across all active filter dimensions (sector, fiscalYear, agency, expenditureClass), returning only records that satisfy all active conditions
- [x] 12.9 When any sidebar filter value changes, call applyFilters(), re-render KPI cards, charts, and table within 300ms without reloading the page
- [x] 12.10 Implement search filtering: when the search input changes, filter window.civicData by agency name, program name, or fiscal year (case-insensitive) within 300ms and re-render only the table
- [x] 12.11 Implement table rendering with 25 rows per page, column sort (ascending/descending on header click), alternating row colors, and pagination controls
- [x] 12.12 On mobile (viewport below 768px), implement sidebar toggle: hide sidebar by default, show/hide on toggle button click
- [x] 12.13 Write Jest unit tests: data merge logic, KPI summation, filter application, search filtering
- [x] 12.14 Write property-based test for Property 3 (Data Merge Completeness): for any set of successful and failed proxy results, window.civicData contains exactly the union of records from successful fetches
- [x] 12.15 Write property-based test for Property 4 (KPI Aggregation Correctness): for any collection of budget records, each KPI value equals the arithmetic sum of the corresponding field
- [x] 12.16 Write property-based test for Property 5 (Filter Correctness): for any filter state and dataset, every displayed record satisfies all active filter conditions and no matching record is omitted
- [x] 12.17 Write property-based test for Property 6 (Search Filter Correctness): for any search term and dataset, every displayed record contains the search term in agency, program, or fiscal year, and no matching record is omitted

**PBT:** Property 3 — Data Merge Completeness
**Validates: Requirements 4.3, 4.4**

**PBT:** Property 4 — KPI Aggregation Correctness
**Validates: Requirements 4.5**

**PBT:** Property 5 — Filter Correctness
**Validates: Requirements 4.9, 8.4**

**PBT:** Property 6 — Search Filter Correctness
**Validates: Requirements 4.10, 8.3**


---

## Task 13: Charts JavaScript — assets/js/charts.js

**Requirements:** 5.1, 5.2, 5.3, 5.4, 5.5, 5.6, 5.7

Implement Chart.js instance management and chart rendering.

- [x] 13.1 Create assets/js/charts.js with a chartInstances registry object tracking agencyBar, obligationsLine, and expenditureStacked instances
- [x] 13.2 Implement renderAgencyBarChart(records) that computes the top 10 agencies by total budget allocation, destroys any existing agencyBar instance, and creates a new Chart.js bar chart using the navy and accent blue colors
- [x] 13.3 Implement renderObligationsLineChart(records) that plots Obligations vs Disbursements over fiscal quarters, destroys any existing obligationsLine instance, and creates a new Chart.js line chart
- [x] 13.4 Implement renderExpenditureStackedChart(records) that shows PS, MOOE, and CO expenditure per agency, destroys any existing expenditureStacked instance, and creates a new Chart.js stacked bar chart
- [x] 13.5 Ensure each render function checks for an existing instance before calling destroy() and does NOT call destroy() on a null or undefined instance
- [~] 13.6 When the data for a chart is empty, display the "No data available" message and do not create a Chart.js instance
- [~] 13.7 Format all monetary values in chart tooltips and labels using formatPeso()
- [~] 13.8 Write Jest unit tests: chart instance lifecycle (create, destroy, re-create without error)
- [~] 13.9 Write property-based test for Property 7 (Chart Instance Uniqueness): for any sequence of render calls on a given canvas, after each render there is exactly one active Chart.js instance (or zero if data is empty)

**PBT:** Property 7 — Chart Instance Uniqueness
**Validates: Requirements 5.4**

---

## Task 14: Search Page — search.php and assets/js/search.js

**Requirements:** 8.1, 8.2, 8.3, 8.4, 8.5, 8.6, 8.7, 14.3, 14.4, 14.7, 14.8

Implement the search page with filter chips and result cards.

- [~] 14.1 Create search.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAuth()
- [~] 14.2 Render a loading spinner, a search input, and filter chip groups for Year, Agency, and Sector
- [~] 14.3 Render a results container for result cards and an empty-state message placeholder
- [~] 14.4 Inject the CSRF token and EMAILJS_PUBLIC_KEY into the page as JavaScript variables
- [~] 14.5 Set the browser tab title to "Search — CivicLens"
- [~] 14.6 Create assets/js/search.js that on DOMContentLoaded fires five parallel fetch() calls to api/proxy.php for the five priority slugs, merges results into window.civicData, and hides the spinner
- [~] 14.7 Implement filter chip toggle logic: clicking a chip toggles it active/inactive; multiple active chips across different dimensions apply as AND conditions
- [~] 14.8 Implement search input handler: on input change, filter window.civicData by agency, program, or fiscal year (case-insensitive) within 300ms, combined with active chip filters
- [~] 14.9 Render each result as a card showing agency name, program name, fiscal year, amount (formatPeso), expenditure class, a Bookmark button, and a Share button
- [~] 14.10 When no records match, display the empty-state message
- [~] 14.11 When the proxy fetch fails, display an error banner and show no result cards

---

## Task 15: Bookmarks Feature — bookmarks.php, api/bookmarks.php, assets/js/bookmarks.js

**Requirements:** 7.1, 7.2, 7.3, 7.4, 7.5, 7.6, 7.7, 7.8, 7.9, 7.10, 7.11, 7.12, 13.1, 13.4, 13.11, 14.5, 14.6, 14.7, 14.8

Implement the bookmarks page, API endpoint, and client-side logic.

- [~] 15.1 Create bookmarks.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAuth(); set the browser tab title to "Bookmarks — CivicLens"
- [~] 15.2 Render skeleton loader placeholders while bookmarks are loading; replace with actual bookmark cards when loading completes
- [~] 15.3 Render each bookmark as a card showing agency name, amount (formatPeso), fiscal year, and annotation text (or placeholder if no annotation)
- [~] 15.4 Render an inline annotation editor on each card with a submit button; on submit, send a PUT request to api/bookmarks.php with the CSRF token
- [~] 15.5 Render a Delete button on each card; on click, show a confirmation dialog; on confirm, send a DELETE request to api/bookmarks.php with the CSRF token and remove the card from the UI
- [~] 15.6 When no bookmarks exist, display an empty-state message
- [~] 15.7 Create api/bookmarks.php that handles GET (list user bookmarks), POST (create bookmark), PUT (update annotation), and DELETE (delete bookmark)
- [~] 15.8 In the POST handler, check the rate limit: count bookmarks created by the user in the past 60 minutes; if 30 or more, return HTTP 429 with JSON error body
- [~] 15.9 In the POST and PUT handlers, sanitize annotation text using sanitizeHtml() before inserting or updating in the database
- [~] 15.10 Use parameterized PDO queries for all database operations in api/bookmarks.php
- [~] 15.11 Validate the CSRF token on POST, PUT, and DELETE requests; return HTTP 403 on mismatch
- [~] 15.12 Verify the JWT on all requests; return HTTP 401 on failure
- [~] 15.13 Create assets/js/bookmarks.js with bookmark card rendering, inline annotation editing, delete confirmation, and API call logic
- [~] 15.14 When a bookmark is created and the user's bookmark notification preference is enabled, trigger the bookmark confirmation email via EmailJS
- [~] 15.15 Write PHPUnit unit tests: rate limit counting query, annotation sanitization before insert
- [~] 15.16 Write property-based test for Property 10 (Bookmark Rate Limit Enforcement): for any user with N bookmarks in the past 60 minutes, the system accepts the request if N < 30 and rejects with HTTP 429 if N >= 30

**PBT:** Property 10 — Bookmark Rate Limit Enforcement
**Validates: Requirements 7.3, 13.11**


---

## Task 16: Share Cards Feature — share.php, api/share.php, assets/js/share.js

**Requirements:** 9.1, 9.2, 9.3, 9.4, 9.5, 9.6, 9.7, 9.8, 9.9, 9.10, 9.11, 9.12, 13.6, 13.7

Implement the share card creation, public view, and client-side share modal.

- [~] 16.1 Create api/share.php that handles POST requests: verify JWT and CSRF token, generate a UUID v4 as the share card id, insert a row into shared_cards, and return the shareable URL
- [~] 16.2 Use parameterized PDO queries for all database operations in api/share.php
- [~] 16.3 Create share.php as a public page (no authentication required) that reads the "id" query parameter, increments the view_count for the matching shared_cards row, and renders the card with agency name, program name, fiscal year, amount (formatPeso), and expenditure class
- [~] 16.4 Render the logo-icon.png at 40px wide in the top left of the share card
- [~] 16.5 Render a "Copy Link" button on share.php that copies the current page URL to the clipboard
- [~] 16.6 When the "id" parameter is missing or does not match any record, display a not-found message with a link to index.php
- [~] 16.7 Set the browser tab title to "Shared Budget Record — CivicLens" on share.php
- [~] 16.8 Create assets/js/share.js with a share modal that opens when the Share button is clicked, displays the record details and a "Create Link" button
- [~] 16.9 When "Create Link" is clicked, send a POST to api/share.php with the CSRF token; on success, display the shareable URL and a "Copy Link" button; on failure, display an error message and keep the "Create Link" button available
- [~] 16.10 When "Copy Link" is clicked, copy the URL to the clipboard and display a brief confirmation; on clipboard failure, display a fallback message prompting manual copy
- [~] 16.11 Implement the recipient email field: when submitted, call EmailJS to send a share notification email with the URL, agency name, and fiscal year; on failure, display an error message within the modal
- [~] 16.12 Write an integration test: load share.php twice for the same id and verify view_count incremented by 2

---

## Task 17: User Profile and Notification Preferences — profile.php, api/users.php, assets/js/profile.js

**Requirements:** 10.1, 10.2, 10.3, 10.4, 10.5, 10.6, 12.3, 12.6, 14.3, 14.4, 14.8

Implement the user profile page, preferences API, and client-side form logic.

- [~] 17.1 Create profile.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAuth(); set the browser tab title to "Profile — CivicLens"
- [~] 17.2 Render the user's Google avatar, full name, email address, and account creation date
- [~] 17.3 Render two checkboxes: one for bookmark notifications and one for new data notifications; pre-check each based on the user's current preference from the database; if the database read fails, default both to unchecked and display an error message
- [~] 17.4 Render a "Revoke Access" button that clears the authentication cookie, destroys the session, and redirects to index.php; include a visible link to the Google account permissions page
- [~] 17.5 Create api/users.php that handles GET (return current user preferences) and PUT (update notify_bookmarks and notify_new_data columns); verify JWT and CSRF token on PUT; use parameterized PDO queries
- [~] 17.6 Create assets/js/profile.js that submits the preferences form via fetch() to api/users.php with the CSRF token; on success, display a success message; on failure, display an error message
- [~] 17.7 Write Jest unit tests for preference gating logic
- [~] 17.8 Write property-based test for Property 14 (Notification Preference Gating): for any user with a given preference setting, an email of the corresponding type is sent if and only if the preference is enabled

**PBT:** Property 14 — Notification Preference Gating
**Validates: Requirements 12.3, 12.6**

---

## Task 18: Admin Panel — admin.php, api/admin.php, api/cache.php, assets/js/admin.js

**Requirements:** 11.1, 11.2, 11.3, 11.4, 11.5, 11.6, 11.7, 11.8, 11.9, 13.6, 13.7, 14.3, 14.4, 14.7, 14.8

Implement the admin panel page, admin API, cache refresh API, and client-side admin logic.

- [~] 18.1 Create admin.php that calls session_start() and require_once '.env.php' as the first executable statements, then calls requireAdmin(); set the browser tab title to "Admin — CivicLens"
- [~] 18.2 Render a Users table showing each user's name, email, role, last login timestamp, and an active/inactive toggle; display an empty-state message when no users exist
- [~] 18.3 Render a Data Sources table showing each source's label, CKAN slug, active/inactive toggle, last-fetched timestamp, last cache status (ok/failed/never), a "Force Refresh" button, and a Remove button; display an empty-state message when no sources exist
- [~] 18.4 Render an "Add Data Source" form with label and slug fields and a submit button
- [~] 18.5 Create api/admin.php that handles GET (list users and data sources), POST (add data source), PUT (toggle user active status or data source active status), and DELETE (remove data source); verify JWT (admin role) and CSRF token on POST/PUT/DELETE; use parameterized PDO queries
- [~] 18.6 Create api/cache.php that handles POST requests to force-refresh the cache for a given slug; verify JWT (admin role) and CSRF token; call the proxy fetch logic and update last_fetched and last_status
- [~] 18.7 Create assets/js/admin.js with table rendering, add-source form submission, remove confirmation dialog, active/inactive toggle, and force-refresh button logic
- [~] 18.8 When the Remove button is clicked, display a confirmation dialog showing the source label and slug; on confirm, send DELETE to api/admin.php; on cancel, close the dialog and take no action
- [~] 18.9 When "Force Refresh" is clicked, send POST to api/cache.php and display a success or error message


---

## Task 19: EmailJS Notifications — assets/js/notifications.js

**Requirements:** 12.1, 12.2, 12.3, 12.4, 12.5, 12.6, 12.7

Implement the EmailJS initialization and send wrappers.

- [~] 19.1 Create assets/js/notifications.js that initializes the EmailJS SDK using the EMAILJS_PUBLIC_KEY injected by PHP when the page loads, making the service ready before any user action triggers a notification
- [~] 19.2 Implement sendEmail(templateId, params) that calls emailjs.send() with the configured service ID and template ID, and returns a Promise
- [~] 19.3 Implement sendBookmarkNotification(user, record) that calls sendEmail with the bookmark template and the user email, agency name, amount, and fiscal year; only sends if the user's notify_bookmarks preference is enabled
- [~] 19.4 Implement sendShareNotification(recipientEmail, url, agency, fiscalYear) that calls sendEmail with the share template
- [~] 19.5 Implement sendNewDataNotification(user, datasetLabel, cachedAt) that calls sendEmail with the new data template; only sends if the user's notify_new_data preference is enabled
- [~] 19.6 When any emailjs.send() call fails, surface an error message to the user in the relevant UI context without crashing the application
- [~] 19.7 Write Jest unit tests: preference gating (email not sent when disabled), EmailJS initialization called on page load

---

## Task 20: UI and CSS — assets/css/style.css and assets/js/ui.js

**Requirements:** 14.1, 14.2, 14.3, 14.4, 14.5, 14.6, 14.7, 14.8, 14.9, 14.10, 14.11, 14.12

Implement the global stylesheet and shared UI utilities.

- [~] 20.1 Create assets/css/style.css with all CSS custom properties in :root: --navy: #1F3864, --blue: #2E74B5, --light-bg: #F5F5F5, --white: #FFFFFF, --warn: #FFF2CC, --error-bg: #FCE4D6, --success-bg: #E2EFDA, --text: #1a1a1a, --text-muted: #6b7280
- [~] 20.2 Load the Inter font family from Google Fonts at weights 400, 500, 600, and 700; set the base font size to 16px
- [~] 20.3 Style the sticky navbar: white background, 2px navy bottom border, height 64px
- [~] 20.4 Style the footer: navy background, white text, logo-horizontal-white.png at height 30px
- [~] 20.5 Style KPI cards: white background, box-shadow 0 2px 8px rgba(0,0,0,0.08), border-radius 8px, padding 1.5rem
- [~] 20.6 Style the data table: alternating row colors (white and #F8FAFF), hover highlight #E8F0FE, sticky header row
- [~] 20.7 Style primary buttons (solid navy background, white text), secondary buttons (outlined navy border), and destructive buttons (solid #C00000 background, white text)
- [~] 20.8 Implement animated skeleton loader CSS for use on Dashboard and Bookmarks pages
- [~] 20.9 Implement responsive styles: below 768px, hide navbar links and show hamburger button; collapse sidebar and show toggle button
- [~] 20.10 Create assets/js/ui.js with: skeleton loader show/hide functions, navbar hamburger toggle, sidebar toggle, and confirmation dialog show/confirm/cancel functions
- [~] 20.11 Ensure the confirmation dialog is used for all destructive actions (delete bookmark, remove data source) and calls the appropriate callback on confirm or cancels on dismiss

---

## Task 21: 404 Error Page — 404.php

**Requirements:** 15.7, 15.8

Implement the custom 404 error page.

- [~] 21.1 Create 404.php that calls session_start() and require_once '.env.php' as the first executable statements
- [~] 21.2 Set the HTTP response code to 404
- [~] 21.3 Render the logo-icon.png at 64px wide centered horizontally on the page
- [~] 21.4 Display a not-found message and a link to index.php
- [~] 21.5 Render the sticky navbar and footer consistent with other pages

---

## Task 22: JavaScript Peso Formatting — formatPeso in helpers

**Requirements:** 5.6, 14.10

Implement the client-side formatPeso utility and its property-based test.

- [~] 22.1 Implement formatPeso(amount) in a shared JavaScript helpers module (or inline in dashboard.js/search.js) that formats a non-negative number as Philippine Peso currency: starts with the peso sign, uses comma thousands separators, and ends with exactly two decimal digits
- [~] 22.2 Write Jest unit tests: formatPeso(0) returns the peso sign followed by 0.00, formatPeso(1234567.89) returns the correct formatted string
- [~] 22.3 Write property-based test for Property 8 (Peso Currency Formatting): for any non-negative float, the formatted output starts with the peso sign, matches the pattern for comma-separated digits, and ends with exactly two decimal digits

**PBT:** Property 8 — Peso Currency Formatting
**Validates: Requirements 5.6**

---

## Task 23: Share Card View Count — Property 15

**Requirements:** 9.9

Implement and verify the share card view count increment behavior.

- [~] 23.1 Ensure share.php increments the view_count column for the matching shared_cards row on every page load using a parameterized UPDATE query
- [~] 23.2 Write an integration test: create a shared card, load share.php N times, verify view_count equals N
- [~] 23.3 Write property-based test for Property 15 (Share Card View Count Monotonicity): for any valid shared card loaded N times, the view_count equals its initial value plus N

**PBT:** Property 15 — Share Card View Count Monotonicity
**Validates: Requirements 9.9**


---

## Task 24: Integration Tests

**Requirements:** All

Implement integration tests for end-to-end flows that require multiple components working together.

- [~] 24.1 Write an OAuth flow integration test: mock Google token and userinfo endpoints; verify full login flow produces a valid JWT cookie and redirects to dashboard.php
- [~] 24.2 Write proxy cache behavior integration tests: verify X-Cache: HIT response when cache is fresh, X-Cache: MISS when cache is absent, and X-Cache: STALE when upstream fails but stale cache exists
- [~] 24.3 Write bookmark rate limit integration test: insert 29 bookmarks for a user, verify the 30th succeeds; insert one more, verify the 31st returns HTTP 429
- [~] 24.4 Write admin panel access control integration tests: verify non-admin user is redirected to dashboard.php, verify admin user can access admin.php
- [~] 24.5 Write share card view count integration test: load share.php twice for the same id and verify view_count incremented by 2
- [~] 24.6 Write EmailJS notification gating integration test: mock emailjs.send; verify it is called when the preference is enabled and not called when the preference is disabled

---

## Task 25: Smoke Tests

**Requirements:** 13.8, 13.9, 15.6, 15.7, 15.8

Implement smoke tests to verify critical security and routing behaviors.

- [~] 25.1 Write a smoke test verifying that .env.php is not accessible via HTTP (returns HTTP 403)
- [~] 25.2 Write a smoke test verifying that the /cache/ directory is not accessible via HTTP (returns HTTP 403 or 404)
- [~] 25.3 Write a smoke test verifying that 404.php is served for non-existent routes with HTTP 404 status
- [~] 25.4 Write a smoke test verifying that all five priority CKAN slugs are registered in the data_sources table on fresh install

---

## Property-Based Test Summary

The following table lists all property-based tests required by this spec, their implementing task, and the requirements they validate.

| Property | Description | Task | Validates |
|---|---|---|---|
| Property 1 | OAuth State Validation | 8.9 | Req 1.2, 1.3 |
| Property 2 | JWT Accept/Reject Invariant | 2.5 | Req 2.1, 2.3, 2.7 |
| Property 3 | Data Merge Completeness | 12.14 | Req 4.3, 4.4 |
| Property 4 | KPI Aggregation Correctness | 12.15 | Req 4.5 |
| Property 5 | Filter Correctness | 12.16 | Req 4.9, 8.4 |
| Property 6 | Search Filter Correctness | 12.17 | Req 4.10, 8.3 |
| Property 7 | Chart Instance Uniqueness | 13.9 | Req 5.4 |
| Property 8 | Peso Currency Formatting | 22.3 | Req 5.6 |
| Property 9 | Cache Freshness Determination | 10.10 | Req 6.3, 6.4 |
| Property 10 | Bookmark Rate Limit Enforcement | 15.16 | Req 7.3, 13.11 |
| Property 11 | Annotation HTML Sanitization | 5.5 | Req 7.12, 13.4 |
| Property 12 | HTML Output Escaping | 5.6 | Req 13.3 |
| Property 13 | CSRF Token Enforcement | 3.4 | Req 13.6, 13.7 |
| Property 14 | Notification Preference Gating | 17.8 | Req 12.3, 12.6 |
| Property 15 | Share Card View Count Monotonicity | 23.3 | Req 9.9 |

