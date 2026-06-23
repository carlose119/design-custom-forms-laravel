# Proposal: V1.1 — Form Validity Window (vigencia) & Cupo (max responses)

## Intent

Activate the three inert Fase 1 columns (`forms.opens_at`, `forms.closes_at`, `forms.max_responses`) so creators can bound the response window and cap submissions. Encuestados see distinct per-reason close messages. Closes PRD §4.3 RF-24/25, §3 US-22/23/64.

## Scope

### In Scope
- `Form` model: pure methods `validityState()`, `hasReachedCupo()`, `isOpenForSubmission()` (Carbon-injectable)
- `PublicForm` Livewire: `mount()` + `submit()` re-check vigencia + cupo; `lockForUpdate` inside transaction; auto-close on Nth response
- `FormResource`: `Section::make('Availability')` with `opens_at`, `closes_at`, `max_responses` + cross-field rule `closes_at >= opens_at`
- Blade: distinct copy + `data-testid` for `not-yet-open` / `window-closed` / `cupo-reached`; preserve `not-available` for creator-driven states
- English copy: "This form is not yet open" / "This form is closed" / "This form has reached its response limit"

### Out of Scope
- Scheduled command to auto-close expired forms (V1.2)
- Per-form customizable close copy (V2)
- Atomic `responses_count_cache` column (V2-grade)
- Locale / i18n (English only for V1.1)
- Visual notif on cupo reached (separate feature)

## Capabilities

### New Capabilities
- `form-validity`: vigencia + cupo model methods, public rejection, admin UI, cross-field validation, `lockForUpdate`. → `openspec/changes/v1-1-form-validity-cupo/specs/form-validity/spec.md`

### Modified Capabilities
- `public-forms`: adds vigencia + cupo rejection + per-reason messages. Delta ADDED `Vigencia and Cupo`. → `…/specs/public-forms/spec.md`
- `form-builder`: schema gains Availability section. Delta ADDED `Creator Availability Settings` + MODIFIED `Forward-Looking Columns` (inert → active). → `…/specs/form-builder/spec.md`

## Approach

Pure model methods (unit-tested with `Carbon::setTestNow()`). `PublicForm` is a thin renderer: ask the model, branch the view. `submit()` wraps existing flow in `DB::transaction` with `Form::lockForUpdate()->find($id)` → re-check `isOpenForSubmission()` → if cupo reached on the Nth response, `$form->close()` + reject. Admin UI is an inline `Section` on the existing form schema (Create + Edit). Cross-field validation via Filament `->rule()`. The existing `not-available` branch is preserved for `draft` / `paused` / `closed`.

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `app/Models/Form.php` | Modified | 3 pure methods |
| `app/Livewire/Public/PublicForm.php` | Modified | vigencia + cupo checks, `lockForUpdate` |
| `resources/views/livewire/public/public-form.blade.php` | Modified | per-reason branches + `data-testid` |
| `app/Filament/Resources/FormResource.php` | Modified | Availability `Section` + cross-field rule |
| `tests/Unit/Models/FormTest.php` | Modified | data-provider cases for new methods |
| `tests/Feature/Livewire/PublicFormTest.php` | Modified | per-reason render + submit + race tests |
| `tests/Feature/Filament/FormResourceTest.php` | Modified | Availability section persists + validates |
| `…/specs/form-validity/spec.md` | New | new capability spec |
| `…/specs/public-forms/spec.md` | New | delta spec |
| `…/specs/form-builder/spec.md` | New | delta spec |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| Cupo race (concurrent over-cupo) | Med | `Form::lockForUpdate()` in `DB::transaction` |
| `closes_at` stale in admin list | Low | Runtime-only; scheduled command in V1.2 |
| `Carbon::setTestNow()` leaking across tests | Low | `tearDown` / `beforeEach` reset |
| Filament v5 cross-field rule API | Low | Confirm API in `sdd-design` |
| Existing Fase 5 `not-available` testid | Low | Preserved; new testids additive |

## Rollback Plan

Revert the V1.1 commit. Remove 3 model methods, the Availability `Section`, the Blade conditionals, and the new tests. No migrations to revert (columns pre-existed since Fase 1). No data loss.

## Dependencies

- Fase 0–5 + cleanup baseline (220 tests green)
- `strict_tdd: true`, `apply.tdd: true`, `test_command: php artisan test`
- `opens_at` / `closes_at` / `max_responses` columns already nullable on `forms`

## Success Criteria

- [ ] `validityState()` returns `not_yet_open` / `open` / `window_closed` for all null / past / future combos
- [ ] `hasReachedCupo()` correct for `null` / `0` / `5`
- [ ] `isOpenForSubmission()` combines status + validity + cupo
- [ ] Public form shows "not yet open" / "closed" / "cupo reached" per reason
- [ ] Submit rejected outside vigencia; rejected when cupo reached + form auto-closes
- [ ] `lockForUpdate` prevents concurrent over-cupo
- [ ] Admin Availability section renders + persists the 3 fields
- [ ] Cross-field validation `closes_at >= opens_at` triggers when violated
- [ ] Existing `data-testid="not-available"` preserved for creator-driven states
- [ ] Strict TDD: every task RED → GREEN → REFACTOR
- [ ] `php artisan test` green (220 existing + new)
