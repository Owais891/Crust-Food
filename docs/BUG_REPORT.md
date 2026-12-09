# CRUST FOOD Defect Report

## Summary

Eight quality/security defects were recorded: six were corrected and retested to the extent noted below; two remain open. Severity refers to the risk before correction. Production readiness is limited by the open password-recovery and host-configuration risks.

| ID | Defect | Module | Severity | Priority | Status |
|---|---|---|---|---|---|
| DEF-01 | Unvalidated post-authentication redirect target | Admin/customer login and registration | Medium | High | Fixed |
| DEF-02 | Missing CSRF token accepted when both token values are empty | Shared request protection and cart API | High | Critical | Fixed |
| DEF-03 | Expense receipts served from a public uploads URL | Admin expenses/uploads | High | High | Fixed |
| DEF-04 | Upload type determined from extension only | Shared upload helper | Medium | High | Fixed |
| DEF-05 | Raw PDO connection diagnostics returned to visitors | Database bootstrap | Medium | Medium | Fixed |
| DEF-06 | Session strict mode and HTTPS Secure cookie flag absent | Shared session bootstrap | Medium | Medium | Fixed |
| DEF-07 | Password-reset URL disclosed to the requester | Admin password recovery | High when network-accessible | High | Open |
| DEF-08 | Canonical application URL built from request `Host` header | Application configuration | Medium when network-accessible | Medium | Open |

## Defect details

### DEF-01 — Unvalidated post-authentication redirect target

- **Affected module:** `auth/login.php`, `customer/login.php`, `customer/register.php`
- **Description:** A caller-controlled `redirect` query parameter was passed directly to the redirect helper after successful authentication/registration.
- **Steps to reproduce:** Supply an external URL in `redirect`, then complete the relevant successful authentication flow.
- **Expected:** Redirect only to a path on the current application origin.
- **Actual before fix:** Source inspection showed the value was used without origin validation.
- **Root cause:** The query parameter was trusted as a navigation target.
- **Fix:** Added `safe_local_redirect_url()` and used it at all three success/known-user redirect points.
- **Retest:** Seven helper cases passed, including absolute and protocol-relative external URLs, app-root paths, malformed line breaks, and non-string input. A successful authenticated end-to-end redirect was not run because no test account was used.

### DEF-02 — Empty CSRF token comparison passed

- **Affected module:** `includes/functions.php`; all POST routes using `csrf_verify()`
- **Description:** `hash_equals('', '')` returns true. A request without a previously generated session token and without a submitted token was therefore accepted.
- **Steps to reproduce:** POST to `api/menu/add_to_cart.php` without a session cookie or CSRF token.
- **Expected:** Reject with a client error and perform no state change.
- **Actual before fix:** The initial isolated request returned HTTP 200.
- **Root cause:** Token comparison did not require either value to be a non-empty string.
- **Fix:** Added `csrf_token_is_valid()` with type and non-empty checks; invalid CSRF requests now receive HTTP 403.
- **Retest:** Six helper cases passed; tokenless API POST returned 403; an isolated valid-token add/remove workflow still succeeded.

### DEF-03 — Expense receipts were publicly addressable

- **Affected module:** Expense uploads and admin expense list/edit.
- **Description:** Authenticated admin pages linked directly to files under the public `uploads/expenses/` directory.
- **Steps to reproduce:** Request an uploaded receipt's direct static URL without an admin session.
- **Expected:** Only authorized staff with `expenses.manage` may retrieve an expense receipt.
- **Actual before fix:** Source review showed the link bypassed application authorization.
- **Root cause:** Private business documents were stored in and linked from the public web root.
- **Fix:** Added an Apache access-deny rule and an authenticated, permission-checked receipt controller. Admin list/edit links now address the controller by expense ID.
- **Retest:** An existing file returned HTTP 403 to a direct HEAD request; the controller returned HTTP 302 to an unauthenticated request. Authorized document viewing remains untested.

### DEF-04 — Upload content was not validated

- **Affected module:** `includes/functions.php::upload_file()`
- **Description:** The upload helper checked extension and size but did not check actual content type or malformed upload metadata.
- **Expected:** Accept only supported image/PDF content matching an allowed extension.
- **Actual before fix:** Source inspection showed extension-only validation.
- **Root cause:** Client filename extension was treated as a file-type signal.
- **Fix:** Added `fileinfo` MIME/extension matching, validated metadata types, and changed newly created upload-directory permissions from `0777` to `0755`.
- **Retest:** Six isolated unit assertions passed, covering valid PNG/PDF data, a text file named JPEG, unsupported extension, malformed metadata, and optional missing upload. The authenticated browser upload path was not tested.

### DEF-05 — Database connection details exposed

- **Affected module:** `config/database.php`
- **Description:** The PDO exception text was rendered to the requesting user when the database connection failed.
- **Expected:** Give the operator a useful message without disclosing connection internals to visitors.
- **Actual before fix:** `PDOException::getMessage()` was included in the response.
- **Root cause:** Developer diagnostics were returned directly from bootstrap code.
- **Fix:** Full details are sent to the server error log; the response now contains an actionable generic message.
- **Retest:** PHP lint passed. A live database outage was not simulated because stopping the shared XAMPP service would disrupt the application.

### DEF-06 — Session cookie hardening incomplete

- **Affected module:** `includes/functions.php`
- **Description:** The session cookie already used HttpOnly and SameSite=Lax, but did not set Secure on HTTPS and strict session mode was not enabled.
- **Expected:** Reject uninitialized session IDs and mark cookies Secure when the current request uses HTTPS.
- **Fix:** Enabled `session.use_strict_mode` before starting the session and set the cookie Secure flag conditionally on HTTPS.
- **Retest:** Four isolated configuration assertions passed.

### DEF-07 — Password-reset URL disclosed to requester (open)

- **Affected module:** `auth/forgot-password.php`
- **Description:** The page states that no mail server is configured and renders the generated reset URL to the requester. Anyone able to submit a known active admin email can obtain the reset link if the app is exposed beyond a trusted local machine.
- **Expected:** Deliver reset tokens through a private verified channel; do not reveal token-bearing URLs to unauthenticated requesters.
- **Actual:** Source review confirms the token URL is rendered in the response. No reset request or account change was performed.
- **Root cause:** Local-XAMPP recovery UX is used in place of a private mail delivery mechanism.
- **Severity/priority:** High if network-accessible; the application is currently tested at localhost.
- **Recommended fix:** Integrate a configured mail provider and use a generic response; until then, disable this recovery flow outside a trusted local-only environment.
- **Retest:** Not tested dynamically; open.

### DEF-08 — `Host` header influences canonical application URL (open)

- **Affected module:** `config/app.php::app_base_url()`
- **Description:** Absolute application links are constructed using `$_SERVER['HTTP_HOST']`. On a public deployment, an untrusted Host header can influence generated absolute URLs and redirects.
- **Expected:** Build absolute URLs from a configured canonical origin or a strict allowed-host list.
- **Actual:** Static source review confirms the request host is used. No hostile-header request was sent.
- **Root cause:** Automatic base URL discovery favors subfolder portability without a configured host allowlist.
- **Recommended fix:** Add an explicit deployment origin/allowed-host configuration and reject unrecognized hosts.
- **Retest:** Not tested dynamically; open.
