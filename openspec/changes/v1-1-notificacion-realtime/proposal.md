# Proposal: Visual Notification on New Response (RF-52)

## Intent

PRD §4.6 RF-52 (V1.1): when the creator is viewing the responses table and a new submission lands, show a transient visual signal. Today the `wire:poll('10s.visible')` on `ResponsesRelationManager` silently appends the new row on each 10-second tick — the creator cannot tell whether anything arrived. This change adds a toast per poll tick when one or more new responses appeared since the last tick.

## Scope

### In Scope
- One public property `$lastSeenMaxId` on `ResponsesRelationManager` (max response ID seen during this mount).
- On each render/poll tick, query `Response::where('form_id', $ownerRecord->id)->max('id')`. If `> $lastSeenMaxId`, dispatch exactly one `Notification::make()->success()->title("N new response(s)")->send()` and update `$lastSeenMaxId`.
- RED→GREEN Pest tests using `Filament\Notifications\Notification::fake()` + `Livewire::test(ResponsesRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])`.
- Delta spec under `realtime-responses` (ADDED Requirement: "New Response Notification").

### Out of Scope
- Browser push / Web Push API (V2).
- Sound alert (V2).
- Toasts on Dashboard or Form list (their `responses_count` updates on navigation; toast would be off-screen or noise).
- Email notifications on new response (PRD V1.1 but a separate change).
- "View new response" action button on the toast (deferred; toast is informational only).

## Capabilities

### New Capabilities
None.

### Modified Capabilities
- `realtime-responses`: extend the existing poll contract with a notification side-effect when the max response ID increases between ticks. Existing requirements (interval, visibility-aware polling, no degradation) are preserved unchanged.

## Approach

Filament v5 ships `Filament\Notifications\Notification` (already in `composer.lock`). The RelationManager renders on every poll tick — that is the natural place to compute the delta. One indexed `MAX(id)` query per tick is cheap and immune to deletion skew. Per-tick collapsing (one toast with a count, not N toasts) prevents spam during bursts.

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Modified | Add `$lastSeenMaxId` + poll-tick detection + `Notification::make()->send()`. |
| `openspec/changes/v1-1-notificacion-realtime/specs/realtime-responses/spec.md` | New (delta) | ADDED Requirement: New Response Notification. |
| `tests/Feature/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManagerTest.php` (or co-located) | Modified | RED tests for the new behavior. |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| Burst of new responses spams the UI | Low | One notification per tick, count collapsed into the title. |
| Max-ID detection races with concurrent inserts | Low | Compare-then-update happens inside the same Livewire request; two consecutive ticks will report the burst in two toasts, never lose a count. |
| Cross-creator data leak via the new query | Low | Query is scoped to `$ownerRecord->id` (the Filament owner record), which is already `user_id`-scoped upstream. |
| TDD ordering: notification fires inside `render()` | Low | Use `Livewire::test()` + `Notification::fake()`; assert on the second `call('$refresh')` (or `set('lastSeenMaxId', $oldId)` then re-render). |

## Rollback Plan

Revert the `ResponsesRelationManager` edits (the single added property + the `updated()` / `render()` hook) and delete the delta spec on `realtime-responses`. `wire:poll` keeps refreshing the table; only the toast goes away. No migration, no schema, no model touch.

## Dependencies

- `filament/notifications` — already installed via Filament v5.
- `realtime-responses` capability — already implemented (the poll).

## Success Criteria

- [ ] Pest test (RED→GREEN) asserts a `Notification` is sent when a new response is inserted between two poll ticks.
- [ ] Pest test asserts NO `Notification` is sent when no new response arrived.
- [ ] Manual check on a running app: open the responses tab, submit a response from another browser, observe a toast within 10s.
- [ ] Burst test: 5 responses inserted at once → exactly one toast with "5 new responses" (not 5 toasts).
- [ ] `php artisan test` stays green; `responses-panel` and existing `realtime-responses` requirements untouched.
