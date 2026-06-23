# Design: V1.1 — Validaciones Avanzadas (Per-Field Validation Rules)

## Technical Approach

Add `validation_rules` JSON nullable to `form_fields` (dormant `forms.validation_rules`
untouched). Expose rule-construction as `FormField::getValidationRules(): array` —
pure method returning the type base + applicable JSON overlay keys. `rulesFor()`
becomes `[prefix, ...$field->getValidationRules()]`. In Filament, add
`Section::make('Validation')` inside the existing Repeater row with per-type
conditional inputs binding to `validation_rules.*`. Pattern stored as raw regex,
wrapped with `/` at rule-construction; admin runs the same wrap-and-`preg_match` to
reject bad regex. `strict_tdd: true` — every change has a RED test first.

## Architecture Decisions

### Decision: New JSON column on `form_fields` (Resolution A)
**Choice**: New migration adds `json('validation_rules')->nullable()` to `form_fields`.
**Alternatives**: Reuse `forms.validation_rules` as per-field map (denormalized, hard
to bind to Repeater); migrate and drop the `forms` column (overkill — never held data).
**Rationale**: Cleanest, matches existing normalized model. Dormant `forms` column
is harmless; deprecation is a follow-up.

### Decision: `FormField::getValidationRules(): array` model method
**Choice**: Pure method returns type base + applicable overlays. `rulesFor()` → 3 lines.
**Alternatives**: Inline in `rulesFor()` (8-arm match would grow to 13+, not
unit-testable without Livewire); static helper (overkill for ~20 lines).
**Rationale**: Single source of truth, pure → unit-testable; matches Fase 2 decision
#7 (rules come from `FormField` records).

### Decision: Flat JSON shape
**Choice**: `{"min_length": N, "max_length": N, "min_value": N, "max_value": N, "pattern": "..."}`.
**Alternatives**: Nested by type (redundant — type already on column); Laravel rule
strings array (bypasses type safety, explodes admin UX).
**Rationale**: Mirrors existing `options` flat shape; binds cleanly to Filament
`validation_rules.*`; per-type visibility prevents cross-type contamination.

### Decision: Inline conditional inputs in existing Repeater
**Choice**: `Section::make('Validation')->columns(2)->collapsible()->compact()` inside
the Repeater (mirrors `Section::make('Availability')` from V1.1 form-validity-cupo).
Gated by `->visible(fn (Get $get) => in_array($get('type'), [...], true))`.
**Alternatives**: Tabs/Wizard per row (multiplies nav, brittle tests); separate page
per field (breaks single-edit-page model).
**Rationale**: Matches `options` visibility pattern (line 131 of `FormResource`);
collapsed by default keeps the default-edit row readable.

### Decision: Raw regex, wrapped with `/` at rule-build + admin compile check
**Choice**: Stored verbatim; `getValidationRules()` wraps as `'regex:/'.$pattern.'/'`.
Admin input uses `->maxLength(255)` + `->rule()` closure running
`@preg_match('/'.$v.'/', '')`.
**Alternatives**: Pre-defined pattern dropdown (V1.2); fully delimited pattern stored
verbatim (confusing for non-developers).
**Rationale**: One source of truth for the wrap; admin + public run the same wrap;
255-char cap + compile check mitigate catastrophic backtracking.

### Decision: `PublicForm::rulesFor()` refactor (no behavior change)
**Choice**: Replace inline `match` with `array_merge([$prefix], $field->getValidationRules())`.
**Alternatives**: Keep inline + append overlay rules (duplication, 13+ arm match).
**Rationale**: Model method produces the same type base as today's inline logic
(string/email/numeric/date + `Rule::in`/closure for choice types). No regression
in 261 existing tests.

### Decision: Stale JSON keys ignored (not auto-cleared)
**Choice**: `getValidationRules()` only applies keys relevant to current type; stale
keys silently ignored.
**Alternatives**: Auto-clear on type change in the model (stateful side effect);
auto-clear in Repeater (UI coupling).
**Rationale**: Stateless; no extra write on type change. Auto-clear is V1.2 polish.

## Data Flow

```
Creator (Filament)                    Encuestado (Public Livewire)
─────────────────────                 ────────────────────────────
Repeater row (type=text,               GET /f/{slug}
  validation_rules: {min=3,           mount() → Form + fields
  max=100, pattern=…})                submit() → rules()
FormResource dot-path                     foreach field:
  validation_rules.* → cast array         $rules["data.field_{id}"] =
save() → DB                                 [prefix, ...$field->getValidationRules()]
  form_fields.validation_rules           $field->getValidationRules()
    = '{"min_length":3,...}'              → type base + applicable overlays
                                       Validator → @error in blade on fail
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `database/migrations/2026_06_23_000000_add_validation_rules_to_form_fields_table.php` | Create | `Schema::table('form_fields', fn (Blueprint $t) => $t->json('validation_rules')->nullable())`; down drops column. |
| `app/Models/FormField.php` | Modify | Add `'validation_rules'` to `#[Fillable(...)]`; add `'validation_rules' => 'array'` to `casts()`; add `getValidationRules(): array` (skeleton below). |
| `database/factories/FormFieldFactory.php` | Modify | Add `'validation_rules' => null` to `definition()` default. |
| `app/Livewire/Public/PublicForm.php` | Modify | `rulesFor($field)` → `array_merge([$field->is_required ? 'required' : 'nullable'], $field->getValidationRules())`. |
| `app/Filament/Resources/FormResource.php` | Modify | Append `Section::make('Validation')` inside `Repeater::make('fields')` schema with conditional TextInputs + `->maxLength(255)` + admin compile check. |
| `tests/Unit/Models/FormFieldTest.php` | Modify | Add `getValidationRules()` cases: all 8 type bases, every overlay family, `null`, stale-key ignored. |
| `tests/Feature/Livewire/PublicFormTest.php` | Modify | Add min/max_length, min/max_value, pattern violation + valid-within-rules + no-rules cases. |
| `tests/Feature/Filament/FieldBuilderRepeaterTest.php` | Modify | Add per-type visibility + pattern compile-rejection + 256-char cap + persistence. |

