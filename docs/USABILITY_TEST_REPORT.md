# CRUST FOOD Usability and Accessibility Test Report

## Method

Performed a brief heuristic review and local browser checks. No human participants were available. The results are not a usability study and do not establish WCAG 2.2 AA conformance.

## Observed evidence

- The menu snapshot showed Regular, Family, and Student deal navigation/sections and individual food cards.
- At the tested menu state, 39 images loaded from local paths; all had non-empty alt text and no source path was duplicated.
- The customer login form exposed two visible controls, both with associated labels; no unnamed buttons were found.
- No horizontal overflow was observed at 320, 375, 425, 768, 1024, 1366, or 1920 CSS pixels.
- The cart add/view/remove path completed in an isolated session and the rendered cart had no tax row.
- Customer home, menu, cart, login, and tracking routes returned HTTP 200. Tracking presented an order-number lookup to an unauthenticated visitor.

## Not measured or tested

- Task completion rate/time, click count, user errors, ease ratings, or satisfaction: no participants/telemetry.
- Keyboard-only flow, screen-reader behavior, focus order, zoom/text resizing, and touch-target size.
- Full color-contrast evaluation and complete WCAG 2.2 AA audit.
- Authenticated order placement, receipt printing, order tracking after a status change, and admin status updates.
- Firefox/Edge comparison; only the available integrated browser was used.

## Recommendations

1. Conduct moderated first-time customer and restaurant-staff tasks using a disposable database.
2. Record success, elapsed time, missteps, validation recovery, clicks, and a short post-task ease rating; do not infer satisfaction from heuristic review.
3. Perform keyboard-only and screen-reader checks on registration/login, cart, checkout, receipt, tracking, and admin order management.
4. Measure contrast and focus visibility across legacy inline styles, not just shared CSS tokens.
5. Test the requested responsive widths in supported browsers, including actual checkout and admin states.

## Conclusion

The limited checks support basic menu readability, labelled login controls, image alternatives, and no measured horizontal overflow. They are insufficient to claim broad usability, accessibility conformance, or end-to-end task success.
