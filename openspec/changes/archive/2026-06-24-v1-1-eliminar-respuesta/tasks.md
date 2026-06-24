# Tasks: v1-1-eliminar-respuesta

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~100-150 (1 new policy + 1 modified RelationManager + 2 test files) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | single PR |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | Policy + delete action + tests | PR 1 | Single PR to main; tests + policy + RelationManager change in one atomic commit per work-unit-commits |

## Phase 1: Policy + Delete action (TDD)

- [x] 1.1 RED: `tests/Unit/Policies/ResponsePolicyTest.php` — owner allowed, non-owner denied
- [x] 1.2 RED: extend `tests/Feature/Filament/ResponsesRelationManagerTest.php` — delete action visible to owner, hidden for non-owner; cascade confirmed
- [x] 1.3 GREEN: create `app/Policies/ResponsePolicy.php` with `delete(User, Response): bool` checking form ownership
- [x] 1.4 GREEN: add `DeleteAction::make()` to `ResponsesRelationManager` `recordActions` (next to `ViewAction`)
- [x] 1.5 REFACTOR + full suite green

## Phase 2: Finalize

- [x] 2.1 Run full `php artisan test` green (293 + new). Verify Success Criteria from proposal.
- [x] 2.2 Commit per work-unit-commits (one commit per work unit: policy+tests, then RelationManager+tests).
