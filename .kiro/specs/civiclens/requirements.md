# Requirements Document

## Introduction

CivicLens is a full-stack web application that promotes local government budget transparency in the Philippines. It fetches budget and spending data from the data.gov.ph CKAN API, presents it through an interactive dashboard with charts and filters, and enables registered users to bookmark items, write annotations, and share budget summaries. Authentication is handled via Google OAuth 2.0 with JWT session management. Email notifications are delivered through EmailJS. The system is built with PHP server-side rendering, vanilla CSS/JavaScript, Chart.js, PapaParse, and a MySQL database accessed via PDO.

---

## Glossary

- **System**: The CivicLens web application as a whole.
- **Dashboard**: The main authenticated page displaying budget KPI cards, charts, and a data table.
- **Proxy**: The `api/proxy.php` endpoint that fetches, caches, and serves CKAN/CSV data to the browser.
- **Cache**: Server-side JSON files stored in `/cache/` representing previously fetched CKAN dataset records.
- **CKAN API**: The open data API at `data.gov.ph` that exposes Philippine government budget datasets.
- **JWT**: JSON Web Token used to authenticate users across PHP sessions and API requests.
- **User**: An authenticated person who has signed in via Google OAuth 2.0.
- **Admin**: A User with `role = 'admin'` in the database, who has access to the admin panel.
- **Bookmark**: A saved budget record associated with a User, optionally annotated.
- **Shared Card**: A publicly accessible summary of a single budget record, identified by a unique ID.
- **Data Source**: A CKAN package slug registered in the `data_sources` table and used by the Proxy.
- **KPI Card**: A summary metric tile on the Dashboard (e.g., Total Appropriation).
- **Slug**: A URL-safe identifier for a CKAN dataset package (e.g., `national-expenditure-program`).
- **Stale Cache**: A cached file older than 6 hours that is returned when a fresh upstream fetch fails.
- **EmailJS**: A client-side email delivery SDK initialized with server-provided credentials.
- **CSRF Token**: A per-session random token used to validate HTML form and API POST/PUT/DELETE requests.
- **Skeleton Loader**: An animated placeholder UI shown while data is being fetched.
- **Expenditure Class**: A budget classification field (e.g., PS, MOOE, CO) present in CKAN records.

---

## Requirements

### Requirement 1: User Authentication via Google OAuth 2.0

**User Story:** As a visitor, I want to sign in with my Google account, so that I can access the protected features of CivicLens without creating a separate password.

#### Acceptance Criteria

1. WHEN a visitor navigates to `login.php` with no `code` query parameter, THE System SHALL redirect the visitor to the Google OAuth 2.0 consent screen with scopes `openid email profile` and a CSRF `state` parameter stored in the PHP session.
2. WHEN Google redirects back to `login.php` with a `code` parameter, THE System SHALL verify the `state` parameter matches the value stored in the PHP session before proceeding.
3. WHEN the `state` parameter does not match the session value, THE System SHALL reject the login attempt and display an error message indicating a security mismatch, along with a "Try again" link to `login.php`.
4. WHEN the `state` parameter is valid, THE System SHALL exchange the `code` for an access token by POSTing to `https://oauth2.googleapis.com/token`.
5. WHEN the token exchange fails (non-200 response or missing `access_token`), THE System SHALL display an error message and a "Try again" link to `login.php` without creating a session.
6. WHEN the token exchange succeeds, THE System SHALL fetch the user profile from `https://www.googleapis.com/oauth2/v2/userinfo`.
7. IF the userinfo response returns no `id` field or the fetch fails, THEN THE System SHALL display an error message and a "Try again" link to `login.php` without creating a session.
8. WHEN a valid user profile is received, THE System SHALL insert a new row into the `users` table or update the existing row matching `google_id`, and set `last_login` to the current timestamp.
9. IF the database upsert operation fails, THEN THE System SHALL display an error message and a "Try again" link to `login.php` without creating a session or setting a cookie.
10. WHEN the user row is created or updated, THE System SHALL sign a JWT with payload `{ id, email, role, iat, exp: now + 604800 }` using `JWT_SECRET` and the HS256 algorithm.
11. WHEN the JWT is signed, THE System SHALL store it in an `httpOnly`, `SameSite=Strict`, `path=/` cookie named `civiclens_token`, using the `Secure` flag when the connection is HTTPS.
12. WHEN the cookie is set, THE System SHALL redirect the User to `dashboard.php`.
13. WHEN Google returns an `error` query parameter on the callback, THE System SHALL display an error message and a "Try again" link to `login.php` instead of crashing.
14. WHEN Google returns `error=access_denied` on the callback, THE System SHALL display an "Account unavailable" message and a "Try again" link to `login.php`.

