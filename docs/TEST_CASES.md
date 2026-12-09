# CRUST FOOD Test Cases and Execution Results

## Status definitions

- **PASS**: executed and met the stated expected result.
- **FAIL**: an observed or source-confirmed behavior does not meet the stated expectation.
- **BLOCKED**: unsafe or unavailable prerequisites prevented execution.
- **NOT TESTED**: not executed in this audit.

## Executed and blocked cases

| Test ID | Module | Test scenario | Expected result | Actual result / evidence | Status |
|---|---|---|---|---|---|
| SQE-001 | PHP | Lint the complete PHP tree | No syntax errors | 119 PHP files linted; 0 syntax failures | PASS |
| SQE-002 | Authentication | Exercise safe post-auth redirect cases | Same-app paths accepted; external, malformed, and non-string values fall back | 7 focused redirect assertions passed | PASS |
| SQE-003 | CSRF | Compare valid, absent, mismatched, and non-string tokens | Only matching non-empty string tokens pass | 6 focused assertions passed | PASS |
| SQE-004 | CSRF/API | POST to cart API without a session or submitted token | Reject request without changing cart state | HTTP 403 after fix; the initial audit request returned HTTP 200 and exposed the empty-token comparison defect | PASS |
| SQE-005 | Cart | Add and remove an available product with a valid token in an isolated HTTP session | Add succeeds; removal leaves an empty cart | Add and remove succeeded; session count returned to 0; no order/database write | PASS |
| SQE-006 | Session | Check strict mode and HTTPS cookie flags | Strict mode, Secure-on-HTTPS, HttpOnly, SameSite=Lax | All 4 focused assertions passed | PASS |
| SQE-007 | Uploads | Check content MIME, false extensions, unsupported types, and malformed metadata | Valid PNG/PDF accepted; mismatches rejected | 6 focused assertions passed using temporary files outside the app upload directory | PASS |
| SQE-008 | Expense receipts | Request an existing expense file with HEAD and request the receipt controller unauthenticated | Direct static access denied; controller requires authentication | Static file returned HTTP 403; controller returned HTTP 302; response bodies were discarded | PASS |
| SQE-009 | Customer pages | GET home, menu, cart, login, and tracking | Pages render successfully | Each returned HTTP 200 | PASS |
| SQE-010 | Admin authorization | GET admin dashboard unauthenticated | Redirect to staff login | HTTP 302 | PASS |
| SQE-011 | Receipt authorization | GET a receipt while unauthenticated | Require customer authentication | HTTP 302; receipt contents were not accessed | PASS |
| SQE-012 | Cart API | GET the add-to-cart endpoint | Reject unsupported method | HTTP 405 | PASS |
| SQE-013 | Cart totals | Inspect cart rendered after isolated add | No tax row is displayed | No tax row detected in the cart HTML | PASS |
| SQE-014 | Menu | Inspect customer menu snapshot | Deal groups, navigation, and food cards are present | Regular, Family, and Student deal sections and product cards were present | PASS |
| SQE-015 | Menu images | Load all menu images and inspect alt text/source uniqueness | Images load, have meaningful alt text, and are not duplicated | 39/39 loaded; 0 broken, 0 missing alt, 0 duplicate sources | PASS |
| SQE-016 | Database/images | Compare every food image mapping to a local file | Every database path is populated, unique, and exists locally | 53/53 mappings distinct; 0 missing paths/files | PASS |
| SQE-017 | Database | Inventory local schema and key records | Schema is readable without writes | 31 tables; 2 orders, 2 customers, 53 food items, 1 staff user (aggregate counts only) | PASS |
| SQE-018 | Database integrity | Check stored order arithmetic and order/customer references | No arithmetic mismatches or orphan references | 0 total mismatches; 0 orphan order items; 0 orphan customer references | PASS |
| SQE-019 | Tax configuration | Read tax settings | Tax disabled and percentage zero | `tax_enabled=0`, `tax_percent=0.00` | PASS |
| SQE-020 | Responsive UI | Check menu horizontal overflow at 320, 375, 425, 768, 1024, 1366, 1920 px | No horizontal overflow | No overflow observed at any requested width | PASS |
| SQE-021 | Accessibility | Inspect customer login form names | Inputs have associated labels; buttons have accessible names | Both visible inputs labeled; no unnamed buttons | PASS |
| SQE-022 | Performance | Capture three local HTML response samples for six routes | Record repeatable baseline without claiming a target | Samples and medians recorded in `PERFORMANCE_TEST_REPORT.md` | PASS |
| SQE-023 | Checkout/orders | Place an order and inspect persisted receipt | Complete order and receipt should be verified end-to-end | Not run against the existing non-empty database; no isolated test database was available | BLOCKED |
| SQE-024 | Admin orders | Authenticate, update status, and verify sales reports | Customer/admin state remains synchronized | No approved test account/session was available; no admin writes were attempted | BLOCKED |
| SQE-025 | Checkout security | Tamper with client price/availability and submit checkout | Server must recalculate and reject invalid items | No checkout write was attempted against existing local data; source inspection only | BLOCKED |
| SQE-026 | Password recovery | Verify reset token is not disclosed to the requester | Reset link should be delivered through a private channel | Source review shows the generated reset URL is rendered in the response for an active account | FAIL |
| SQE-027 | Cross-browser | Repeat UI checks in current Chrome, Edge, and Firefox | Supported browser matrix behaves consistently | Only the available integrated browser was used | NOT TESTED |
| SQE-028 | Accessibility | Keyboard-only, screen-reader, contrast, zoom, and WCAG audit | Meet WCAG 2.2 AA criteria | No complete assistive-technology or contrast audit was run | NOT TESTED |
| SQE-029 | Performance | Sustained concurrency, database profiling, Lighthouse, and asset-size audit | Establish load and resource budgets | No load generator or Lighthouse run was available | NOT TESTED |
| SQE-030 | Usability | Moderated first-time customer and staff task study | Measure completion, time, errors, and satisfaction | No participants or telemetry were available | NOT TESTED |
| SQE-031 | Uploads | Submit a real authenticated image/PDF upload through the admin UI | Upload persists and is accessible only to authorized staff | Pure MIME validation was unit-tested; authenticated upload workflow was not run | NOT TESTED |

## Execution metrics

| Metric | Result |
|---|---:|
| Total cases | 31 |
| Passed | 22 |
| Failed | 1 |
| Blocked | 3 |
| Not tested | 5 |
| Executed (PASS + FAIL) | 23 / 31 (74.2%) |

The failed password-recovery case is a static security finding and is conditional on the application being reachable by an untrusted requester. It is not a claim that a reset was performed in this audit.
