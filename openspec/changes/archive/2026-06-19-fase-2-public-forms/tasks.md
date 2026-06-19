# Tasks: Fase 2 — Public Forms

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~650-800 (20 files: 13 new, 7 modified) |
| 400-line budget risk | High |
| Chained PRs recommended | Yes |
| Suggested split | PR 1 (data layer) → PR 2 (admin actions + public form) |
| Delivery strategy | ask-always |
| Chain strategy | pending (orchestrator confirms; Fase 1 used stacked-to-main) |

Decision needed before apply: Yes
Chained PRs recommended: Yes
Chain strategy: pending
400-line budget risk: High

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | Response/ResponseValue models + migrations + Form transitions + factories + unit tests | PR 1 | base: main; autonomous; ends unit green |
| 2 | Filament status actions + Fase 1 test rewrite + PublicForm Livewire + blades/layout + route + feature tests | PR 2 | base per chosen chain strategy |

## Phase 1: Data Layer (PR 1)

- [x] 1.1 RED: `tests/Feature/Database/ResponseCascadeTest.php` — "Delete form cascades responses and values" + "Delete response cascades values" (response-data spec)
- [x] 1.2 Create `database/migrations/2026_06_18_000002_create_responses_table.php` — form_id FK cascade, submitted_at, metadata JSON, index(form_id, submitted_at)
- [x] 1.3 Create `database/migrations/2026_06_18_000003_create_response_values_table.php` — response_id + form_field_id FK cascade, value text
- [x] 1.4 GREEN: ResponseCascadeTest passes
- [x] 1.5 RED: `tests/Unit/Models/ResponseTest.php` — relations, metadata→array, submitted_at→datetime (scenario "Response persisted with metadata")
- [x] 1.6 RED: `tests/Unit/Models/ResponseValueTest.php` — relations + checkbox JSON round-trip (scenarios "Value linked…" + "Checkbox stored as JSON array")
- [x] 1.7 Create `app/Models/Response.php` — belongsTo Form, hasMany ResponseValue, casts metadata→array, submitted_at→datetime
- [x] 1.8 Create `app/Models/ResponseValue.php` — belongsTo Response + FormField, value cast (array if checkbox else string)
- [x] 1.9 GREEN: ResponseTest + ResponseValueTest pass
- [x] 1.10 Create `database/factories/ResponseFactory.php` + `ResponseValueFactory.php`
- [x] 1.11 RED: extend `tests/Unit/Models/FormTest.php` — transitions, guards, published scope, auto-pause (form-builder scenarios: Publish/Pause/Close/Re-open/Invalid/No-op/Auto-pause)
- [x] 1.12 Modify `app/Models/Form.php` — `publish()` (throws if 0 fields), `pause()`, `close()`, `canTransitionTo(FormStatus)`, `responses()`, `published()` scope; graph draft→published, published↔paused, published→closed, closed→published (re-open reuses `publish()` — no separate `reopen()`)
- [x] 1.13 Modify `app/Models/FormField.php` — `deleting` event auto-pauses parent if status==published & last field
- [x] 1.14 GREEN: FormTest passes
- [x] 1.15 REFACTOR: review models for dead code/clarity

## Phase 2: Admin Status Actions (PR 1 or PR 2)

- [x] 2.1 RED: rewrite `tests/Feature/Filament/FormResourceTest.php` lines 176-187 — "Publish/Pause/Close available with guards" + "Publish rejected with zero fields" + actions reuse `update` (form-builder scenarios)
- [x] 2.2 Modify `app/Filament/Resources/FormResource.php` — Publish/Pause/Close row actions, `->visible()` by status, reuse `update`, disable publish if 0 fields
- [x] 2.3 Modify `app/Filament/Resources/FormResource/Pages/EditForm.php` — Publish/Pause/Close header actions
- [x] 2.4 GREEN: FormResourceTest passes

## Phase 3: Public Form (PR 2)

- [x] 3.1 RED: `tests/Feature/Livewire/PublicFormTest.php` — render published/non-published/404, valid submit, invalid validation, rate-limit 11th+reset, confirmation, metadata capture (public-forms spec scenarios)
- [x] 3.2 Create `resources/views/layouts/public.blade.php` — Tailwind via Vite, `<livewire:scripts>`; extend existing layout pattern (NOT inline like home.blade.php)
- [x] 3.3 Create `app/Livewire/Public/PublicForm.php` — `mount($slug)` (404 if missing / not-available if status!=published), dynamic `form()` + `rules()` per type, `submit()` (validate + `RateLimiter::attempt` 10/min/IP/slug + `DB::transaction` persist Response+ResponseValues with checkbox=JSON + `$submitted=true`), conditional `render()`
- [x] 3.4 Create `resources/views/livewire/public/public-form.blade.php` — form + not-available + thank-you conditional, uses `layouts.public`
- [x] 3.5 Modify `routes/web.php` — `Route::get('/f/{slug}', PublicForm::class)` no auth
- [x] 3.6 GREEN: PublicFormTest passes

## Phase 4: Finalize

- [x] 4.1 Run full `php artisan test` (existing + new) → all green _(reconciled at archive: 176/176 green per verify-report #274, including rollback test added in 4ea51e9)_
- [x] 4.2 Verify all proposal Success Criteria met _(reconciled at archive: 7/7 SC met per verify-report #274, SC-4 carries non-blocking warning)_
- [x] 4.3 Commit per work-unit-commits skill (1-2 commits aligned to PR split) _(reconciled at archive: 4 commits on record — 07f61d2, 7785c32, 424eb03, 4ea51e9)_
