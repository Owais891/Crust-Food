# CRUST FOOD Security Test Report

## Scope and method

This is a defensive, local-only review of authentication, authorization, CSRF, redirects, file uploads, expense-file access, database errors, and query construction. It combines source review with benign requests to `localhost` and focused regression tests. No destructive tests, password resets, exploit payloads, third-party scans, or production requests were performed. It is not an OWASP ASVS verification or penetration-test certification.

## Findings

| Finding | Severity | Evidence | State |
|---|---|---|---|
| Empty CSRF values were accepted by `hash_equals('', '')` | High | Initial tokenless cart API request returned 200; retest after fix returned 403; six unit cases pass | Fixed |
| Post-auth redirect query parameter was not origin-checked | Medium | Source review; safe redirect helper now rejects external and malformed values | Fixed |
| Expense receipt links bypassed admin authorization | High | Source review; direct existing-file HEAD now returns 403; app controller redirects unauthenticated requests | Fixed |
| Upload validation trusted the filename extension | Medium | Source review; `fileinfo`-based checks and six focused tests added | Fixed |
| Database connection exception was shown to the visitor | Medium | Source review; details now go to the server log and response is generic | Fixed; outage simulation not run |
| Session strict mode/Secure-on-HTTPS were absent | Medium | Source review; four configuration assertions pass after hardening | Fixed |
| Password reset URL is shown to the requester | High if network-accessible | `auth/forgot-password.php` documents and implements link display because mail is not configured | Open |
| Base URL trusts request `Host` | Medium if network-accessible | `config/app.php` source review | Open |

## Positive controls observed

- Admin routes inspected use the shared authentication guard; one matching file, `admin/reports/reports_data.php`, is a data helper included by guarded report/export pages. Direct access returned an empty HTTP 200 response, not report data.
- The customer receipt query binds both order ID and session customer ID. An unauthenticated receipt request was redirected before order contents were returned.
- Login code uses `password_verify()` and `password_hash()` and regenerates the session ID after successful authentication.
- State-changing forms and API routes use CSRF helpers. The empty-session-token edge case was corrected and directly retested.
- SQL query values are generally passed as prepared-statement parameters. Reviewed interpolated fragments were generated from fixed filters, integer IDs, or bounded numeric limits; no user-controlled SQL fragment was confirmed in the searched patterns.
- Expense files are now denied by Apache at the public path and served through an authenticated permission check.

## Environment and deployment risks

- The application has no configured email transport. Do not expose the current password-reset page to untrusted users.
- `config/database.php` contains the conventional local XAMPP root/blank-password settings. A public deployment must use a dedicated least-privilege database account and deployment-managed secrets.
- `BASE_URL` is auto-derived from the request host. Configure a canonical origin/allowed-host validation before network deployment.
- The expense-file denial rule was verified on the local Apache 2.4.58 server. Other server configurations must verify that equivalent access controls are active.

## Not performed

- No SQL injection or XSS payload execution, password brute force, CSRF exploitation against real accounts, or unauthorized admin write attempt.
- No authenticated customer/admin role matrix test due lack of approved test accounts.
- No real file upload through an authenticated browser session; the content-validation helper was unit-tested.
- No TLS certificate validation, reverse-proxy Host-header test, email reset test, formal OWASP ZAP scan, or production configuration review.

## Recommendation

The corrected local controls passed their focused checks. Do not treat the app as production-ready until password-reset delivery is private, canonical-host handling is configured, and the authenticated customer/admin workflows are exercised in an isolated test environment.