---

### Requirement 2: Session Management and Route Protection

**User Story:** As a registered user, I want my session to persist across page loads, so that I do not have to sign in again on every visit within the same week.

#### Acceptance Criteria

1. WHEN a protected page is requested, THE System SHALL read the `civiclens_token` cookie, verify its signature using `JWT_SECRET`, and populate the current session with the user's `id`, `name`, `email`, `avatar`, and `role` from the token payload.
2. WHEN the `civiclens_token` cookie is absent, THE System SHALL redirect the browser to `index.php` immediately.
3. WHEN the `civiclens_token` cookie is present but expired or has an invalid signature, THE System SHALL delete the cookie by setting it to an expired value and redirect the browser to `index.php`.
4. WHEN an admin-only page is requested, THE System SHALL first verify the user is authenticated (per criteria 1–3) and then verify that the authenticated user's role equals `'admin'`.
5. WHEN the authenticated user's role is not `'admin'` on an admin-only page, THE System SHALL redirect to `dashboard.php` and display a message on that page indicating the user does not have permission to access the requested resource.
6. WHEN a JWT is issued at login, THE System SHALL set its expiry to 7 days (604800 seconds) from the time of issuance, so that a user who signs in remains authenticated for up to 7 days without re-authenticating.
7. THE System SHALL expose a `verifyJWT()` function for use in API endpoints that returns the decoded user payload on success and `false` on any failure (missing, expired, or invalid token).
8. WHEN `verifyJWT()` returns `false` in any API endpoint, THE System SHALL return HTTP 401 with a JSON error body and stop processing the request.
9. WHEN a User navigates to `logout.php`, THE System SHALL set the `civiclens_token` cookie to an expired value, destroy the PHP session, and redirect to `index.php`.

---

### Requirement 3: Landing Page

**User Story:** As a visitor, I want to see a clear landing page explaining CivicLens, so that I understand the purpose of the application before signing in.

#### Acceptance Criteria

1. THE System SHALL render `index.php` without requiring authentication.
2. THE System SHALL display a hero section containing the `logo-icon.png` image at 80px wide centered above the headline, the CivicLens name, a single-line tagline, and a description of no more than 50 words.
3. THE System SHALL display a "Sign in with Google" button on `index.php` that links to `login.php`.
4. THE System SHALL display an explainer section containing at least one visible paragraph about the Department of Budget and Management (DBM) of no more than 75 words, and at least one visible paragraph about the data.gov.ph open data portal of no more than 75 words.
5. THE System SHALL set the browser tab title to `CivicLens` on `index.php`.

---

### Requirement 4: Dashboard — Data Loading and Display

**User Story:** As a registered user, I want to view Philippine government budget data on a dashboard, so that I can explore spending patterns across agencies and fiscal years.

#### Acceptance Criteria

