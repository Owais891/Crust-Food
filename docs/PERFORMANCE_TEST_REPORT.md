# CRUST FOOD Performance Test Report

## Method

Measured three sequential local HTTP requests per route using `curl.exe` against XAMPP on `localhost`. The timing is the local HTTP response duration for HTML/redirect responses, not a full browser load or user-perceived page-load metric. No performance target was provided, so results are baselines only.

## Baseline

Times are seconds; median is from the three observed samples.

| Route | HTTP status | Samples (s) | Median (s) |
|---|---:|---|---:|
| `/customer/index.php` | 200 | 0.067109, 0.059850, 0.054397 | 0.059850 |
| `/customer/menu.php` | 200 | 0.047175, 0.036854, 0.040326 | 0.040326 |
| `/customer/cart.php` | 200 | 0.015708, 0.016777, 0.011988 | 0.015708 |
| `/customer/login.php` | 200 | 0.013252, 0.023032, 0.027333 | 0.023032 |
| `/customer/checkout.php` | 302 | 0.034721, 0.012797, 0.022713 | 0.022713 |
| `/admin/dashboard/` | 302 | 0.008558, 0.010687, 0.033968 | 0.010687 |

Checkout redirected because this unauthenticated timing request had no cart. The admin dashboard redirected to staff login. These timings do not measure authenticated checkout or dashboard rendering.

## Observations and limits

- No route exceeded 0.068 seconds in these six small local samples.
- This is not a production benchmark: localhost, warm service state, no concurrent load, no cache control, and no external asset transfer were measured.
- Search latency, database query plans, image transfer size, Core Web Vitals, and CPU/memory utilization were not measured.
- No tuning was made based on these limited measurements.

## Follow-up

Collect repeatable browser timings with cache/network conditions recorded, profile slow SQL with representative data, and set explicit latency/error-rate targets before load testing. Use a sanitized isolated dataset for any concurrency run.
