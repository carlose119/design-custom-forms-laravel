# Tasks: Fase 5 — Polish & Hardening

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~280–360 (2 new tests ≈ 200 + Blade diff ≈ 80 + env/composer ≈ 10) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | Single PR |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: Yes
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | UX polish + E2E + hardening in one slice | PR 1 | base: `main`; tests + Blade + env + composer; revert-safe |

## Phase 1: Render coverage (RED) + Blade polish (GREEN)

- [x] 1.1 RED — Create `tests/Feature/Flow/FieldTypeRenderTest.php` with 8 `it()` cases (text, email, number, date, textarea, radio, checkbox, select) asserting correct input element + matching `<label for>` + `id`; required fields assert `aria-required="true"`. Scenarios: `e2e-flows/Field-Type Render Coverage (8/8)` × 8.
- [x] 1.2 RED — Extend same file with 2 cases: validation error renders `aria-invalid="true"`, `aria-describedby` pointing to error id, and `role="alert"` on the error `<p>`. Scenario: `ux-polish/Error is associated and announced`.
- [x] 1.3 RED — Add case asserting submit button has `wire:loading.attr="disabled" wire:target="submit"`. Scenario: `ux-polish/Submit disabled while in flight`.
- [x] 1.4 GREEN — Modify `resources/views/livewire/public/public-form.blade.php`: add mobile-first Tailwind ladder (`text-sm sm:text-base`, `p-4 sm:p-6`, `space-y-4 sm:space-y-6`); wire `for`/`id` to `field-{{ $field->id }}` on every input; add `aria-required` + `sr-only` "required" span; add `aria-invalid` + `aria-describedby="error-{{ $field->id }}"` inside `@error`; set `role="alert"` on error `<p id="error-…">`; add `wire:loading.attr="disabled" wire:target="submit"` + label swap on the submit button. Run `php artisan test --filter=FieldTypeRender` — all green.
- [x] 1.5 REFACTOR — Remove duplication in render test setup (shared `publishedFormWithField()` helper). Re-run filter; stay green.

## Phase 2: E2E flow coverage

- [x] 2.1 RED — Create `tests/Feature/Flow/CriticalFlowTest.php` with one `it('runs the full critical flow end to end')` chaining: `Notification::fake()` → `Livewire::test(Register::class)->set(...)` → assert `Notification::assertSentTo()` → `actingAs($user)` → `Livewire::test(CreateForm::class)->set('name','E2E')->call('create')` → for each of 8 `FormFieldType` enum cases call `addField` → `call('publish')` → `get('/f/'.$form->slug)` asserts 200 + all 8 field-type controls → `Livewire::test(PublicForm::class, ['form'=>$form])->set('answers.*', valid)->call('submit')` → `assertDatabaseHas('responses', ...)` → `Livewire::test(ResponsesRelationManager::class, ['ownerRecord'=>$form])` assert row visible → `callAction('export')` → `assertFileDownloaded()`. Add `beforeEach` calling `RateLimiter::clear('public-submit:'.$ip)`. Scenarios: `e2e-flows/Full critical flow completes` + `Field-Type Render Coverage (8/8)`.
- [x] 2.2 GREEN — If the test surfaces a bug, fix the smallest unit (Livewire component, route, or factory) until it passes. Likely passes first run since Fase 0–4 is green.
- [x] 2.3 REFACTOR — Keep total assertions ≤ 30; extract `seedEightFieldForm()` helper if `it()` body > 40 lines. Re-run `php artisan test --filter=CriticalFlow`; stay green.

## Phase 3: Hardening + verification

- [x] 3.1 Modify `composer.json` — add `"pint": "vendor/bin/pint"` under `scripts`. Run `vendor/bin/pint --test app/ tests/ config/`; if diff is small, `vendor/bin/pint app/ tests/ config/`; else scope to files touched by Fase 5 only. Re-run `--test`; must exit 0. Scenario: `ux-polish/composer pint passes on scoped paths`.
- [x] 3.2 Modify `.env.example` — add inline `# Set to false in production` above `APP_DEBUG` and `# Set to production in production` above `APP_ENV`. No new vars. Scenario: `ux-polish/.env.example documents production values`.
- [x] 3.3 Run `php artisan test`; assert 208 prior + 11 new (8 render + 2 error/submit + 1 E2E) green, no regressions. Run `npm run build` if Blade classes changed (Tailwind v4 JIT). Verify Success Criteria 1–6 from `proposal.md`. Commit with conventional message; do NOT push.