1. WHEN an unauthenticated visitor requests `dashboard.php`, THE System SHALL redirect them to `index.php`.
2. WHEN `dashboard.php` loads in the browser, THE System SHALL immediately display a loading spinner and begin fetching data from the proxy for each of the five priority slugs: `national-expenditure-program`, `general-appropriations-act`, `budget-execution-documents`, `saob`, and `allotment-release-orders`.
3. WHEN all five fetch calls have settled (succeeded or failed), THE System SHALL merge all successfully returned records into `window.civicData` and hide the loading spinner.
4. WHEN one or more fetch calls fail while others succeed, THE System SHALL merge the successful records into `window.civicData`, hide the spinner, and display an error banner identifying which slugs failed to load.
5. WHEN `window.civicData` is populated, THE System SHALL render four KPI cards: Total Appropriation, Total Obligations, Disbursements, and Unobligated Balance, each computed by summing the corresponding numeric field across all records in `window.civicData`.
6. WHEN the proxy response for any slug includes a stale-data indicator, THE System SHALL display a yellow banner showing the cached date of the stale data.
7. WHEN all five fetch calls fail and `window.civicData` is empty, THE System SHALL display an error banner and render no KPI cards, charts, or table rows.
8. THE System SHALL render a sidebar containing filter controls for Sector, Fiscal Year, Agency, and Expenditure Class, each defaulting to an "All" state on page load.
9. WHEN a sidebar filter value changes, THE System SHALL filter `window.civicData` and re-render the KPI cards, charts, and table within 300ms, without reloading the page.
10. WHEN the search input value changes, THE System SHALL filter `window.civicData` and re-render the data table only within 300ms, without affecting the charts or KPI cards.
11. THE System SHALL render a paginated HTML table with 25 rows per page, with columns that can be sorted ascending or descending by clicking the column header, alternating row background colors, and a header row that remains visible when the table body is scrolled.
12. WHEN the viewport width is below 768px, THE System SHALL collapse the sidebar and show a toggle button; WHEN the toggle button is clicked, THE System SHALL show or hide the sidebar.

---

### Requirement 5: Dashboard — Charts

**User Story:** As a registered user, I want to see visual charts of budget data, so that I can quickly identify spending patterns and agency comparisons.

#### Acceptance Criteria

1. THE System SHALL render a bar chart showing budget allocation for the top 10 agencies ranked by total budget allocation descending.
2. THE System SHALL render a line chart showing Obligations vs Disbursements plotted over fiscal quarters.
3. THE System SHALL render a stacked bar chart showing PS, MOOE, and CO expenditure broken down per agency.
4. THE System SHALL maintain exactly one active chart instance per chart area; WHEN a chart is re-rendered, THE System SHALL destroy the existing instance before creating the new one, and SHALL NOT attempt to destroy an instance that does not yet exist.
5. THE System SHALL use the application's primary navy color and accent blue color consistently across all chart datasets.
6. THE System SHALL display all monetary values in charts formatted as Philippine Peso currency with thousands separators and two decimal places.
7. WHEN the data available for a chart is empty or unavailable, THE System SHALL display a visible "No data available" message in place of the chart canvas.

---

### Requirement 6: Data Proxy and Caching

**User Story:** As a registered user, I want budget data to load reliably and quickly, so that I am not blocked by CORS errors or slow upstream API responses.

#### Acceptance Criteria

1. WHEN the proxy endpoint receives a request with a `?source=slug` parameter, THE System SHALL verify the request carries a valid authentication token before processing.
2. WHEN the authentication token is invalid or missing, THE Proxy SHALL return HTTP 401 with a JSON error body.
3. WHEN a valid authenticated request is received, THE Proxy SHALL check whether a cache file for the requested slug exists and was last written within the past 6 hours.
4. WHEN a fresh cache file exists, THE Proxy SHALL return its contents with the response header `X-Cache: HIT`.
5. WHEN no fresh cache file exists, THE Proxy SHALL fetch the dataset metadata for the requested slug from the CKAN API and extract the URL of the first CSV resource listed.
6. IF the dataset metadata contains no CSV resource URL, THEN THE Proxy SHALL return HTTP 503 with a JSON error body indicating no data source is available for the requested slug.
7. WHEN a CSV resource URL is obtained, THE Proxy SHALL fetch the CSV file server-side, parse it into structured records, write the records as JSON to the cache file for the slug, and record the fetch result in the cache log.
8. WHEN the CSV is fetched and parsed successfully, THE Proxy SHALL return the structured records with the response header `X-Cache: MISS`.
9. IF the upstream fetch fails and a stale cache file exists, THEN THE Proxy SHALL return the stale cache contents with header `X-Cache: STALE` and a response body field indicating the data is stale and including the timestamp when the cache was last written.
10. IF the upstream fetch fails and no cache file exists at all, THEN THE Proxy SHALL return HTTP 503 with a JSON error body.

