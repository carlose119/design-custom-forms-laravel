# Proposal: Fase 5 — Polish & Hardening

## Intent

MVP is feature-complete (Fase 0–4, 208 tests green). Fase 5 closes PRD §9: responsive + accessible public form, submit UX polish, E2E flow test, 8/8 field-type render coverage, lightweight security + quality hardening.

## Scope

### In Scope

- `public-form.blade.php`: mobile-first Tailwind (`sm:`/`md:`, 375px); `<label for>` + `id`; `aria-required`; `aria-invalid` + `aria-describedby` on errors; `role="alert"` on error `<p>`; `sr-only` "required"; `wire:loading.attr="disabled"` + `wire:target="submit"`.
- `layouts/public.blade.php`: confirm viewport + container (no change).
- `.env.example`: prod comments on `APP_DEBUG`, `APP_ENV`.
- `composer.json`: add `pint` script. `--test` on `app/`, `tests/`, `config/`; apply if clean.
- `tests/Feature/Flow/CriticalFlowTest.php`: register → verify (Notification::fake) → login → create 8-field form → publish → submit → assert response in admin → assert xlsx.
- `tests/Feature/Flow/FieldTypeRenderTest.php`: 8 tests, one per `FormFieldType`.

### Out of Scope

WCAG 2.1 AA full audit (V1.1). PHPStan/Larastan. Laravel Dusk. `home.blade.php` rebrand. Coverage % (no Xdebug/PCOV). RNF-01..04 perf tuning.

## Capabilities

### New Capabilities

- `ux-polish`: responsive form, ARIA + labels, `wire:loading`, `.env.example` prod docs.
- `e2e-flows`: full critical flow + 8/8 field-type render coverage.

### Modified Capabilities

- `public-forms`: ADDED Requirements — responsive polish, accessibility wiring, submit loading state.

## Approach

TDD-first: red 8-type render tests → Blade polish → green. Flow reuses `Livewire::test()`, `actingAs()`, `Notification::fake()`. No new deps (`laravel/pint` installed).

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `resources/views/livewire/public/public-form.blade.php` | Modified | Responsive + ARIA + `wire:loading` |
| `resources/views/layouts/public.blade.php` | Verified | Viewport + container |
| `.env.example` | Modified | Prod comments |
| `composer.json` | Modified | Add `pint` script |
| `tests/Feature/Flow/CriticalFlowTest.php` | New | Full E2E flow |
| `tests/Feature/Flow/FieldTypeRenderTest.php` | New | 8/8 render coverage |

## Risks

| Risk | Mitigation |
|------|------------|
| View regression | 8-type render tests first (TDD) |
| Tailwind classes missing in bundle | Tailwind v4 JIT scans sources; `npm run build` |
| E2E test noisy failures | Descriptive names, < 30 assertions, isolated cache |
| Pint large diff | Scope to `app/`, `tests/`, `config/` |
| Double-submit | `wire:loading.attr="disabled"` + 10/min rate limiter |

## Rollback Plan

Revert the Fase 5 commit. `git restore` Blade, layout, `.env.example`, `composer.json`. Delete `tests/Feature/Flow/`. No migrations, no schema, no data.

## Dependencies

Fase 0–4 done. `laravel/pint ^1.27` dev dep. `strict_tdd: true`.

## Success Criteria

- [ ] Form usable at 375px; all inputs have `for`/`id`; required `aria-required`; errors `aria-invalid` + `aria-describedby` + `role="alert"`
- [ ] Submit `disabled` mid-submit
- [ ] `.env.example` documents prod values
- [ ] `CriticalFlowTest` + `FieldTypeRenderTest` 8/8 green
- [ ] `composer pint` works; `--test` clean
- [ ] `php artisan test` green: 208 + new; no regressions
