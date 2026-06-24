# Exploration: v1-1-notificacion-realtime (RF-52)

## Current State

The `ResponsesRelationManager` on the Form Edit page already has `wire:poll('10s.visible')` on the table, satisfying PRD RF-50/51 via the `realtime-responses` capability. New response rows appear in the table on every 10-second tick when the tab is in the foreground — but the creator gets **no visual signal** that something just arrived. The table silently grows a row at the top.

The form-list / dashboard surfaces are not in scope for this change: their `responses_count` column updates on navigation, not on a poll, and a toast there would be either ignored (off-screen) or noisy.

Filament v5 is already a dependency (confirmed via `composer.lock`: `filament/notifications` package present). `Notification::make()` is the idiomatic toast primitive and renders its own UI — no Blade, no JS library, no extra route.

## Affected Areas

- `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` — only file changed. Add `$lastSeenMaxId` public property, hook into the poll cycle, dispatch `Notification::make()` when new IDs appear. No view / Blade changes (Filament renders its own toast DOM).
- `tests/Feature/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManagerTest.php` (or new) — RED tests asserting (a) notification dispatched when a new response arrives between polls, (b) no notification when nothing new.
- `openspec/specs/realtime-responses/spec.md` — delta with ADDED Requirement for the toast.

## Approaches

### A. Filament v5 `Notification::make()` toast (recommended)
- Pros: idiomatic Filament, built-in toast UI, auto-dismiss default, no extra deps (`filament/notifications` already installed), one-liner dispatch.
- Cons: tied to the Filament surface only — but that's exactly the scope we want.
- Effort: **Low**.

### B. Livewire flash + custom toast component
- Pros: full control over copy/styling.
- Cons: re-invents what Filament already ships, extra view + JS, more tests, no upside.
- Effort: **Medium**.

### C. Livewire `dispatch()` + browser-side library (e.g., Noty, Toastr)
- Pros: works outside Filament too.
- Cons: extra JS asset, extra config, overkill — we are inside Filament, use the platform.
- Effort: **High**.

### Detection mechanism
- **A. Max response ID comparison (recommended):** store `$lastSeenMaxId` on the component. On each render/poll, query `Response::where('form_id', $form->id)->max('id')`. If `> $lastSeenMaxId`, fire one notification with `(newMaxId - $lastSeenMaxId)` as the count, then update `$lastSeenMaxId`. Precise (immune to deletes skewing a count), one indexed query.
- **B. Count delta:** store `$lastSeenCount` and compare. Simpler but lies when responses are deleted (negative delta noise or wrong toast on next poll).
- **C. Time-based (`created_at > lastPollAt`):** timezones, clock skew, polling-latency overlap — fragile.

### Notification lifecycle
Filament v5 notifications auto-dismiss by default. No timer code needed. If we ever want a "View" action button on the toast, Filament supports `->actions([...])`; out of scope for V1.1.

### Scope
ResponsesRelationManager only. Dashboard and Form list are out of scope — their `responses_count` column already updates on navigation and a toast there is either off-screen or noise.

## Recommendation

**Approach A (Filament `Notification::make()`) + Detection A (max-ID comparison).** Idiomatic, minimal surface, no infra, one indexed query per poll tick, survives concurrent deletes, strict TDD-friendly (we can assert `Notification::assertSent(...)` in Pest via `Filament\Notifications\Notification::fake()`).

## Risks

- **Poll tick race vs. creator viewing a different form.** `$lastSeenMaxId` is per-component-instance, so navigating away and back resets the baseline — fine (a fresh component has no notion of "new" until first tick).
- **Spam if many responses arrive at once.** A burst of 50 new responses fires one toast with "50 new responses" — acceptable, not 50 toasts. Confirmed by collapsing the delta into a single notification per poll tick.
- **Deletion skew with count-based detection.** Mitigated by choosing max-ID over count.
- **Strict TDD ordering.** The notification dispatch happens during `render()`; tests must use Livewire test helpers (`Livewire::test(ResponsesRelationManager::class, [...])`) and `Notification::fake()`, not HTTP browser tests. The test must create a response between two `call('$refresh')` (or equivalent) invocations to assert the delta fires.
- **Filament v5 API drift.** `Notification::make()` API is stable across v4/v5, but tests should pin to the installed version (already in `composer.lock`).

## Ready for Proposal

**Yes.** Approach is unambiguous, scope is bounded to one file + one delta spec, and strict TDD scaffolding already exists. Proceed to `sdd-propose`.