---

### Requirement 7: Bookmarks

**User Story:** As a registered user, I want to bookmark budget records and add annotations, so that I can save items of interest for later review.

#### Acceptance Criteria

1. WHEN a User clicks the Bookmark button on a dashboard or search result row, THE System SHALL send the record data to the bookmarks API with a valid authentication token and CSRF token.
2. WHEN the bookmark is saved successfully and the User's bookmark notification preference is enabled, THE System SHALL send a bookmark confirmation email to the User's registered email address containing the agency name, amount, and fiscal year of the bookmarked record.
3. WHEN a User attempts to create a bookmark and has already created 30 or more bookmarks within the preceding 60 minutes, THE System SHALL reject the request with HTTP 429 and display an error message to the User indicating the rate limit has been reached.
4. THE System SHALL protect `bookmarks.php` with authentication and redirect unauthenticated visitors to `index.php`.
5. WHILE `bookmarks.php` is loading the User's bookmarks from the database, THE System SHALL display skeleton loader placeholders in place of the bookmark cards; WHEN loading completes, THE System SHALL replace the skeletons with the actual bookmark cards.
6. THE System SHALL display each bookmark as a card showing the agency name, amount formatted as Philippine Peso currency, fiscal year, and annotation text (or a placeholder if no annotation has been set).
7. WHEN a User edits an annotation inline and submits the change, THE System SHALL send the updated annotation text to the bookmarks API with a valid authentication token and CSRF token, and update the displayed annotation on success.
8. WHEN the annotation update request fails, THE System SHALL display an error message and restore the previous annotation text in the UI.
9. WHEN a User clicks the Delete button on a bookmark card, THE System SHALL display a confirmation dialog; WHEN the User confirms, THE System SHALL send a delete request to the bookmarks API with a valid authentication token and CSRF token and remove the card from the UI on success.
10. WHEN the User cancels the confirmation dialog, THE System SHALL take no action and leave the bookmark card unchanged.
11. WHEN no bookmarks exist for the User, THE System SHALL display an empty-state message.
12. THE Bookmarks API SHALL sanitize annotation text by stripping HTML tags before inserting or updating it in the database, and SHALL use parameterized queries for all database operations.

---

### Requirement 8: Search

**User Story:** As a registered user, I want to search and filter budget records in real time, so that I can quickly find specific agencies, programs, or fiscal years.

#### Acceptance Criteria

1. WHEN an unauthenticated visitor requests `search.php`, THE System SHALL redirect them to `index.php`.
2. WHEN `search.php` loads, THE System SHALL display a loading spinner and fetch data from the proxy using the same five priority slugs as the dashboard; WHEN all fetch calls have settled, THE System SHALL hide the spinner and populate `window.civicData`.
3. WHEN the search input value changes, THE System SHALL filter `window.civicData` within 300ms and display only records whose agency name, program name, or fiscal year contains the search term (case-insensitive); the filter SHALL apply to the currently active filter chip selections.
4. THE System SHALL display filter chips for Year, Agency, and Sector; each chip SHALL act as a toggle; WHEN a chip is active, THE System SHALL restrict results to records matching that chip's value; WHEN multiple chips are active across different dimensions, THE System SHALL apply all active filters as AND conditions.
5. WHEN no records match the combined search input and active filter chips, THE System SHALL display an empty-state message.
6. EACH result card SHALL display the agency name, program name, fiscal year, amount formatted as Philippine Peso currency, and expenditure class, and SHALL include a Bookmark button and a Share button.
7. WHEN the proxy fetch fails on page load, THE System SHALL display an error banner and show no result cards.

---

### Requirement 9: Share Cards

