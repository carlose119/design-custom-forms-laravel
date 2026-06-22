# Design: Fase 5 — Polish & Hardening

## Technical Approach

Presentation-layer polish on the completed Fase 0–4 codebase (208 tests green). Three streams: (1) responsive + accessible + submit-loading markup on `public-form.blade.php`, driven by 8/8 render-coverage tests written first (Strict TDD); (2) one Pest feature test chaining the full critical flow from registration through `.xlsx` export; (3) two hardening edits (`.env.example` prod comments, `composer pint` script). No migrations, no schema, no new deps.

## Architecture Decisions

### Decision 1 — Responsive polish on existing Blade

| Option | Tradeoff | Decision |
|--------|----------|----------|
| Tailwind utilities on `public-form.blade.php` | One source of truth; v4 JIT scans Blade; mobile-first by construction | **Chosen** |
| Separate mobile/desktop view, or a CSS component library | Duplicated markup or heavy install; contradicts existing Tailwind | Rejected |

### Decision 2 — Accessibility: `for`/`id` + ARIA

| Option | Tradeoff | Decision |
|--------|----------|----------|
| `aria-required`/`aria-invalid`/`aria-describedby` on inputs; `role="alert"` on error `<p>`; `sr-only` "required" | Pragmatic RNF-41/42 compliance; no new tooling | **Chosen** |
| Blade `<x-field>` library, or full WCAG 2.1 AA audit | Overkill for one form, or deferred to V1.1 — out of PRD §9 scope | Rejected |

### Decision 3 — Submit loading via `wire:loading` + `wire:target`

| Option | Tradeoff | Decision |
|--------|----------|----------|
| `wire:loading.attr="disabled" wire:target="submit"` on submit; sibling loading label swap | Livewire v4 idiomatic; rate limiter (RNF-15) covers the back end | **Chosen** |
| JS spinner with debounce, or skip | Reinvents Livewire, or double-submit UX remains rough | Rejected |

### Decision 4 — E2E flow test as chained Pest `it()`

One `it()` chaining `Notification::fake` → register → login → `CreateForm` (8 types) → publish → submit → DB assert → RelationManager assert → `callAction('export')` → `assertFileDownloaded`. Reuses existing primitives; ≤ 25 assertions; under 5s. (Rejected: Laravel Dusk — heavy/flaky/not installed; or raw HTTP — doesn't exercise Livewire.)

### Decision 5 — Field-type render coverage as 8 dedicated tests

8 explicit `it()` tests, one per `FormFieldType`, asserting the right HTML control in `Livewire::test` output. Clear failure attribution; mirrors the spec; closes the Fase 2 verify gap. (Rejected: one dataset/loop test — less readable, weaker failure signal.)

### Decision 6 — Pint via composer script + scoped `--test`

Add `"pint": "vendor/bin/pint"` to scripts; `pint --test app/ tests/ config/` first, apply if clean. Already a dev dep; zero install; scopes the diff. (Rejected: add PHPStan/Larastan — out of Fase 5 scope; or skip — diverges from Laravel PSR-12 defaults.)

### Decision 7 — `.env.example` production comments

Inline `# Set to false in production` above `APP_DEBUG`; `# Set to production in production` above `APP_ENV`. Minimal diff, zero new vars. (Rejected: separate `DEPLOYMENT.md` — drift risk, not in-place.)

## Data Flow

No new data flow. The existing public submit + admin export flow is unchanged; `wire:loading` gates the button DOM-side, not the back end.

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `resources/views/livewire/public/public-form.blade.php` | Modify | `sm:`/`md:` Tailwind ladder; ARIA on inputs + errors; `sr-only` "required"; `wire:loading` on submit |
| `resources/views/layouts/public.blade.php` | Verify (no change) | Viewport + `max-w-2xl` already correct |
| `.env.example` | Modify | Prod comments above `APP_DEBUG` and `APP_ENV` |
| `composer.json` | Modify | Add `"pint": "vendor/bin/pint"` under `scripts` |
| `tests/Feature/Flow/FieldTypeRenderTest.php` | Create | 8 `it()` tests, one per `FormFieldType` |
| `tests/Feature/Flow/CriticalFlowTest.php` | Create | 1 `it()` chaining the full critical flow |

## Interfaces / Contracts

```blade
<input id="field-{{ $field->id }}" type="text" wire:model="{{ $inputKey }}"
       aria-required="{{ $field->is_required ? 'true' : 'false' }}"
       @error($inputKey) aria-invalid="true" aria-describedby="error-{{ $field->id }}" @enderror>

@error($inputKey)
  <p id="error-{{ $field->id }}" role="alert">{{ $message }}</p>
@enderror

<button type="submit" wire:loading.attr="disabled" wire:target="submit">
  <span wire:loading.remove wire:target="submit">Submit</span>
  <span wire:loading wire:target="submit">Submitting…</span>
</button>
```

## Testing Strategy (Strict TDD — red first)

| Layer | What | Approach |
|-------|------|----------|
| Feature (render) | 8 tests asserting each `FormFieldType` HTML control + ARIA | RED: `aria-required` and `role="alert"` fail. GREEN: edit Blade. |
| Feature (E2E) | 1 test: register → verify → login → create 8-type form → publish → submit → assert response + export `.xlsx` | One `it()`, ≤ 25 assertions, `RateLimiter::clear` in `beforeEach` |
| Config | `composer pint` runs and passes on `app/`, `tests/`, `config/` | Manual: `--test` dry-run, apply if diff is small |

## Migration / Rollout

No migration. Rollback = revert commit + `rm tests/Feature/Flow/`. `composer pint` script is additive.

## Open Questions

None blocking.
