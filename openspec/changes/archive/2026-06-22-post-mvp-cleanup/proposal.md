# Proposal: Post-MVP Cleanup

## Intent

Two problems block a clean trunk after Fase 0-5: a flaky unit test in `tests/Unit/Models/ResponseTest.php` failing ~1/8 of CI runs, and 18 Pint style violations across `app/`, `tests/`, and `config/`. Both are low-risk, reversible, non-feature hygiene.

## Scope

### In Scope
- **Fix 1 (test):** pin `type => FormFieldType::Text` on `ResponseTest.php:53` so the accessor never tries `json_decode` on plain string values when the factory's randomized type lands on `Checkbox`.
- **Fix 2 (style):** run `vendor/bin/pint app/ tests/ config/` (Laravel default preset).

### Out of Scope
- Defensive `getValueAttribute()` change (would silently mask real production bugs).
- PHPStan/Larastan, `pint.json` work, any feature work.

## Capabilities

> Contract for `sdd-spec`. Cleanup change with zero spec-level behavior changes.

### New Capabilities
None.

### Modified Capabilities
None — flaky test fix stabilizes an existing test; Pint is style-only. `ResponseValue.getValueAttribute()` contract preserved (Checkboxes still JSON-decode; non-Checkbox types still return raw values).

## Approach

| Task | Steps |
|------|-------|
| **1. Stabilize test** | Edit `tests/Unit/Models/ResponseTest.php`: add `use App\Enums\FormFieldType;`; change line 53 to `FormField::factory()->for($form)->create(['type' => FormFieldType::Text])`. Run `php artisan test --filter=ResponseTest` 10×, all green. |
| **2. Apply Pint** | `vendor/bin/pint app/ tests/ config/`. Run `php artisan test` as guard. Commit. |

Work-unit strategy: 2 logical commits (test fix + Pint) — cleanest split for review.

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `tests/Unit/Models/ResponseTest.php` | Modified | Add enum import; pin `type => Text` on factory call |
| `app/`, `tests/`, `config/` (18 files) | Style-only | Pint: `ordered_imports`, `fully_qualified_strict_types`, `braces_position`, `new_with_parentheses`, `no_unused_imports` |
| `app/Models/ResponseValue.php` | Unchanged | Accessor contract preserved |
| `database/factories/FormFieldFactory.php` | Unchanged | Factory still randomizes `type` by default |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| Pint reformat breaks a test | Low | `php artisan test` guard after Pint |
| Seeded fix doesn't fully stabilize | Low | 10× repeated runs + full suite |
| Tempting to "improve" the accessor while here | Medium | Explicitly out of scope; separate decision |
| Pint diff is wide (~18 files) | Low | Style-only, one commit, under 400-line budget |

## Rollback Plan

Revert commits. No migrations, no data changes. Trunk returns to pre-cleanup instantly.

## Dependencies

- Fase 0-5 archived (MVP shipped, 220 tests green). `laravel/pint` already in dev deps.
- `strict_tdd: true` honored: Fix 1 = test stabilization; Fix 2 exempt (formatter is authoritative).

## Success Criteria

- [ ] `ResponseTest` runs 10× consecutively, zero failures
- [ ] `vendor/bin/pint --test app/ tests/ config/` reports 0 violations
- [ ] `php artisan test` green (220 tests, no regressions)
- [ ] Two logical commits: test fix + Pint pass