**User Story:** As a registered user, I want to generate a shareable link for a budget record, so that I can send it to others who do not have a CivicLens account.

#### Acceptance Criteria

1. WHEN a User clicks the Share button on a dashboard row or search result card, THE System SHALL open a modal displaying the agency name, program name, fiscal year, amount, and expenditure class of the selected record, along with a "Create Link" button.
2. WHEN the User clicks "Create Link", THE System SHALL send the record data to the share API with a valid authentication token and CSRF token.
3. WHEN the share record is created successfully, THE System SHALL display the shareable URL in the modal with a "Copy Link" button.
4. WHEN the share creation request fails, THE System SHALL display an error message within the modal and keep the "Create Link" button available for retry.
5. WHEN the User clicks "Copy Link", THE System SHALL copy the shareable URL to the clipboard and display a brief confirmation to the User.
6. WHEN the User enters a recipient email address in the modal and submits it, THE System SHALL send a share notification email containing the shareable URL, agency name, and fiscal year to the entered address.
7. WHEN the share email send fails, THE System SHALL display an error message within the modal; the shareable URL SHALL remain visible and copyable.
8. THE `share.php` page SHALL be publicly accessible without authentication.
9. WHEN `share.php` is loaded with a valid `?id=` parameter, THE System SHALL increment the view count for that shared card and render a card displaying the agency name, program name, fiscal year, amount formatted as Philippine Peso currency, and expenditure class.
10. THE `share.php` card SHALL display the `logo-icon.png` image at 40px wide in the top left of the card.
11. THE `share.php` page SHALL include a "Copy Link" button that copies the current page URL to the clipboard.
12. WHEN the `?id=` parameter is missing or does not match any record in the shared cards store, THE System SHALL display a not-found message with a link to `index.php`.

---

### Requirement 10: User Profile and Notification Preferences

**User Story:** As a registered user, I want to manage my profile and notification preferences, so that I can control which email alerts I receive.

#### Acceptance Criteria

1. WHEN an unauthenticated visitor requests `profile.php`, THE System SHALL redirect them to `index.php`.
2. THE System SHALL display the User's Google avatar image, full name, email address, and account creation date on `profile.php`.
3. THE System SHALL display two checkboxes on `profile.php`: one labeled for bookmark notifications and one labeled for new data notifications; each SHALL be pre-checked or unchecked based on the User's current preference stored in the database; IF the database read fails, THEN both checkboxes SHALL default to unchecked and an error message SHALL be displayed.
4. WHEN the User submits the preferences form, THE System SHALL send the updated checkbox values to the user API with a valid authentication token and CSRF token, and update the corresponding preference columns in the database; WHEN the update succeeds, THE System SHALL display a success message; WHEN the update fails, THE System SHALL display an error message and leave the checkboxes in their submitted state.
5. THE System SHALL display a "Revoke Access" button; WHEN clicked, THE System SHALL terminate the User's session (clearing the authentication cookie and destroying the session) and redirect to `index.php`; the button SHALL also include a visible link to the Google account permissions page where the User can revoke CivicLens's access.
6. WHEN the proxy returns a cache-miss response for a newly fetched dataset and the User's new-data notification preference is enabled, THE System SHALL send a new data alert email to the User's registered email address containing the dataset label and the timestamp of the new cache.

---

### Requirement 11: Admin Panel

**User Story:** As an admin, I want to manage users and data sources from a dedicated panel, so that I can control who has access and which datasets are displayed.

#### Acceptance Criteria

