# Design: post-mvp-cleanup

## Technical Approach
Two mechanical fixes: (1) pin FormFieldType::Text on ResponseTest.php:53 factory call, (2) run vendor/bin/pint app/ tests/ config/ wholesale.

## Architecture Decisions
### Decision: Seed test vs defensive accessor
**Choice**: Seed `type => FormFieldType::Text` on the flaky test
**Alternatives**: Defensive accessor (json_decode returns null → return raw string) — rejected, masks production bugs
**Rationale**: Minimal blast radius, preserves accessor contract

### Decision: Pint wholesale vs scoped
**Choice**: `vendor/bin/pint app/ tests/ config/` in one step
**Alternatives**: Per-directory scoping — rejected, adds process overhead with zero benefit
**Rationale**: All 18 violations are style-only; one commit, one test guard

## File Changes
| File | Action | Description |
|------|--------|-------------|
| tests/Unit/Models/ResponseTest.php | Modify | Pin type => FormFieldType::Text on factory call |
| 18 files across app/ tests/ config/ | Modify | Pint auto-formatting (style-only) |

## Testing Strategy
| Layer | What | Approach |
|-------|------|----------|
| Test stability | ResponseTest runs 10x without flakiness | Repeated runs |
| Regression | Full suite green after Pint | php artisan test |

## Migration / Rollout
No migration. Revert commits to rollback.
