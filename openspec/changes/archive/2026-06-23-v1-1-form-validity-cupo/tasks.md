# Tasks: V1.1 — Form Validity Window (vigencia) & Cupo (max responses)

## Review Workload Forecast

Estimated 250–350 changed lines across 7 modified files (0 new). Single PR. Delivery strategy: `ask-always`. Chain strategy: `stacked-to-main` (cached).

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

## Phase 1: Model methods (RED → GREEN → REFACTOR)

- [x] 1.1 RED: extend `tests/Unit/Models/FormTest.php` with data-provider covering `validityState()` (null/future/past opens_at and closes_at combos) — assert enum per scenario.
- [x] 1.2 RED: extend `tests/Unit/Models/FormTest.php` with data-provider covering `hasReachedCupo()` (null, 0, count<max, count==max, count>max) using `Response::factory()->for($form)`.
- [x] 1.3 RED: extend `tests/Unit/Models/FormTest.php` with scenarios for `isOpenForSubmission()` — true only when status=published AND window=open AND cupo not reached (all negatives covered).
- [x] 1.4 GREEN: add `validityState(): string`, `hasReachedCupo(): bool`, `isOpenForSubmission(): bool` to `app/Models/Form.php` per design §Interfaces.
- [x] 1.5 REFACTOR: reset `Carbon::setTestNow()` in `setUp`/`tearDown`; dedupe factory calls in tests.

## Phase 2: Public form vigencia + cupo (RED → GREEN → REFACTOR)

- [x] 2.1 RED: in `tests/Feature/Livewire/PublicFormTest.php` — render cases: `not_yet_open` shows `[data-testid="not-yet-open"]`; `window_closed` shows `[data-testid="window-closed"]`; `cupo_reached` shows `[data-testid="cupo-reached"]`; paused keeps `[data-testid="not-available"]` (public-forms §Vigencia Check on Render).
- [x] 2.2 RED: submit cases — rejected before opens_at (0 Response rows); rejected after closes_at; at cupo rejected + `status` → `closed` (form-validity §Auto-Close, public-forms §Vigencia and Cupo Re-Check).
- [x] 2.3 RED: race test — `max_responses=1`, 0 responses, two concurrent `Livewire::test` submits inside `DB::transaction`; assert exactly 1 `Response` row, `status=closed`, second rejected (form-validity §Race Protection).
- [x] 2.4 GREEN: modify `app/Livewire/Public/PublicForm.php` `mount()` to compute `$availabilityState` and reject with `ValidationException` if state ≠ `open` for published forms.
- [x] 2.5 GREEN: modify `app/Livewire/Public/PublicForm.php` `submit()` — wrap persistence in `DB::transaction` with `Form::lockForUpdate()->find($id)`, re-check `isOpenForSubmission()`, then `$form->close()` if `responses()->count() >= max_responses` after persist.
- [x] 2.6 GREEN: modify `resources/views/livewire/public/public-form.blade.php` — branch on `$availabilityState` with per-reason `<section data-testid="…">`; preserve `not-available` for `draft|paused|closed`.
- [x] 2.7 REFACTOR: extract `messageFor(Form $form): string` helper in `PublicForm`; dedupe mount and submit rejection paths.

## Phase 3: Admin Availability section (RED → GREEN → REFACTOR)

- [x] 3.1 RED: extend `tests/Feature/Filament/FormResourceTest.php` — Availability section renders on Edit with `opens_at`, `closes_at`, `max_responses`; values persist on save; null values accepted (form-builder §Creator Availability Settings).
- [x] 3.2 RED: cross-field cases — `closes_at < opens_at` rejected with error on `closes_at`; `closes_at == opens_at` accepted; only `opens_at` set (no `closes_at`) accepted (form-builder §Cross-Field Validation).
- [x] 3.3 GREEN: modify `app/Filament/Resources/FormResource.php` — add `Section::make('Availability')` with `DateTimePicker` for `opens_at` and `closes_at`, `TextInput::make('max_responses')->numeric()->minValue(1)`, all nullable, on Create + Edit.
- [x] 3.4 GREEN: on `closes_at` add Filament `->rule(fn (Get $get) => $get('opens_at') ? ['after_or_equal:'.$get('opens_at')->toDateTimeString()] : [])`.
- [x] 3.5 REFACTOR: clean FormResource schema ordering; ensure no duplicate field names.

## Phase 4: Finalize

- [x] 4.1 Run `php artisan test` — full suite green (220 baseline + new); capture output.
- [x] 4.2 Walk every bullet in `proposal.md` §Success Criteria; verify no `data-testid="not-available"` regression.
- [x] 4.3 Commit per `work-unit-commits` skill — split Phase 1 / Phase 2 / Phase 3 into separate commits with co-located tests.
