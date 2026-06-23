# Design: V1.1 — Form Validity Window (vigencia) & Cupo (max responses)

## Technical Approach

Activate the three inert `forms` columns (`opens_at`, `closes_at`, `max_responses`) by moving the decision into pure `Form` model methods and turning `PublicForm` into a thin renderer. Submit wraps `Response::create` + `ResponseValue::create` in `DB::transaction` with `Form::lockForUpdate()->find($id)`. Filament gains an inline `Section::make('Availability')` with two `DateTimePicker`s and a numeric `TextInput`, all nullable, with a cross-field rule `closes_at >= opens_at`. The Blade view branches on `$availabilityState` and emits a distinct `data-testid` per rejection reason while preserving the existing `data-testid="not-available"` for creator-driven states.

## Architecture Decisions

| # | Decision | Option | Tradeoff | Verdict |
|---|----------|--------|----------|---------|
| 1 | Where validity logic lives | **Model methods** (pure, Carbon-injectable) | Inline in Livewire: not reusable. Service class: overkill. | Model — reusable by admin list, unit-testable with `Carbon::setTestNow()`. |
| 2 | Cupo race | **`Form::lockForUpdate()` in `DB::transaction`** | No-lock: over-counts by 1 (US-23 violation). Atomic counter: V2 column. | `SELECT … FOR UPDATE` is race-free on MariaDB, no schema change. Submitting response IS persisted (user #1). |
| 3 | Auto-close trigger | **`$form->close()` in same transaction** on Nth response | Reject-only: stale "published" admin list. Auto-pause: wrong semantics. | US-23 says "cerrar automáticamente"; transition `published→closed` is already legal in `canTransitionTo`. |
| 4 | `closes_at` enforcement | **Runtime-only** check; no scheduler | Scheduled command: clean but new infra. | Per user #4. Admin list may show stale `published`; V1.2 follow-up. |
| 5 | Admin UI | **Inline `Section::make('Availability')`**, Create + Edit, all nullable | Modal/tab: breaks flat edit convention. | Per user #3. Matches Fase 1 convention. |
| 6 | Cross-field validation | **Filament `->rule()` closure** with `Get` on `closes_at`, only when both set | Custom Rule object: heavier. | Per user #5. Localizes the error to `closes_at`. Spec allows `closes_at == opens_at`. |
| 7 | Rejection copy | **Distinct per reason** (`not-yet-open`/`window-closed`/`cupo-reached`); keep `not-available` for creator states | Single generic: fails US-64. | Per user #2. Fase 5 polish test on `not-available` preserved. |
| 8 | Submit defense in depth | **Re-check `isOpenForSubmission()` inside transaction** after `lockForUpdate` | Single render-time check: TOCTOU race. | Closes render→submit race. Matches spec "re-evaluation MUST occur inside the same transaction". |

## Data Flow

```
Creator ── FormResource form ──> forms.{opens_at,closes_at,max_responses}
Encuestado ── /f/{slug} ──> PublicForm::mount()
   Form::validityState() + hasReachedCupo()  →  render: open | not_yet_open | window_closed | cupo_reached
submit() ──> DB::transaction(
   Form::lockForUpdate()->find($id)->isOpenForSubmission()  ◄── re-check
   Response::create; ResponseValue::create(loop)
   if (count >= max) $form->close()
)  →  true: thank-you | false: ValidationException (per-reason msg)
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `app/Models/Form.php` | Modify | Add `validityState()`, `hasReachedCupo()`, `isOpenForSubmission()` (pure). |
| `app/Livewire/Public/PublicForm.php` | Modify | `mount()` sets `$availabilityState`; `submit()` runs `lockForUpdate` + re-check + persist + auto-close; `render()` passes state to view. |
| `resources/views/livewire/public/public-form.blade.php` | Modify | Branch on `$availabilityState`; per-reason `<section data-testid="…">`; preserve `not-available` for creator-driven states. |
| `app/Filament/Resources/FormResource.php` | Modify | Add Availability `Section` (`opens_at`, `closes_at`, `max_responses`) with cross-field rule. |
| `tests/Unit/Models/FormTest.php` | Modify | Data-provider cases for the 3 new methods. |
| `tests/Feature/Livewire/PublicFormTest.php` | Modify | Render-per-reason + submit-rejection + auto-close + race tests. |
| `tests/Feature/Filament/FormResourceTest.php` | Modify (or new) | Section renders, persists; `closes_at < opens_at` rejected. |

## Interfaces / Contracts

```php
// app/Models/Form.php
public function validityState(): string {
    $now = now();
    if ($this->opens_at && $now->lt($this->opens_at)) return 'not_yet_open';
    if ($this->closes_at && $now->gt($this->closes_at)) return 'window_closed';
    return 'open';
}
public function isOpenForSubmission(): bool {
    return $this->status === FormStatus::Published
        && $this->validityState() === 'open'
        && ! $this->hasReachedCupo();
}
```

```php
// PublicForm::submit() race path
DB::transaction(function (): void {
    $form = Form::lockForUpdate()->find($this->form->id);
    if (! $form->isOpenForSubmission()) {
        throw ValidationException::withMessages(['form' => $this->messageFor($form)]);
    }
    $response = Response::create([...]);
    foreach ($form->fields as $field) { ResponseValue::create([...]); }
    if ($form->max_responses !== null
        && $form->fresh()->responses()->count() >= $form->max_responses) {
        $form->close();
    }
});
```

```php
// FormResource — cross-field rule on closes_at
DateTimePicker::make('closes_at')->rule(
    fn (Get $get) => $get('opens_at')
        ? ['after_or_equal:'.$get('opens_at')->toDateTimeString()]
        : []
)
```

## Testing Strategy (Strict TDD — RED → GREEN → REFACTOR)

| Layer | What | Approach |
|-------|------|----------|
| Unit | `validityState()`/`hasReachedCupo()`/`isOpenForSubmission()` truth tables | `Carbon::setTestNow()` + data providers; seed `Response::factory()->for($form)`. |
| Feature | Render: not-yet-open, window-closed, cupo-reached, paused (generic kept) | `Livewire::test(…)->assertSee(...)`. |
| Feature | Submit: rejected outside window, rejected at cupo + auto-closes; race `max_responses=1` two concurrent submitters | `->call('submit')->assertHasErrors()`; sequential `Livewire::test`; assert exactly one `Response` row and `status=closed`. |
| Feature | Admin: Availability section persists; `closes_at < opens_at` rejected | `Filament::test(…)->fillForm(…)->call('save')`. |

## Migration / Rollout

No migrations. Columns already exist as nullable on `forms` since Fase 1. Rollback = revert commit (no schema change, no data loss). Existing forms with all three `null` keep behaving exactly as today.

## Open Questions

None. All seven product decisions surfaced in exploration are resolved per user.
