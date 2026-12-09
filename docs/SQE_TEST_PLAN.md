# CRUST FOOD Software Quality Engineering Test Plan

## 1. Purpose

Assess the existing PHP/MySQL application against its implemented customer, restaurant, and admin workflows. The goal is to identify reproducible defects, reduce release risk, and report only evidence gathered in this environment. This is an engineering assessment, not an ISO, OWASP, WCAG, or ISTQB certification.

## 2. Project inventory and test environment

| Area | Inspected inventory |
|---|---|
| Server code | 119 PHP files across `admin/`, `api/`, `auth/`, `config/`, `customer/`, `includes/`, and `tests/` |
| Client code | 5 CSS files and 2 JavaScript files under `assets/` |
| Database | 31 MySQL tables; schema in `database/database.sql`, with separate menu/sample data and an order migration |
| Existing test tooling | No PHPUnit, Composer, or project test runner was found; this audit adds dependency-free PHP regression scripts under `tests/` |
| Runtime | PHP 8.2.12 CLI with PDO MySQL and `fileinfo`; local XAMPP application and `crust_food_db` |
| Browser | Integrated browser against `http://localhost/crust-food`; browser-based checks are local only |

The local database contains existing customer and order records. Tests must not delete, overwrite, reset credentials, create orders, or otherwise mutate this dataset.

## 3. Scope

### In scope

- Customer home, menu, categories/deals, cart, checkout and tax-free totals, receipt, order history/tracking, registration/login/profile.
- Admin authentication/authorization, order status and reporting routes, and state-changing request protections.
- PHP syntax, prepared-query patterns, database relationships and existing local data consistency.
- Upload handling, redirect handling, session/CSRF controls, output escaping, and error disclosure by code inspection.
- Menu image loading, alt text, page overflow, and available responsive breakpoints.
- Local request timing as a smoke baseline only; no load or stress traffic.

### Out of scope or blocked

- Real payment-provider transactions, email delivery, production hosting/configuration, and external services.
- Admin-authenticated CRUD workflows where no approved test account/session is available.
- Checkout order creation or admin writes against the existing local database.
- Formal penetration testing, malicious payload execution, destructive testing, and third-party scanning.
- Human-subject usability measures, screen-reader certification, cross-browser matrix, and full WCAG conformance.

## 4. Quality references

Use relevant concepts from ISO/IEC 25010 (product quality), ISO/IEC/IEEE 29119 and ISTQB (test design/evidence), OWASP ASVS and OWASP Top 10 (web security), and WCAG 2.2 AA (accessibility). Results are limited to the checks actually performed; no formal compliance claim is made.

## 5. Test approach

1. Inventory files, routes, database tables, session/authentication helpers, and current working-tree changes.
2. Record test scope, safety boundaries, and traceability in this plan.
3. Run PHP lint on all PHP files; inspect state-changing routes for CSRF and role guards.
4. Perform read-only MySQL integrity/schema checks and browser smoke checks for public pages.
5. Check menu image requests and accessible names; measure horizontal overflow at 320, 375, 425, 768, 1024, 1366, and 1920 CSS pixels.
6. Add a focused regression test for any security defect fixed during this audit.
7. Retest changed code and record PASS, FAIL, BLOCKED, or NOT TESTED with evidence.
8. Produce the requested test cases, defect, security, performance, usability, and final quality reports.

Run the focused regression scripts on Windows with `powershell -ExecutionPolicy Bypass -File tests\run-tests.ps1`. The PHP lint check is a separate whole-project command.

## 6. Entry/exit criteria

### Entry

- Application source and local XAMPP services are available.
- Database access is limited to read-only queries during this audit.
- Existing user changes are preserved; the pre-existing `README.md` modification is not part of this audit.

### Exit

- All discovered PHP files have a syntax result.
- Every executed test has its actual result and evidence recorded.
- Confirmed defects are either fixed and retested or explicitly listed as open/blocked.
- No assertion of release readiness is made if a critical/high risk remains or core workflows could not be safely tested.

## 7. Safety and data handling

- Do not place test orders, alter customer/admin credentials, upload files, or update order statuses in the existing database.
- Do not run destructive or exploit-payload tests against the local app or any remote system.
- Use only benign requests, static review, and read-only SQL.
- Do not copy personal/customer data into reports; use aggregate counts and generic identifiers only.
- Do not claim a behavior passed when it was only inferred from source.

## 8. Traceability groups

| Requirement area | Planned evidence |
|---|---|
| Customer navigation/menu | Public browser snapshots, menu data/image checks |
| Cart/checkout/receipt totals | Source review plus read-only checks; order write path remains blocked on existing data |
| Authentication/session/CSRF | Guard and token inspection, safe redirect regression test |
| Admin authorization/order operations | Static route-guard review; authenticated writes not run |
| Database integrity | Schema/index/foreign-key inspection and read-only consistency queries |
| Responsive/accessibility | Browser viewport overflow and image-alt checks; manual heuristic review |
| Reliability/performance | Whole-project syntax lint and bounded page timing smoke checks; no load test |

## 9. Limitations

This plan does not equate static inspection with runtime verification. A public unauthenticated browser session cannot establish that customer-owned receipts, admin permissions, order writes, payment processing, or delivery updates work end-to-end. Those results remain blocked unless an isolated test database and authorized test accounts are supplied.