1. WHEN an unauthenticated visitor requests `admin.php`, THE System SHALL redirect them to `index.php`.
2. WHEN an authenticated non-admin user requests `admin.php`, THE System SHALL redirect them to `dashboard.php` and display a message on that page indicating the user does not have permission to access the admin panel.
3. THE System SHALL display a Users table on `admin.php` showing each user's name, email address, role, last login timestamp, and an active/inactive toggle.
4. THE System SHALL display a Data Sources table showing each source's label, CKAN slug, active/inactive toggle, last-fetched timestamp, and last cache status (one of: `ok`, `failed`, or `never`).
5. THE System SHALL display an "Add Data Source" form with a text field for the label, a text field for the CKAN package slug, and a submit button; WHEN submitted, THE System SHALL send the new source data to the admin API with a valid authentication token and CSRF token.
6. WHEN the Admin clicks the Remove button on a data source row, THE System SHALL display a confirmation dialog showing the source label and slug; WHEN the Admin confirms, THE System SHALL delete the source; WHEN the Admin cancels, THE System SHALL close the dialog and take no action.
7. WHEN the Admin clicks the "Force Refresh" button on a data source row, THE System SHALL send a re-cache request to the cache API for that slug and display a success or error message upon completion.
8. WHEN no users exist in the Users table, THE System SHALL display an empty-state message in the Users table.
9. WHEN no data sources exist in the Data Sources table, THE System SHALL display an empty-state message in the Data Sources table.

---

### Requirement 12: EmailJS Notifications

**User Story:** As a registered user, I want to receive email notifications for bookmarks, shared links, and new data, so that I stay informed about activity relevant to me.

#### Acceptance Criteria

1. WHEN the page loads, THE System SHALL initialize the email notification service using the public key provided by the server, making the service ready to send emails before any user action triggers a notification.
2. WHEN a bookmark confirmation notification is triggered, THE System SHALL send an email to the User's registered address containing the agency name, amount, and fiscal year of the bookmarked record.
3. WHEN a bookmark confirmation notification is triggered and the User's bookmark notification preference is disabled or not set, THE System SHALL NOT send the email.
4. WHEN a share link notification is triggered with a recipient email address, THE System SHALL send an email to that address containing the shareable URL, agency name, and fiscal year.
5. WHEN a new data alert notification is triggered, THE System SHALL send an email to the User's registered address containing the dataset label and the timestamp when the new data was cached.
6. WHEN a new data alert notification is triggered and the User's new-data notification preference is disabled or not set, THE System SHALL NOT send the email.
7. WHEN any email send attempt fails, THE System SHALL surface an error message to the User in the relevant UI context (modal or page) without crashing the application.

---

### Requirement 13: Security

**User Story:** As a system operator, I want all data inputs and API calls to be secured, so that the application is protected against injection, CSRF, and unauthorized access.

#### Acceptance Criteria

1. THE System SHALL use parameterized database queries for all SQL operations and SHALL NOT construct SQL strings by concatenating user-supplied input.
2. IF a database operation fails, THEN THE System SHALL return HTTP 500 with a JSON error body that does not include SQL error details, query text, or credential information.
3. THE System SHALL escape all user-supplied values using `htmlspecialchars` with `ENT_QUOTES` and `UTF-8` encoding before rendering them in any HTML output.
4. THE System SHALL strip HTML tags from annotation text before inserting or updating it in the database.
5. THE System SHALL generate a per-session CSRF token on session start and expose it for inclusion in HTML forms and API request headers.
6. THE System SHALL include the CSRF token in all HTML forms as a hidden field and validate the `X-CSRF-Token` request header on every POST, PUT, and DELETE API request before processing the request body.
7. IF the CSRF token is absent or does not match the session token on a POST, PUT, or DELETE request, THEN THE System SHALL return HTTP 403 with a JSON error body and SHALL NOT process the request body.
8. THE System SHALL never include the contents of the environment configuration file in any HTTP response body, response header, or error output.
9. THE `/cache/` directory SHALL be configured to deny direct HTTP access, returning a non-200 response for any direct browser request to a file in that directory.
10. IF `verifyJWT()` returns false in an API endpoint, THEN THE System SHALL return HTTP 401 with a JSON body containing an `error` field and SHALL NOT process the request further.
11. IF a User has created 30 or more bookmarks within the preceding 60-minute rolling window (measured from the time of the current request), THEN THE Bookmarks API SHALL return HTTP 429 with a JSON body containing an `error` field.

---

### Requirement 14: UI, Styling, and Accessibility

