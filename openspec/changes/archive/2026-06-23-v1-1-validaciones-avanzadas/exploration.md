# Exploration: V1.1 — Validaciones Avanzadas (per-field validation rules)

Exploration for change `v1-1-validaciones-avanzadas` (PRD §4.2 RF-15; §3 US-15).
Implements per-field validation rules (string length, numeric range, regex pattern) that
the creator can configure in the Filament builder and that the public Livewire form
enforces server-side on submit.

## 0. CRITICAL CORRECTION TO THE EXPLORATION PROMPT

The orchestrator's prompt assumed `validation_rules` was already a JSON column on the
`form_fields` table (added in Fase 1, ready to be wired to behavior in V1.1). This is
**not** the case in the committed Fase 1 code:

- `validation_rules` JSON nullable exists on the **`forms` table** (migration
  `2026_06_18_000000_create_forms_table.php:23`, model `Form` fillable + array cast at
  `app/Models/Form.php:17,213`), not on `form_fields`.
- The `form_fields` table (`2026_06_18_000001_create_form_fields_table.php`) and
  `FormField` model (`app/Models/FormField.php`) have **no** `validation_rules` column,
  fillable entry, or cast.

This is consistent with the Fase 1 design decision (#259, row "Forward columns"):
"Forward columns: `validation_rules`/`opens_at`/`closes_at`/`max_responses` nullable
now, inert" — added to `forms` to avoid an ALTER later. But US-15 calls for **per-field**
rules (length on a specific text field, range on a specific number field, pattern on a
specific email field), and the data model has no per-field home for them.

This is the FIRST product decision the orchestrator must surface in the proposal
round (see "Open Product Decisions" §5 below). Three resolutions are possible:

| # | Resolution | Migration cost | Spec cost | Data-model fit |
|---|------------|---------------|-----------|---------------|
| A | Add a new `validation_rules` JSON nullable to `form_fields` via V1.1 migration; leave the dormant `forms.validation_rules` column untouched | +1 small migration, +1 column, +1 cast | Update `form-builder` spec to MODIFY the `FormField Model` requirement to include `validation_rules`; update `Forward-Looking Columns` to clarify the `forms` column is now superseded for this purpose | Cleanest, matches PRD §7 normalized |
| B | Reuse the existing `forms.validation_rules` column as a per-field map keyed by field id or field key (`{"3": {"min_length": 3}, "name": {"min_length": 3}}`) | 0 | MODIFY the `Forward-Looking Columns` requirement to describe the map shape; the `FormField Model` requirement stays unchanged | Denormalized; one big JSON map on the form does not match the Repeater binding pattern; harder to test |
| C | Data-migrate the existing `forms.validation_rules` into per-row data on a new `form_fields.validation_rules` column, then drop the `forms` column | High (destructive; data shape was never defined, so there is no real data to migrate) | Same as A | Cleanest long-term, but overkill for a column that has never held real data |

**Recommended: A.** Lowest risk, lowest churn, matches the normalized model the rest
of the codebase uses, and the dormant `forms.validation_rules` column can be deprecated
in a follow-up. The orchestrator must confirm A vs B vs C in the proposal round.

The rest of this exploration assumes Resolution A (new column on `form_fields`).

## Current State

Verified from the actual committed code (Fase 0–5 + V1.1 form-validity-cupo baseline):

- **`app/Models/FormField.php`** — `#[Fillable(['form_id', 'type', 'label', 'key',
  'help_text', 'is_required', 'options', 'sort_order'])]`. Casts: `type → FormFieldType`,
  `options → array`, `is_required → boolean`. No `validation_rules` cast, no
  `getValidationRules()` method. The `creating` event auto-generates a unique `key`
  from the label.
- **`app/Livewire/Public/PublicForm.php`** — `rules()` (line 111) iterates
  `$this->form->fields` and calls `rulesFor($field)` (line 231) per field. The current
  per-type rule set is: `text/textarea→['string']`, `email→['email']`, `number→
  ['numeric']`, `date→['date']`, `radio/select→[Rule::in($optionKeys)]`, `checkbox→
  ['array' + closure per-value in $optionKeys]`, default→`['string']`. The
  `required|nullable` prefix is prepended based on `$field->is_required`. The method
  is the only place the per-field rule set is constructed; `$data` is keyed by
  `data.field_{id}`.
- **`app/Filament/Resources/FormResource.php`** — `form()` schema (line 51) has a
  Repeater for `fields` with: `Select` for `type`, `TextInput` for `label`, `TextInput`
  for `key`, `Textarea` for `help_text`, `Toggle` for `is_required`, and a `KeyValue`
  for `options` with `->visible(fn (Get $get) => FormFieldType::hasOptionsFromValue(
  $get('type')))` (line 131). No inputs for `validation_rules` of any kind.
- **`app/Enums/FormFieldType.php`** — 8 backed-enum cases (`text|textarea|email|
  number|radio|checkbox|select|date`). `hasOptions(): bool` returns true for the three
  choice types. `hasOptionsFromValue()` accepts both raw strings and the enum
  instance. The closure at FormResource line 131 uses the static method to handle the
  Repeater's pre-enum-cast state.
- **`database/migrations/2026_06_18_000000_create_forms_table.php`** — `validation_rules
  json nullable` is at line 23 (see §0 above).
- **`database/migrations/2026_06_18_000001_create_form_fields_table.php`** — no
  `validation_rules` column. The migration lists only: id, form_id, type, label, key,
  help_text, is_required, options, sort_order, timestamps.
- **`resources/views/livewire/public/public-form.blade.php`** — one input per type
  with `@error($inputKey)` rendering the error message; the validation error block is
  generic and requires no change for V1.1 (the existing UI displays the new rules'
  errors automatically).
- **`tests/Feature/Livewire/PublicFormTest.php`** — covers the Fase 2 dynamic
  validation (invalid email, missing required, out-of-options, checkbox array). Each
  test uses `Livewire::test(PublicForm::class, ['slug' => …])`, `RateLimiter::clear(…)`
  in `beforeEach`, and `Livewire::test(...)->set("data.field_{$id}", …)->call('submit')
  ->assertHasErrors(["data.field_{$id}"])`. This is the exact pattern V1.1 must extend.
- **`tests/Feature/Filament/FieldBuilderRepeaterTest.php`** — covers add/reorder/edit/
  delete/conditional-options. The conditional-options tests (`assertFormFieldVisible(
  'fields.0.options')`, `assertFormFieldHidden(...)`) are the exact pattern V1.1
  must extend for per-type conditional validation inputs.
- **`database/factories/FormFieldFactory.php`** — `definition()` returns the 8-column
  payload (no `validation_rules`). Adding a new column to the migration requires
  adding it here too, defaulting to `null`.
- **`openspec/config.yaml`** — `strict_tdd: true`, `apply.tdd: true`,
  `verify.test_command: php artisan test`. Strict RED-GREEN-REFACTOR is mandatory;
  the new model method and the new admin inputs must each have a test written first.
- **Existing PRD anchors** — RF-15 ("Reglas de validación por campo"), US-15
  ("longitud mín/máx, rango numérico, patrón"). No copy in the PRD specifies the
  exact rule set per type or the UX of the admin inputs (must be decided in proposal).
- **Existing spec anchors** — `openspec/specs/public-forms/spec.md` has a
  `Dynamic Validation (RF-31/32)` requirement (Fase 2) that must be MODIFIED to add
  the new rules. `openspec/specs/form-builder/spec.md` has a `FormField Model`
  requirement that must be MODIFIED to add `validation_rules` to the model and a new
  `Per-Field Validation Rules` requirement covering the admin UI.

## Affected Areas

- **`app/Models/FormField.php`** — add `validation_rules` to the `#[Fillable(...)]`
  attribute, add `'validation_rules' => 'array'` to `casts()`, and add a
  `getValidationRules(): array` method that returns the full type-specific rule set
  (string/email/numeric/date + options for choice types). Pure function, unit-testable
  without Livewire.
- **`database/migrations/2026_06_XX_00000X_add_validation_rules_to_form_fields.php`** —
  new migration adding `json('validation_rules')->nullable()` to `form_fields`. Use
  the next date in the `2026_06_XX_*` series; do not touch the Fase 1 migration.
- **`database/factories/FormFieldFactory.php`** — add `'validation_rules' => null` to
  the `definition()` so the new column has a default.
- **`app/Livewire/Public/PublicForm.php`** — `rulesFor($field)` calls
  `$field->getValidationRules()` (returns the type-specific base set) and still
  prepends `required|nullable` based on `is_required`. No other change.
- **`app/Filament/Resources/FormResource.php`** — extend the `Repeater` schema with
  per-type conditional inputs for the rules. Recommended shape:
  - `TextInput::make('validation_rules.min_length')` — `numeric`, `minValue(0)`,
    visible for `text|textarea|email`, `columnSpan(1)`.
  - `TextInput::make('validation_rules.max_length')` — same visibility.
  - `TextInput::make('validation_rules.min_value')` — `numeric`, visible for `number`.
  - `TextInput::make('validation_rules.max_value')` — `numeric`, visible for `number`.
  - `TextInput::make('validation_rules.pattern')` — string, visible for
    `text|textarea|email`, with admin-side validation that the string compiles as a
    regex (Laravel `Rule::regex('/'.$value.'/')` or a custom rule object).
  Each input uses the `validation_rules.*` dot-path binding so Eloquent's array cast
  stores the keys as a JSON map on save.
- **`openspec/specs/public-forms/spec.md`** — MODIFY the `Dynamic Validation (RF-31/
  32)` requirement: add per-type scenarios for `min_length`, `max_length`, `min_value`,
  `max_value`, and `pattern`. Keep the existing scenarios (invalid email, missing
  required, out-of-options, checkbox array).
- **`openspec/specs/form-builder/spec.md`** — MODIFY `FormField Model` to include
  `validation_rules` (JSON) in the model. ADD a new `Per-Field Validation Rules`
  requirement covering the admin UI: which inputs are visible per type, that the
  inputs bind to `validation_rules.*` on the model, that the pattern input validates
  regex syntax at save time, and that null is the default.
- **`tests/Unit/Models/FormFieldTest.php`** — add cases for `getValidationRules()`
  with: (a) all 8 types, asserting the base rule for each; (b) per-type overlays
  (text+min_length, text+max_length, text+pattern, number+min_value, number+max_value,
  email+pattern); (c) null/empty `validation_rules` returns only the base rules.
  Pure unit, no Livewire, no DB (or use factories if the cast is in play).
- **`tests/Feature/Livewire/PublicFormTest.php`** — add cases for "min_length
  violated", "max_length violated", "min_value violated", "max_value violated",
  "pattern violated", "no validation_rules means no extra rules" — all use the
  existing `Livewire::test(PublicForm::class, ['slug' => …])->set(...)->call('submit')
  ->assertHasErrors(...)` pattern.
- **`tests/Feature/Filament/FieldBuilderRepeaterTest.php`** — add cases for
  "validation rules inputs visible for text", "hidden for select", "numeric range
  inputs visible for number", "pattern input persisted on save", "invalid pattern
  rejected with form error".

## Approaches

### 1. Per-field `validation_rules` JSON shape

| Approach | Shape | Pros | Cons | Queryability |
|----------|-------|------|------|--------------|
| **A. Flat object** | `{"min_length": 3, "max_length": 100, "min_value": 0, "max_value": 100, "pattern": "^[A-Z]+$"}` | Simple; only the relevant keys are present; trivially merged into the rule chain; Laravel's `Rule::in` for options still works alongside; matches the existing `options` JSON shape (also flat) | A field with `min_value` and `min_length` both set is not technically valid (e.g. text vs number), but the Repeater visibility prevents that path | Eloquent: `$field->validation_rules['min_length'] ?? null`. SQL: `JSON_EXTRACT(validation_rules, '$.min_length')` (MariaDB 10.2+); not needed for V1.1 queries |
| **B. Nested by type** | `{"string": {"min": 3, "max": 100}, "numeric": {"min": 0, "max": 100}, "pattern": "^[A-Z]+$"}` | Self-documenting; the rule set per type is grouped | Two keys (`min`/`max`) collide with cross-type meaning; harder to read in admin UI; the Repeater cannot bind to `validation_rules.string.min` cleanly while switching type; the type is already known via the form-field's `type` column, so the grouping is redundant | Slightly worse for ad-hoc reads |
| **C. Laravel rules as a serialized array of rule strings** | `{"rules": ["min:3", "max:100", "regex:/^[A-Z]+$/"]}` | Mirrors what Livewire already builds; could in principle be appended to the rule chain as-is | Bypasses type safety (any string allowed); admin UI would need a "rule builder" picker, which is a much bigger UX surface; US-15 lists three specific rule families (length, range, pattern), not an open rule editor | Decent; `JSON_CONTAINS` for filter |

**Recommendation: A (flat).** Lowest schema cost, matches the existing `options` JSON
shape, the Repeater binds to `validation_rules.*` cleanly via Filament's dot-path
binding, and the per-type visibility in the admin UI ensures only the relevant keys
land in the column. The other two approaches either add indirection (B) or explode
the admin UX (C).

### 2. Admin UI for setting the rules

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Inline conditional inputs in the existing Repeater** (e.g. `TextInput::make('validation_rules.min_length')->visible(fn (Get $get) => in_array($get('type'), ['text','textarea','email'], true))`) | One place; matches the existing `options` conditional visibility pattern (line 131 of FormResource); trivially testable with `assertFormFieldVisible` / `assertFormFieldHidden` per type; no new pages, no new routes; per-type visibility is automatic | Clutters the Repeater row when a field's type is selected; needs a small "Validation" subsection (Section/Fieldset) inside the Repeater to group the inputs and a "Validation rules" label | Low |
| **B. A separate "Validation" tab/Step on the Repeater** (Filament `Tabs` or `Wizard` inside the row) | Tidier; clean visual separation | Repeater rows are individual; tabs per row multiply the navigation; the type-change already drives visibility elsewhere, so the "switch tabs" UX adds friction; harder to test (Filament's `assertFormFieldVisible` works, but the multi-tab path is more brittle) | Medium |
| **C. A separate "Validation" page per field** | Cleanest per-field editor | Adds a route + Livewire action; breaks the "everything in one edit page" mental model the team has kept since Fase 1; creator has to navigate field-by-field | High |

**Recommendation: A.** Wraps the new inputs in a `Section::make('Validation')->columns(2)
->collapsible()->compact()` inside the Repeater schema, mirroring the `Section::make(
'Availability')` pattern added in V1.1 form-validity-cupo. The Section is collapsed
by default so the default-edit row stays readable. Per-type `->visible()` closures
follow the exact same pattern as `options` (line 131). Tests extend the existing
`assertFormFieldVisible` / `assertFormFieldHidden` pattern from
`FieldBuilderRepeaterTest`.

### 3. Where the rule-construction logic lives

| Approach | Pros | Cons | Testability |
|----------|------|------|-------------|
| **A. Model method** `FormField::getValidationRules(): array` returns the full per-type rule set (string/email/numeric/date + options + the per-field `validation_rules` JSON overlays). `PublicForm::rulesFor($field)` prepends `required|nullable` and calls the model method. | Single source of truth; pure function, unit-testable in `tests/Unit/Models/FormFieldTest.php` without Livewire; admin surface could reuse the same method to show a "rules summary" in a future iteration; symmetric with the Fase 2 design (#269 decision 7: "Dynamic rules() per-field from `FormField` records") | One method on the model to maintain; the Livewire layer becomes a thin wrapper | High |
| **B. Inline in `PublicForm::rulesFor($field)`** (current style, extended) | One fewer method; the logic is close to where it is used | The match expression already has 8 arms (text/textarea/email/number/date/radio/select/checkbox); adding per-field overlay arms for 5 new inputs makes it 13+ arms; not directly testable (must go through Livewire); admin surface cannot reuse it | Low |
| **C. Static helper class** `FieldValidationRuleBuilder::for($field): array` | Pure, testable, no model bloat | Another class for a 20-line function; the model is the natural owner of "what rules apply to me" | Medium |

**Recommendation: A.** Matches the Fase 2 design intent (decision 7: rules come from
the `FormField` record), keeps the Livewire component a thin renderer, and gives the
unit-test layer a pure function to drive RED-GREEN. The method is short: type match
for the base rule, then a small loop over `validation_rules` to append the overlays
(`min_length`→`'min:N'`, `max_length`→`'max:N'`, `min_value`→`'min:N'`,
`max_value`→`'max:N'`, `pattern`→`'regex:/'.$pattern.'/'`).

### 4. Pattern storage format (regex delimiters)

| Approach | Pros | Cons | UX |
|----------|------|------|-----|
| **A. Store as a bare regex string (no delimiters); wrap with `/` at rule-build time** (e.g. user types `^[A-Z]{3}-\d+$`, stored verbatim, applied as `'regex:/^[A-Z]{3}-\d+$/'`) | Clean admin UX — the user types the regex without worrying about delimiters; admin-side validation can wrap and run `preg_match` (or `Rule::regex('/'.$value.'/')`) to catch malformed input; matches Laravel's `Rule::regex('/.../')` style | Two sources of truth for the delimiter (the builder + the validator); the user cannot use flags (`i`, `m`) — accept this as a V1.1 limit | Simple |
| **B. Store with delimiters (e.g. user types `/^[A-Z]+/i`, stored verbatim)** | One source of truth | The user has to know about delimiters and flags; admin-side validation is more permissive; Laravel's `Rule::regex` accepts a fully-delimited pattern, so the rule builder just appends it | Confusing for non-developer creators |
| **C. Pre-defined patterns** (dropdown of "Letters only", "Alphanumeric", "Phone number", "Custom…") | No regex knowledge required | A V1.1 catalog is opinionated and may not cover real use cases; a "Custom" option then reintroduces regex; defers a real decision | Pre-defined only is limiting; custom+predefined is twice the work |

**Recommendation: A (bare regex, wrapped at build time, with admin-side validation
that wraps the same way to catch malformed input before save).** Matches the PRD's
"patrón" framing literally and keeps the admin input one line of text. A small set
of pre-defined patterns is a clean V1.2 follow-up (not in V1.1 scope). The
admin-side validator uses Laravel's `Rule::regex('/'.$value.'/')` — if the rule
throws or returns false, the input is rejected with a localized "invalid pattern"
error before the form persists.

### 5. Which rules apply to which types

Per PRD US-15: "longitud mín/máx, rango numérico, patrón". Mapping:

| Field type | `min_length` | `max_length` | `min_value` | `max_value` | `pattern` |
|------------|--------------|--------------|-------------|-------------|-----------|
| text       | ✓            | ✓            | —           | —           | ✓         |
| textarea   | ✓            | ✓            | —           | —           | ✓         |
| email      | ✓            | ✓            | —           | —           | ✓         |
| number     | —            | —            | ✓           | ✓           | —         |
| date       | — (V1.1)     | — (V1.1)     | — (V1.1)    | — (V1.1)    | — (V1.1)  |
| radio      | —            | —            | —           | —           | —         |
| checkbox   | —            | —            | —           | —           | —         |
| select     | —            | —            | —           | —           | —         |

**Recommendation: text/textarea/email share the same three inputs; number has its
own pair; date is V1.1-inert (current `date` rule already validates the format; a
min/max date range is a V2 concern unless the orchestrator/user explicitly pulls it
in).** The `options`-based choice types do not get any new inputs — the existing
`Rule::in($optionKeys)` already covers their validation surface. The Repeater's
`->visible()` closures encode this matrix in one place.

### 6. Strict TDD implications

`strict_tdd: true` and `apply.tdd: true` apply. The test surface splits cleanly:

- **Unit (`tests/Unit/Models/FormFieldTest.php`)** — `getValidationRules()` RED tests
  first: every type, every overlay key, null/empty, and the combination "type=text +
  min_length=3 + max_length=100 + pattern=…" asserts the exact rule chain. The
  function is pure, so the test is a one-liner per case. GREEN by adding the method.
- **Feature (`tests/Feature/Livewire/PublicFormTest.php`)** — one test per overlay
  scenario: `min_length` violated, `max_length` violated, `min_value` violated,
  `max_value` violated, `pattern` violated, and the "no validation_rules → no extra
  rules" negative case. The pattern follows the existing "Invalid email rejected"
  test (line 107) and "Required missing rejected" (line 126). The "valid within
  rules" positive case extends the existing "valid submit accepted" coverage
  (line 69).
- **Feature (`tests/Feature/Filament/FieldBuilderRepeaterTest.php`)** — visibility
  tests: `validation_rules.min_length` visible for `text|textarea|email`, hidden
  for `select`; `validation_rules.min_value` visible for `number`, hidden for `text`;
  `validation_rules.pattern` visible for `text|textarea|email`; `pattern` rejected
  when the value is not a valid regex; `validation_rules.*` persists on save and
  reloads correctly. The pattern follows the existing "shows the options editor
  for a choice field" / "hides the options editor for a text field" tests (line
  116 and 130).

No existing test is deleted or modified. The Fase 2 dynamic-validation tests stay
intact; the V1.1 tests are additive.

## Recommendation

Adopt the following combination:

1. **Resolution A** for the data-model question (new `validation_rules` JSON nullable
   on `form_fields`; the existing `forms.validation_rules` column is left dormant
   and may be deprecated in a follow-up). The orchestrator MUST surface this in the
   proposal round — the prompt's premise that the column already existed on
   `form_fields` is incorrect.
2. **JSON shape: flat object** (Approach 1-A) — `{"min_length": 3, "max_length": 100,
   "min_value": 0, "max_value": 100, "pattern": "..."}`. Per-type visibility in the
   admin UI prevents cross-type contamination.
3. **Admin UI: inline conditional inputs wrapped in a `Section::make('Validation')`
   inside the existing Repeater** (Approach 2-A), with `->visible()` per type per
   the matrix in §5. Collapsed by default to keep the default-edit row readable.
4. **Validation logic: `FormField::getValidationRules(): array`** (Approach 3-A) —
   pure, unit-testable, single source of truth. `PublicForm::rulesFor($field)`
   becomes a 3-line wrapper: prefix `required|nullable`, call the method.
5. **Pattern: bare regex, wrapped with `/` at rule-build time** (Approach 4-A),
   validated admin-side via `Rule::regex('/'.$value.'/')` so a malformed pattern
   fails the save with a localized error before it ever reaches the public form.
6. **Per-type rule matrix: text/textarea/email → length + pattern; number → range;
   everything else → none** (per §5). Date range is V1.1-inert; defer to V2 unless
   the orchestrator/user explicitly pulls it in.
7. **Strict TDD**: RED unit tests for `getValidationRules()` first (every type, every
   overlay, null/empty), RED feature tests for the public-form rejection scenarios
   next, RED feature tests for the Filament visibility and persistence scenarios
   last. GREEN by implementing. Refactor only after all tests pass.

The recommended combination stays under the 400-line PR review budget: the
exploration counts (a) the new migration (~5 lines), (b) the `FormField` model
changes (~30 lines including `getValidationRules`), (c) the Repeater extension
(~25 lines of inputs + closures), (d) the `PublicForm::rulesFor` refactor
(~5 lines net change), (e) the test additions (~120 lines across unit + 2 feature
files), (f) the spec changes (~60 lines of delta spec across two specs). Total:
~250 lines. No chained PRs required.

## Risks

- **Wrong-premise risk**: the prompt assumed `validation_rules` already lived on
  `form_fields`. The V1.1 change must add the column. If the user/orchestrator
  prefers Resolution B or C, the change scope changes (B: no migration but a
  denormalized data model; C: data migration). **Mitigation**: surface §0 as the
  first product decision in the proposal round.
- **Pattern DoS / catastrophic regex**: a malicious creator could enter a regex with
  catastrophic backtracking (e.g. `(a+)+$`). PHP's `preg_match` runs in the
  request thread; a pathological pattern can hang a submission. **Mitigation**:
  V1.1 limit pattern length to 255 chars (cheap `->maxLength(255)` on the input)
  and use a per-request `set_time_limit`/PCRE backtrack limit if available.
  A regex allowlist / "predefined patterns" follow-up is V1.2.
- **Pattern compile error at submit time**: a pattern that compiled when the creator
  saved it (admin-side `Rule::regex`) but errors at public submit time (e.g. the
  rule builder used a different delimiter) would surface as a 500 to the
  encuestado. **Mitigation**: same wrap-with-`/` logic in both places, plus a unit
  test that asserts the wrapped rule string is exactly what the admin validator
  tested.
- **`max_length` and `min_length` are character counts, not byte counts**: PHP's
  `Str::length` vs `mb_strlen`. For Laravel's `min`/`max` validation rules, the
  default is byte-aware (`mb_strlen` is used when the `mbstring` extension is
  present, which is the default in modern PHP). **Mitigation**: rely on Laravel's
  default behaviour; add a unit test that submits a 4-byte UTF-8 string and
  asserts it counts as N characters (not 4×N bytes). If a creator complains
  about "10 chars counted as 4", the answer is "Laravel's default; we can swap to
  grapheme count in a V1.2".
- **Strict TDD on a public component**: easy to write only feature tests and couple
  the model method to Livewire. **Mitigation**: `getValidationRules()` is pure
  (no request, no response); the unit tests cover it; the feature tests only
  exercise the Livewire integration.
- **Repeater state on type change**: when a creator changes a field's `type` from
  `text` to `number` in the builder, the previously-set `min_length` is now
  irrelevant but remains in the JSON. **Mitigation**: the rule builder at submit
  time simply ignores keys that do not apply to the current type; the admin UI
  does not auto-clear stale keys. Auto-clear is a V1.2 polish.
- **Cross-creator isolation** is unaffected by the new column (per-creator data is
  already scoped via `FormResource::getEloquentQuery()`). No new policy.
- **No new dashboard / list surface** is required; the response count column and
  the per-form responses manager are unchanged. No regression in Fase 3/4 surfaces.
- **`forms.validation_rules` column remains dormant**: harmless (nullable, no
  reads), but worth a one-line deprecation note in a future change. Tracked as a
  follow-up, not a V1.1 deliverable.

## Open Product Decisions (surface in proposal round)

1. **Data-model resolution** — Resolution A (new `form_fields.validation_rules`
   column, `forms.validation_rules` left dormant) is recommended. Confirm A vs B
   (reuse `forms.validation_rules` as a per-field map) vs C (data-migrate the
   `forms` column and drop it). The prompt's premise was incorrect; this is the
   first decision the orchestrator MUST surface.
2. **JSON shape** — flat object (recommended) vs nested-by-type. Recommended for
   the Repeater binding and the existing `options` shape. Confirm.
3. **Rule-to-type matrix** — confirm the matrix in §5. In particular: should
   `date` get min/max date rules in V1.1 (PRD only mentions length, range,
   pattern) or stay V1.1-inert and defer to V2? Recommended: V1.1-inert.
4. **Pattern format** — bare regex wrapped with `/` at rule-build time
   (recommended) vs fully-delimited pattern stored verbatim vs pre-defined
   pattern picker. Recommended: bare regex with admin-side `Rule::regex`
   validation.
5. **`forms.validation_rules` future** — leave dormant (recommended, with a
   deprecation note in a follow-up) vs drop it now (data migration) vs mark it
   deprecated via a comment-only change. Recommended: leave dormant, deprecate
   later.
6. **Locale of new admin inputs and new public error messages** — English
   (recommended, matches the existing `not available` copy and the rest of the
   app) vs Spanish (matches the PRD's primary language). The codebase convention
   is English UI strings; recommend English.

## Ready for Proposal

**Yes, conditionally.** Exploration is complete and the recommended combination is
concrete enough to drive a delta spec, design, and strict-TDD task list. The first
proposal-question MUST be the data-model resolution in §0/§5-1 — the prompt's
premise that `validation_rules` was already on `form_fields` is wrong, and the
choice between Resolution A / B / C changes the migration scope, the spec delta,
and the data shape. Once the orchestrator gets the user's answer, the remaining
five product decisions in §5 can be confirmed in a single round and
`sdd-propose` can lock the approach.

Estimated scope with Resolution A: ~250 changed lines (migration + model + Repeater
extension + Livewire refactor + tests + spec deltas), under the 400-line PR review
budget — no chained PRs required.
