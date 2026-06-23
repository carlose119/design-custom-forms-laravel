# Tasks: V1.1 — Validaciones Avanzadas

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~280-360 (1 migration + 8 modified files) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | single PR |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: Yes
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

### Suggested Work Units

| Unit | Goal | PR | Notes |
|------|------|----|-------|
| 1 | Migration + model + factory + unit tests | PR 1 | base = main; RED→GREEN→REFACTOR on contract |
| 2 | Public-form refactor + feature tests | PR 1 | base = main; depends on Unit 1 method |
| 3 | Filament admin UI + feature tests | PR 1 | base = main; depends on Unit 1 column |

## Phase 1: Migration + Model Contract (unit tests first)

- [x] 1.1 RED — extend `tests/Unit/Models/FormFieldTest.php` with `getValidationRules()` cases: 8 type bases; text+min_length, text+max_length, text+pattern; number+min_value, number+max_value; email+pattern; `null` → base only; stale `min_length` on number ignored.
- [x] 1.2 GREEN — create `database/migrations/2026_06_23_000000_add_validation_rules_to_form_fields_table.php` adding `json('validation_rules')->nullable()` on `form_fields`; down drops column.
- [x] 1.3 GREEN — modify `app/Models/FormField.php`: add `'validation_rules'` to `#[Fillable]`, `'validation_rules' => 'array'` to `casts()`, and `getValidationRules(): array` per design §Interfaces.
- [x] 1.4 GREEN — modify `database/factories/FormFieldFactory.php`: add `'validation_rules' => null` to `definition()`.
- [x] 1.5 REFACTOR — run `php artisan test --filter=FormFieldTest`; all 1.1 cases green; trim duplication; confirm no other call sites broke.

## Phase 2: Public Form Enforcement (feature tests first)

- [x] 2.1 RED — extend `tests/Feature/Livewire/PublicFormTest.php` with scenarios (cite from `public-forms` spec): min_length violation rejected; max_length rejected; min_value rejected; max_value rejected; pattern violation rejected; valid submission within rules accepted; no rules means no extra enforcement.
- [x] 2.2 GREEN — modify `app/Livewire/Public/PublicForm.php` `rulesFor($field)` to `array_merge([$field->is_required ? 'required' : 'nullable'], $field->getValidationRules())`; preserve existing `Rule::in`/checkbox closure behavior.
- [x] 2.3 REFACTOR — run full `php artisan test`; 261 existing + new Phase-2 cases green; no Livewire regressions.

## Phase 3: Admin UI (feature tests first)

- [x] 3.1 RED — extend `tests/Feature/Filament/FieldBuilderRepeaterTest.php` with scenarios (cite from `form-builder` spec): min/max_length visible for text/textarea/email, hidden for select; min/max_value visible for number; invalid pattern `"["` rejected with input error; 256-char pattern rejected; rules persist and reload on edit.
- [x] 3.2 GREEN — modify `app/Filament/Resources/FormResource.php` Repeater row: append `Section::make('Validation')->columns(2)->collapsible()->compact()->columnSpanFull()` with conditional `TextInput` per `validation_rules.{min_length,max_length,min_value,max_value,pattern}`; pattern `->maxLength(255)->rule(...)` running `@preg_match('/'.$state.'/', '')`; per-type `->visible()` closures per design §Interfaces.
- [x] 3.3 REFACTOR — extract repeated type-list closure to a helper; verify create + edit pages render; run `php artisan test --filter=FieldBuilderRepeaterTest`.

## Phase 4: Finalize

- [x] 4.1 — run `php artisan test`; confirm 261 existing + new tests green; verify all proposal Success Criteria (column added, 8 type bases, UI conditional visibility, pattern compile reject, public rejects 5 rule families).
- [x] 4.2 — commit per `work-unit-commits`: (a) migration+model+factory+unit tests, (b) public-form refactor+feature tests, (c) admin UI+feature tests; conventional-commit messages; no AI attribution.