**User Story:** As a user, I want a clean, consistent, and accessible interface, so that I can navigate and use CivicLens comfortably on any device.

#### Acceptance Criteria

1. THE System SHALL define all color values as CSS custom properties in `:root` within `style.css`, using the exact values: `--navy: #1F3864`, `--blue: #2E74B5`, `--light-bg: #F5F5F5`, `--white: #FFFFFF`, `--warn: #FFF2CC`, `--error-bg: #FCE4D6`, `--success-bg: #E2EFDA`, `--text: #1a1a1a`, `--text-muted: #6b7280`.
2. THE System SHALL use the Inter font family loaded from Google Fonts at weights 400, 500, 600, and 700, with a base font size of 16px.
3. THE System SHALL render a sticky navbar with a white background, a 2px navy bottom border, and a height of 64px on every page.
4. THE System SHALL render a footer with a navy background, white text, and the `logo-horizontal-white.png` logo at height 30px on every page, displaying the text "ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan".
5. WHILE data is being fetched on the Dashboard and Bookmarks pages, THE System SHALL display animated skeleton loader placeholders; WHEN fetching completes, THE System SHALL replace the skeletons with the actual content.
6. WHEN a User initiates a delete or other destructive action, THE System SHALL display a confirmation dialog; WHEN the User confirms, THE System SHALL proceed with the action; WHEN the User cancels, THE System SHALL abort the action and close the dialog.
7. IF no records are present on the Bookmarks page, Search page, or Admin panel tables, THEN THE System SHALL display a visible empty-state message in place of the empty list or table.
8. THE System SHALL set the browser tab title to `{PageName} — CivicLens` on every page except the landing page, which uses `CivicLens`.
9. WHEN the viewport width is below 768px, THE System SHALL hide the navbar links and show a hamburger button; WHEN the hamburger button is clicked, THE System SHALL toggle the visibility of the navbar links.
10. THE System SHALL render KPI cards with a white background, `box-shadow: 0 2px 8px rgba(0,0,0,0.08)`, `border-radius: 8px`, and `padding: 1.5rem`.
11. THE System SHALL render the data table with alternating row background colors (white and `#F8FAFF`), a hover highlight of `#E8F0FE`, and a header row that remains visible when the table body is scrolled.
12. THE System SHALL render primary buttons with a solid navy background and white text, secondary buttons with an outlined navy border, and destructive buttons with a solid `#C00000` background and white text.

---

### Requirement 15: Data Integrity and Folder Structure

**User Story:** As a developer, I want the project to follow a defined folder structure and environment configuration pattern, so that the codebase is maintainable and credentials are never exposed.

#### Acceptance Criteria

1. THE System SHALL organize files according to the defined folder structure with directories `/assets/css/` (stylesheets only), `/assets/js/` (scripts only), `/assets/img/` (images only), `/includes/` (shared PHP includes only), `/api/` (API endpoint files only), and `/cache/` (cached JSON files only).
2. THE System SHALL store all environment constants in `.env.php` with empty string values (`""`), and every PHP file that requires a constant SHALL use `require_once '.env.php'` or `require_once '../.env.php'` depending on directory depth; no constant value SHALL be hardcoded in any other file.
3. THE System SHALL include a `.gitignore` file that excludes `.env.php`, `/cache/*.json`, and `/logs/`.
4. THE System SHALL include a `/cache/.gitkeep` file so the cache directory is tracked by Git while its JSON contents are ignored.
5. EVERY PHP page SHALL call `session_start()` and `require_once` for `.env.php` as the first executable statements, before any output is sent to the browser.
6. THE System SHALL configure `.htaccess` to deny direct HTTP access to `.env.php`, returning HTTP 403 for any direct request to that file.
7. THE System SHALL include a `404.php` page that returns HTTP 404, displays a not-found message, renders the `logo-icon.png` image at 64px wide centered horizontally on the page, and includes a link to `index.php`.
8. THE System SHALL configure `.htaccess` to route requests for non-existent files and directories to `404.php` with an HTTP 404 response code.
