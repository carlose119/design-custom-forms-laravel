# Proposal: V1.1 — Validaciones Avanzadas

## Intent

Fase 2 only validates per-type baseline. Creators cannot constrain length, numeric range,
or pattern. V1.1 adds per-field rules enforced server-side (RF-15, US-15).

## Scope

**In:** `validation_rules` JSON nullable on `form_fields`; `FormField::getValidationRules()`
method; model cast + fillable + factory default; Filament Repeater
`Section::make('Validation')` with per-type inputs; admin regex compile check;
`PublicForm::rulesFor()` refactor; unit + feature tests; DoS mitigation (255-char cap).

**Out:** date range rules V2; predefined pattern dropdown V2; auto-clear stale JSON keys
V1.2; deprecating dormant `forms.validation_rules`; Spanish messages / i18n V2.

## Capabilities

### New Capabilities
- `field-validation`: per-field JSON column, model method, Repeater admin UI, public-form
  enforcement, pattern DoS mitigation.

### Modified Capabilities
- `public-forms`: dynamic validation now enforces `min_length` / `max_length` /
  `min_value` / `max_value` / `pattern` from the model method. Delta **ADDED**.
- `form-builder`: Repeater gains `Section::make('Validation')`; `FormField` model owns
  the new column. Delta **MODIFIED** + **ADDED**.

## Approach

- Migration: JSON nullable column on `form_fields`.
- `FormField::getValidationRules()`: type match returns base rule; loop
  `validation_rules` to append `min:N` / `max:N` / `regex:/.../`.
- `PublicForm::rulesFor()`: 3-line wrapper — `required|nullable` prefix + model call.
- Repeater: `Section::make('Validation')->columns(2)->collapsible()->compact()`;
  per-type `->visible()` mirrors the existing `options` pattern.

## Affected Areas

| File | Change |
|------|--------|
| `database/migrations/...add_validation_rules_to_form_fields_table.php` | New JSON column |
| `app/Models/FormField.php` | Cast + fillable + `getValidationRules()` |
| `database/factories/FormFieldFactory.php` | Default `validation_rules => null` |
| `app/Livewire/Public/PublicForm.php` | `rulesFor()` refactor |
| `app/Filament/Resources/FormResource.php` | Repeater `Validation` section |
| 3 test files | New cases; no test deleted |

## Risks

| Risk | Like | Mitigation |
|------|------|------------|
| Pattern DoS via catastrophic backtracking | Low | 255-char cap + admin compile check + `pcre.backtrack_limit` |
| Stale JSON keys after type change | Med | Submit ignores inapplicable keys; auto-clear V1.2 |
| Refactor breaks 261 existing tests | Low | Model method mirrors `rulesFor` |
| Migration on populated `form_fields` | Low | Nullable additive column; no data loss |

## Rollback Plan

`git revert` V1.1 commit + `php artisan migrate:rollback` (drops nullable column, no
data loss). Dormant `forms.validation_rules` column untouched.

## Dependencies

Fase 0–5 + cleanup + `v1-1-form-validity-cupo` (261 tests green). `strict_tdd: true`.

## Success Criteria

- [ ] Migration adds `validation_rules` JSON nullable to `form_fields`.
- [ ] `getValidationRules()` correct for all 8 types × overlay keys × null.
- [ ] Repeater `Validation` section visible per type; hidden for non-applicable types.
- [ ] Pattern input rejects invalid regex admin-side.
- [ ] Public form rejects `min_length` / `max_length` / `min_value` / `max_value` / `pattern`.
- [ ] Valid submissions accepted; 261 existing tests still green.
- [ ] `php artisan test` green (261 existing + new); strict TDD on every task.