## Interfaces / Contracts

```php
// app/Models/FormField.php
public function getValidationRules(): array
{
    $base = match ($this->type) {
        FormFieldType::Text, FormFieldType::Textarea => ['string'],
        FormFieldType::Email => ['email'],
        FormFieldType::Number => ['numeric'],
        FormFieldType::Date => ['date'],
        FormFieldType::Radio, FormFieldType::Select => [Rule::in(array_keys($this->options ?? []))],
        FormFieldType::Checkbox => ['array', /* per-value in-closure as today */],
        default => ['string'],
    };
    $r = $this->validation_rules ?? [];
    $overlays = [];
    if (in_array($this->type, [FormFieldType::Text, FormFieldType::Textarea, FormFieldType::Email], true)) {
        if (isset($r['min_length']))  $overlays[] = 'min:'.$r['min_length'];
        if (isset($r['max_length']))  $overlays[] = 'max:'.$r['max_length'];
        if (! empty($r['pattern']))   $overlays[] = 'regex:/'.$r['pattern'].'/';
    }
    if ($this->type === FormFieldType::Number) {
        if (isset($r['min_value'])) $overlays[] = 'min:'.$r['min_value'];
        if (isset($r['max_value'])) $overlays[] = 'max:'.$r['max_value'];
    }
    return [...$base, ...$overlays];
}
```

```php
// app/Filament/Resources/FormResource.php — inside the Repeater schema
Section::make('Validation')->columns(2)->collapsible()->compact()->columnSpanFull()
    ->schema([
        TextInput::make('validation_rules.min_length')->numeric()->minValue(0)
            ->visible(fn (Get $get) => in_array($get('type'),
                [FormFieldType::Text->value, FormFieldType::Textarea->value, FormFieldType::Email->value], true)),
        TextInput::make('validation_rules.max_length')->numeric()->minValue(0)
            ->visible(/* same closure as min_length */),
        TextInput::make('validation_rules.min_value')->numeric()
            ->visible(fn (Get $get) => $get('type') === FormFieldType::Number->value),
        TextInput::make('validation_rules.max_value')->numeric()
            ->visible(fn (Get $get) => $get('type') === FormFieldType::Number->value),
        TextInput::make('validation_rules.pattern')->maxLength(255)
            ->visible(fn (Get $get) => in_array($get('type'),
                [FormFieldType::Text->value, FormFieldType::Textarea->value, FormFieldType::Email->value], true))
            ->rule(fn ($state) => ($state === null || $state === '' || @preg_match('/'.$state.'/', '') !== false)
                ? [] : [Rule::regex('/'.$state.'/')]),
    ]),
```

## Testing Strategy (Strict TDD, RED first)

| Layer | What to Test | Approach |
|-------|-------------|----------|
| Unit | `getValidationRules()`: all 8 type bases; text+min_length, text+max_length, text+pattern, number+min_value, number+max_value, email+pattern; `null` → base only; stale keys ignored (number+stale `min_length`). | `FormField::factory()->make([...])` (no DB — pure method). |
| Feature | Public submit rejected on min_length, max_length, min_value, max_value, pattern violation; valid-within-rules accepted; `null` rules → no extra errors. | `Livewire::test(PublicForm::class, [...])->set(...)->call('submit')->assertHasErrors([...])` / `assertHasNoErrors()`. |
| Feature | Repeater: length/pattern visible for `text\|textarea\|email`, hidden for `select`; range visible for `number`; invalid pattern rejected; 256-char pattern rejected; rules persist and reload. | `Livewire::actingAs($creator)->test(CreateForm::class)->fillForm([...])->assertFormFieldVisible/Hidden(...)`; `->call('create')->assertHasFormErrors([...])`; reload via `EditForm`. |

## Migration / Rollout

Single additive nullable migration. No data migration — dormant `forms.validation_rules`
untouched. Rollback = `php artisan migrate:rollback` (drops nullable column; no data
loss). No feature flag. ~250 changed lines, under 400-line PR review budget.

## Open Questions

- None. All six product decisions from exploration resolved (A / flat / inline /
  model method / bare regex / date V1.1-inert).
