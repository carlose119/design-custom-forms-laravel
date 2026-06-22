# Tasks: post-mvp-cleanup

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~200-300 (18 Pint files + 1 test fix) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | Single PR |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

## Phase 1: Fix flaky test

- [x] 1.1 Modify `tests/Unit/Models/ResponseTest.php` line ~53: pin `type => FormFieldType::Text` on the FormField factory call. Run the test 10x to confirm stability.
- [x] 1.2 Run full `php artisan test` — confirm 220 green, no regressions.

## Phase 2: Pint wholesale

- [x] 2.1 Run `vendor/bin/pint app/ tests/ config/` — auto-format 18 files.
- [x] 2.2 Run `vendor/bin/pint --test app/ tests/ config/` — confirm 0 violations remaining.
- [x] 2.3 Run full `php artisan test` — confirm 220 green after Pint.

## Phase 3: Finalize

- [x] 3.1 Commit per work-unit-commits skill (test fix + Pint as logical commits).
- [x] 3.2 Verify all proposal Success Criteria met.
