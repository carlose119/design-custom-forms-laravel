# Design: Visual Notification on New Response (RF-52)

## Technical Approach

Extend the existing `ResponsesRelationManager` (the single file that already
hosts `wire:poll('10s.visible')` per the `realtime-responses` capability) with
a poll-tick hook that compares the form's current `MAX(id)` against a
component-local `$lastSeenMaxId`. When the max advances, dispatch one Filament
`Notification::make()` with the delta count and advance the baseline. No new
files, no new dependencies (`filament/notifications` ships with Filament v5),
no Blade changes (Filament renders its own toast DOM).

## Architecture Decisions

### Decision: Filament v5 `Notification::make()` toast

**Choice**: `Notification::make()->success()->title("N new response(s)")->send()`.
**Alternatives considered**: (a) custom Livewire event + hand-rolled toast
Blade; (b) third-party browser toast (Noty, Toastr) wired through `dispatch()`.
**Rationale**: Filament v5 already owns the toast surface in the admin panel;
`filament/notifications` is in `composer.lock`. Idiomatic, one-liner, auto-dismiss
default, no extra JS asset, strict-TDD-friendly via
`Filament\Notifications\Notification::fake()`.

### Decision: Max-ID detection over count or time

**Choice**: Query `Response::where('form_id', $ownerRecord->id)->max('id')` on
each render; compare to a public `$lastSeenMaxId` property; new count is
`currentMax - lastSeenMaxId`.
**Alternatives considered**: (a) count delta (`newCount - lastSeenCount`) — lies
when responses are deleted between ticks; (b) `created_at > lastPollAt` — clock
skew, polling-latency overlap, timezone noise.
**Rationale**: One indexed `MAX(id)` query per tick is cheap, immune to deletes
(skew never happens), and the `currentMax - lastSeenMaxId` arithmetic gives the
exact burst count without an extra `count()` query.

### Decision: Hook the detection into the table render lifecycle

**Choice**: Override `getTableQuery()` to also read the current max ID into a
local return path, OR add a Livewire `updated*` / `render()` hook on the
RelationManager that runs the max-ID check after the table query executes.
**Alternatives considered**: (a) `render()` override (works but couples to
Livewire internals); (b) custom poll directive on a child component (extra
file); (c) Filament `getHeaderActions()` / `getFooterActions()` lifecycle
(misuse — actions are user-driven).
**Rationale**: The RelationManager already runs its `table()` configuration on
every poll; placing the max-ID read + `Notification::send()` inside the same
render cycle guarantees exactly one check per tick, runs only while mounted,
and inherits `wire:poll` visibility-awareness for free. Concretely: introduce
a public `?int $lastSeenMaxId = null;` property, populate it on first render
via `mount()`, and run the check + dispatch from a small
`checkForNewResponses(): void` method called from `getTableQuery()` (or via a
short `render()`/`updated()` hook if `getTableQuery()` proves too tight on
the table builder). Tests assert the dispatch via `Notification::fake()` after
`Livewire::test(...)` and creating a response between two `$refresh` calls.

## Data Flow

    Browser (visible tab)
        |
        | wire:poll '10s.visible' fires
        v
    Livewire render of ResponsesRelationManager
        |
        | getTableQuery()  ──>  SELECT * FROM responses WHERE form_id = ?
        |                       (existing: paginated, sorted, with values)
        |
        | checkForNewResponses()
        |   |
        |   +-->  Response::where('form_id', ...)->max('id')   (one indexed read)
        |   |
        |   +-->  if currentMax > $lastSeenMaxId:
        |   |       Notification::make()->success()->title("$delta new response(s)")->send()
        |   |       $lastSeenMaxId = currentMax
        |   |
        |   +-->  else: no-op
        |
        v
    Filament renders table + (conditionally) toast

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Modify | Add `public ?int $lastSeenMaxId = null;`; populate on `mount()`; add `checkForNewResponses(): void` that queries `Response::max('id')` scoped to `$ownerRecord->id`, dispatches one `Notification::make()->success()->title(...)->send()` on advance, updates `$lastSeenMaxId`. Call site: invoked from `getTableQuery()` so the check piggybacks the existing per-tick render. |
| `tests/Feature/Filament/ResponsesRelationManagerTest.php` | Modify | RED→GREEN cases: (a) notification dispatched when a response is created between two `Livewire::test` invocations; (b) no notification when no response is added; (c) burst of N produces one notification with the N count; (d) delete between ticks does NOT fire a notification. |
| `openspec/changes/v1-1-notificacion-realtime/specs/realtime-responses/spec.md` | Create (delta) | ADDED Requirements: "New Response Notification" + "New Response Detection via Max ID". |

## Interfaces / Contracts

```php
use Filament\Notifications\Notification;

public ?int $lastSeenMaxId = null;

public function mount(): void
{
    $this->lastSeenMaxId ??= Response::where('form_id', $this->ownerRecord->id)->max('id');
}

protected function checkForNewResponses(): void
{
    $currentMax = (int) Response::where('form_id', $this->ownerRecord->id)->max('id');

    if ($currentMax <= (int) $this->lastSeenMaxId) {
        return;
    }

    $delta = $currentMax - (int) $this->lastSeenMaxId;
    $this->lastSeenMaxId = $currentMax;

    Notification::make()
        ->success()
        ->title(trans_choice(':count new response|:count new responses', $delta, ['count' => $delta]))
        ->send();
}
```

`checkForNewResponses()` is called from `getTableQuery()` (after the base
query is built) so the existing per-tick render path drives it; no extra
wire directive, no extra request.

## Testing Strategy

| Layer | What | Approach |
|-------|------|----------|
| Feature | New response between polls → exactly one notification with the right count | `Livewire::actingAs($owner)->test(ResponsesRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])`; `Filament\Notifications\Notification::fake()`; call `->call('$refresh')`; assert nothing sent yet; create `Response::factory()->for($form)->create()`; call `->call('$refresh')` again; `Notification::assertSent(...)` with the expected title. |
| Feature | No new response between polls → no notification | Same setup; create zero responses; `->call('$refresh')` twice; `Notification::assertNothingSent()`. |
| Feature | Burst of N → one notification with the N count | Insert 3 responses, refresh, assert one notification with title containing `3 new responses`. |
| Feature | Delete between polls → no notification | Create 1 response, capture `lastSeenMaxId`; delete it; refresh; `Notification::assertNothingSent()`. |

## Migration / Rollout

No migration required. No schema change. The new property is in-memory per
component instance; navigating away resets the baseline (acceptable: a fresh
mount has no notion of "new" until its first tick).

## Open Questions

- [ ] `getTableQuery()` vs `render()` hook for the call site: confirm which
      Filament v5 hook fires on the poll tick without conflicting with the
      table builder. `getTableQuery()` is the preferred path; fall back to a
      short `updated*` listener if the table builder caches the query between
      ticks.
- [ ] `trans_choice` vs static `N new response(s)`: prefer Laravel's
      `trans_choice` for grammar, but a single static string is acceptable for
      V1.1. Final call at apply time.
