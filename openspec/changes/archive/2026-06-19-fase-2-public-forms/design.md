# Design: Fase 2 — Public Forms

## Technical Approach

Form model owns the lifecycle (`publish/pause/close` + transition + field-count guards); Filament Actions call them, reuse `update` ability. Normalized `responses` + `response_values` (PRD §7) with DB FK cascade. Livewire v4 full-page `PublicForm` at `GET /f/{slug}` renders by type, validates via dynamic `rules()`, rate-limits at component level, persists transactionally, shows in-component confirmation. Non-published → "not available" view.

## Architecture Decisions

| # | Decision | Choice | Rejected | Why |
|---|----------|--------|----------|-----|
| 1 | Transitions | Model `publish()/pause()/close()` + `canTransitionTo()` guard | Filament-only; state-machine pkg | Model owns; testable |
| 2 | Graph | draft→published, published↔paused, published→closed, closed→published; `closed` not terminal | Terminal closed; no-ops | User-confirmed; RF-23 |
| 3 | Filament Actions | Publish/Pause/Close header+row, `->visible()` by status, reuse `update` | Dedicated abilities | User #6; editor transitions |
| 4 | Guard + auto-pause | `publish()` throws if 0 fields; `FormField` `deleting` auto-`pause()`s on last delete while published | Block delete; no guard | User #7a; never empty |
| 5 | Public route | `Route::get('/f/{slug}', PublicForm::class)` full-page, no auth | Controller+Blade; Filament public | PRD §6; → `mount($slug)` |
| 6 | Rendering | `PublicForm` builds `form()` from `FormField` records; one partial per type | Hand-rolled; Filament builder | Idiomatic |
| 7 | Validation | `rules()` per-field from `FormField` records | Static `FormRequest` | Dynamic; reactive |
| 8 | Schema | `responses` (form_id cascade, submitted_at, metadata JSON) + `response_values` (response_id+form_field_id cascade, value text) | JSON column | PRD §7; export |
| 9 | Cascade | DB FK `onDelete('cascade')` | Model events | DB guarantee |
| 10 | Rate limit | `RateLimiter::attempt("public-form:{$slug}:{ip}", 60, …, 10)` 10/min | Route `throttle` (misses submit) | #266 |
| 11 | Rejection | `mount()`: 404 if missing; "not available" if !=published; re-check in `submit()` | Middleware | Model-driven |
| 12 | Confirmation | `$submitted=false`→thank-you in same component | Redirect; flash | User #4 |
| 13 | Layout | `layouts/public.blade.php` with `<livewire:scripts>` | Per-page scripts | Livewire bootstrap |

```php
public function canTransitionTo(FormStatus $to): bool {
    return match ([$this->status, $to]) {
        [FormStatus::Draft, FormStatus::Published],
        [FormStatus::Published, FormStatus::Paused],
        [FormStatus::Paused, FormStatus::Published],
        [FormStatus::Published, FormStatus::Closed],
        [FormStatus::Closed, FormStatus::Published] => true,
        default => false,
    };
}
```

```php
public function rules(): array {
    return collect($this->form->fields)->mapWithKeys(
        fn (FormField $f) => ["data.{$f->id}" => $this->ruleFor($f)]
    )->toArray();
}
```

## Data Flow

```
Creator publish() → Form.status=published
Encuestado /f/{slug} → mount($slug) load Form+fields
  status==published? no → "not available" view
  yes → render → submit() → validate() fail → errors
    RateLimiter 10/min/IP/slug exceeded → error
    DB::transaction { Response(form_id,submitted_at,metadata{ip,ua}); ResponseValue×N (checkbox=JSON) }
    $submitted=true → thank-you view
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `app/Models/Form.php` | Modify | `publish/pause/close`, `canTransitionTo`, `responses()`, `published` scope |
| `app/Models/FormField.php` | Modify | `deleting` event auto-pauses parent |
| `app/Models/Response.php` | Create | belongsTo Form, hasMany ResponseValue, metadata→array |
| `app/Models/ResponseValue.php` | Create | belongsTo Response+FormField, value cast |
| `…/2026_06_18_000002_create_responses_table.php` | Create | form_id FK cascade, submitted_at, metadata JSON, index(form_id,submitted_at) |
| `…/2026_06_18_000003_create_response_values_table.php` | Create | response_id+form_field_id FK cascade, value text |
| `app/Filament/Resources/FormResource.php` | Modify | Publish/Pause/Close row actions |
| `…/Pages/EditForm.php` | Modify | Publish/Pause/Close header actions |
| `app/Policies/FormPolicy.php` | Unchanged | Reuses `update` |
| `app/Livewire/Public/PublicForm.php` | Create | mount, form, rules(), submit(), render() |
| `resources/views/livewire/public/public-form.blade.php` | Create | form+not-available+thank-you |
| `resources/views/layouts/public.blade.php` | Create | layout with `<livewire:scripts>` |
| `routes/web.php` | Modify | `/f/{slug}` route |
| `database/factories/{Response,ResponseValue}Factory.php` | Create | factories |
| `tests/Unit/Models/FormTest.php` | Modify | add transitions, guards, scope, auto-pause |
| `tests/Unit/Models/{Response,ResponseValue}Test.php` | Create | relations, casts, checkbox JSON |
| `tests/Feature/Filament/FormResourceTest.php` | Modify | Rewrite 176-187 → actions present |
| `tests/Feature/Livewire/PublicFormTest.php` | Create | render, validate, submit, rate-limit, confirm, 404 |
| `tests/Feature/Database/ResponseCascadeTest.php` | Create | FK cascade |

## Interfaces / Contracts

- `Form`: `publish(): void` (throws if 0 fields), `pause()`, `close()`, `canTransitionTo(FormStatus): bool`, `responses()`, `published()` scope.
- `Response`: belongsTo Form, hasMany ResponseValue, `metadata`→array, `submitted_at`→datetime.
- `ResponseValue`: belongsTo Response + FormField, `value` array-if-checkbox else string.
- `PublicForm`: `mount($slug)`, dynamic `form()`/`rules()`, `submit()`, conditional `render()`.
- `FormPolicy::update` reused for transitions.

## Testing Strategy

| Layer | What | How |
|-------|------|-----|
| Unit | transitions+guards+scope+auto-pause; relations+casts+checkbox JSON | Pest/RefreshDatabase |
| Feature (Livewire) | published→form; non-published→not-available; missing→404; valid submit→persist+confirm; invalid→errors; 11th→rate-limit | `Livewire::test(PublicForm::class,['slug'=>…])` |
| Feature (Filament) | actions exist+work; 0-field publish rejected; `update` gates; rewrite neg test | `callTableAction`/`callAction` |
| Integration | cascade Form→Response→ResponseValue | delete + assert gone |

## Migration / Rollout

`php artisan migrate` adds two tables (no data migration). Rollback: `migrate:rollback` + revert route/methods + restore Fase 1 test.

## Open Questions

- [ ] Re-open naming: `reopen` vs reuse `publish()` from `closed` (design picks `publish()` — confirm).
- [ ] Public styling: Tailwind/Vite vs inline (home.blade.php is inline).
