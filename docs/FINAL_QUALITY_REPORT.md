# CRUST FOOD Final Software Quality Report

## Executive summary

The local application was inspected and tested without creating orders, changing customer/admin data, or altering the existing MySQL dataset. The audit found and corrected six security/quality defects and documented two open deployment risks. Focused checks passed for PHP syntax, CSRF rejection, redirect validation, session flags, upload MIME matching, private expense-file access, menu images, cart operations, database consistency, responsive overflow, and route behavior.

**Release recommendation: Not ready for public production deployment.** Password recovery currently displays reset URLs to requesters, and the application derives its canonical base URL from the request Host header. Authenticated order creation, receipt content, admin order updates/revenue, and several accessibility/performance areas were not safely verified in this environment.

## Project inventory

- 119 PHP files after adding a protected receipt controller and four focused PHP regression tests.
- 5 CSS files and 2 JavaScript files under `assets/`.
- 31 MySQL tables, 26 foreign-key constraints, and 53 primary/unique index entries.
- Local database summary: 2 orders, 2 customers, 53 food items, 1 staff user. No row contents or personal details were copied into the reports.
- No pre-existing test framework was present; a dependency-free PowerShell runner and PHP tests were added under `tests/`.

## Test execution metrics

| Metric | Result |
|---|---:|
| Test cases | 31 |
| Passed | 22 |
| Failed | 1 |
| Blocked | 3 |
| Not tested | 5 |
| Executed cases (PASS + FAIL) | 23 / 31 (74.2%) |
| PHP files linted | 119 |
| PHP syntax failures | 0 |
| Focused regression scripts | 4 scripts; 23 assertions passed |

The failed case is the source-confirmed password-reset disclosure risk. Blocked cases require an isolated database and authorized test accounts; no order or admin write was attempted.

## Defect metrics

| Metric | Result |
|---|---:|
| Defects recorded | 8 |
| Critical | 0 |
| High | 3 |
| Medium | 5 |
| Low | 0 |
| Fixed | 6 |
| Open | 2 |

## Defects

### Fixed and retested

1. **Empty-token CSRF bypass:** missing expected/provided values previously compared equal; invalid requests now receive HTTP 403.
2. **Unvalidated redirect targets:** admin/customer login and registration now restrict redirects to this application's origin/base path.
3. **Public expense receipts:** files are denied from direct access and served through a permission-checked admin controller.
4. **Extension-only upload validation:** MIME is checked with `fileinfo`; malformed metadata is rejected.
5. **Database exception disclosure:** raw PDO details go to the server log; visitors receive actionable generic guidance.
6. **Session hardening:** strict mode enabled; Secure flag is conditional on HTTPS while HttpOnly/SameSite=Lax remain.

### Open

1. **Password-reset token disclosure:** `auth/forgot-password.php` renders a generated reset URL because mail is not configured. Keep this local-only or integrate private mail delivery and a generic response.
2. **Host-header-derived base URL:** configure a canonical origin/allowed-host list before public deployment.

See `BUG_REPORT.md` and `SECURITY_TEST_REPORT.md` for reproduction conditions, priority, and evidence.

## Verified behavior

- All 119 PHP files pass `php -l`; `git diff --check` passes.
- Four dependency-free security regression scripts pass.
- A tokenless cart API POST is rejected with HTTP 403; a valid-token cart add/remove succeeds in an isolated session.
- Menu browser check: 39/39 images loaded, none missing alt text or duplicated source; all 53 database image mappings resolve to local files.
- MySQL read-only checks: tax settings are disabled/0%; 0 stored order arithmetic mismatches, 0 orphan order items, and 0 orphan customer references.
- No horizontal overflow at 320, 375, 425, 768, 1024, 1366, and 1920 CSS pixels.
- Expense upload direct HEAD returns 403; unauthenticated receipt-controller request redirects to login.
- Local HTML route timing baselines are in `PERFORMANCE_TEST_REPORT.md`.

## Coverage and quality metrics not available

- No line/branch coverage instrumentation was installed; code coverage is not measured.
- Requirement coverage is not calculated beyond the explicit test-case traceability table.
- Defect density and defect leakage are not measurable from this single local audit.
- Human task-completion, satisfaction, and usability metrics were not collected.
- WCAG conformance, cross-browser compatibility, sustained performance, and production security configuration are not certified.

## Data integrity and worktree

- Database access during this audit used read-only SQL. The cart flow used an isolated HTTP session and created no order or database row.
- No existing order, customer, staff account, or receipt file was modified or deleted.
- The pre-existing `README.md` worktree modification was preserved and not included in this audit.
- Audit changes and reports are local and uncommitted; no push was requested or performed.

## Final recommendation

Use the application for continued local development after reviewing the open findings. Before a production release:

1. Remove requester-visible reset tokens and configure private reset delivery.
2. Configure and enforce a canonical application origin/allowed hosts.
3. Run customer and admin workflows using a disposable test database and authorized accounts.
4. Complete accessibility, cross-browser, and performance tests with explicit targets.
5. Re-run the regression suite and record the results against the deployment configuration.
