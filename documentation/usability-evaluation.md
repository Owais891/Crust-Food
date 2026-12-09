# CRUST FOOD Usability Evaluation

## Scope and method

This is a heuristic and implementation review of the existing PHP application, not a moderated user study. It covers the shared customer and admin shells, product discovery, cart and checkout, authentication, customer order tracking, admin dashboard, and order list. Business rules, order calculations, and database structure were left unchanged.

No participant sessions or production task telemetry were available. Task completion rates, completion time, satisfaction scores, and error rates are therefore **not measured** and must not be interpreted as results.

## Improvements implemented

| Area | Changes |
| --- | --- |
| Shared visual system | Applied burgundy, warm orange, cream, and charcoal tokens; improved button contrast, focus indicators, reduced-motion handling, and responsive spacing. |
| Navigation | Added skip links, semantic navigation labels, current-page state, mobile menu controls, escape-to-close behavior, and accessible admin sidebar state. |
| Food discovery | Added prominent search and category labels, result announcements, descriptive product image text, and item-specific add-to-cart labels. |
| Cart and checkout | Added clearer quantity/remove names and cart totals; preserves checkout input after validation/transaction failures; labels conditional fields; prevents duplicate checkout submission and reports progress. |
| Authentication and profile | Added associated form labels, browser/server validation feedback, password visibility controls, password matching, and mobile-friendly form layouts. Registration failures now show a helpful message while writing technical details to the server log. |
| Order tracking and history | Added a named progress list, current-step semantics, clearer order lookup, item-specific tracking actions, and status text that does not rely on color alone. |
| Admin dashboard and orders | Improved chart palette and names, sidebar controls, search/filter labels, table headers, pagination state, and accessible action labels. |
| System feedback | Added live status/error announcements for cart actions and validation feedback, plus loading and disabled states where duplicate actions are possible. |
| Dependency fallback | If the admin dashboard's externally hosted chart library is unavailable, the chart areas show an accessible status message instead of throwing a JavaScript error. |

## Nielsen heuristic review

1. **Visibility of system status:** Cart updates use live notifications and a refreshed count; checkout shows submission progress; tracking highlights the current step.
2. **Match with the real world:** Labels use familiar customer and restaurant terms such as “Items,” “In Kitchen,” “Track Order,” and “Estimated time.”
3. **User control and freedom:** Customers can adjust quantities, remove cart items, return to earlier checkout fields, and close mobile navigation with Escape.
4. **Consistency and standards:** Shared brand tokens, button patterns, focus styles, labels, and current-page navigation are used across the updated shells.
5. **Error prevention:** Required fields, email/phone/password checks, conditional checkout requirements, and submit-once behavior reduce common mistakes. Destructive admin actions still require confirmation.
6. **Recognition rather than recall:** Cart count, visible order summaries, labeled forms, status labels, and preserved form values reduce memory load.
7. **Flexibility and efficiency:** Home/menu search, category filtering, and admin order filters support direct paths to frequently used tasks.
8. **Aesthetic and minimalist design:** Color, spacing, and card hierarchy are more consistent; primary actions are visually distinct.
9. **Error recognition and recovery:** Validation messages identify fields, focus the first invalid field, and preserve entered information; cart failures are announced in plain language.
10. **Help and documentation:** The existing customer/admin user guide remains the main operating reference. Contextual help and recovery instructions are still limited.

## Evaluation criteria and current status

| Measure | Current evidence | Status |
| --- | --- | --- |
| Food-order task completion | Local smoke test added a menu item, confirmed the toast/cart count and cart summary, then removed the test item. Checkout was not submitted. | Partial local smoke test; participant success rate not measured |
| Checkout completion | Required/conditional validation and duplicate-submit feedback are implemented; no order was placed during this review. | Not measured |
| Click count and completion time | No baseline or timed user sessions available. | Not measured |
| Satisfaction/ease of use | No post-task questionnaire or user feedback collected. | Not measured |
| Form errors and recovery | A mismatched registration password produced a field-specific message and returned focus to the confirmation field; server-side validation remains authoritative. | Locally smoke-tested |
| Responsive overflow and keyboard-only completion | Customer registration and admin order list were checked at a 375px viewport without horizontal overflow; keyboard-only and assistive-technology testing remains outstanding. | Partial local smoke test |

## Remaining issues and recommendations

- Run moderated tests with first-time customers and restaurant staff. Record task completion, time, clicks, validation/recovery events, and a short post-task ease-of-use rating.
- Test ordering and admin order management at narrow phone, tablet, and desktop widths using keyboard-only navigation and at least one screen reader.
- Review older page-specific inline styles and muted text for WCAG contrast; shared palette improvements do not automatically correct every legacy color.
- Add contextual help for less-familiar admin workflows and actionable recovery guidance for payment, network, and order-submission failures.
- Confirm order tracking refresh expectations with users; the page currently displays the latest status when loaded, not a continuously refreshed live feed.
- Consider serving the chart library locally if dashboard charts must be available without a network connection.
- Add automated end-to-end tests for search, cart quantity changes, validation recovery, checkout submission, and admin order filtering before claiming task-success improvements.

## Suggested task-based follow-up

1. Find a menu item by name, add it to the cart, and change its quantity.
2. Submit checkout with a missing required field, correct it, and place a test order.
3. Find that order in customer history and identify its current status.
4. In the admin area, search for the order, filter by status, open it, and update it using the existing workflow.

For each participant and task, record success/failure, elapsed time, clicks, errors, whether recovery succeeded, and a 1–5 ease rating. Compare results with a baseline only after collecting the same measures on the original interface.
