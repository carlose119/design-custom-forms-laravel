# Tasks: v1-1-notificacion-realtime

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~80-120 (1 modified RelationManager + 1 modified test) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | Single PR (or stacked commit per work-unit-commits) |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | Notification on new response (RF-52) | PR 1 (or single) | Base: `main`; includes RelationManager edit + new Pest cases + delta spec already authored. |

## Phase 1: Notification (TDD)

- [x] 1.1 RED: extend `tests/Feature/Filament/ResponsesRelationManagerTest.php` — add case `notifies the owner when a new response arrives between polls (New response notification)` using `Filament\Notifications\Notification::fake()` + two `Livewire::test(...)->call('$refresh')` invocations with a `Response::factory()->for($form)->create()` between them; assert `Notification::assertSent(...)` with the expected count title.
- [x] 1.2 RED: same file — add case `does not notify the owner when no new response arrives between polls (No notification on no new responses)`; assert `Notification::assertNothingSent()`.
- [x] 1.3 RED: same file — add case `collapses a burst of new responses into a single notification with the count (Burst notification count)`; insert 3 responses between two refreshes, assert exactly one notification whose title contains `3 new responses`.
- [x] 1.4 RED: same file — add case `does not notify when responses are deleted between polls (Delete does not trigger notification)`; create a response, capture `lastSeenMaxId`, delete it, refresh, assert `Notification::assertNothingSent()`.
- [x] 1.5 GREEN: modify `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` — add `use Filament\Notifications\Notification;` and `use App\Models\Response;` imports; add `public ?int $lastSeenMaxId = null;`; add `mount()` that seeds `$lastSeenMaxId` from `Response::where('form_id', $this->ownerRecord->id)->max('id')`; add `protected function checkForNewResponses(): void` that queries the same max, dispatches `Notification::make()->success()->title("$delta new response(s)")->send()` on advance, and updates `$lastSeenMaxId`; call it from `getTableQuery()` (or a `render()` hook if `getTableQuery()` proves too tight — design decision already documented).
- [x] 1.6 REFACTOR + full suite green — run `php artisan test`; confirm all 1.1-1.4 pass and no prior `realtime-responses` / `responses-panel` test regressed.

## Phase 2: Finalize

- [x] 2.1 Run full `php artisan test` green (existing suite + the 4 new cases). Cross-check the Success Criteria from `proposal.md`: notification dispatched on new response, no notification on no new responses, burst collapsed, deletes do not trigger, full suite green.
- [x] 2.2 Commit per `work-unit-commits`: one commit for the test additions (RED), one commit for the RelationManager change (GREEN + refactor). Optional docs commit if any inline comment is added.
- [x] 2.3 Sanity check the delta spec `openspec/changes/v1-1-notificacion-realtime/specs/realtime-responses/spec.md` matches the implemented behavior before handing off to `sdd-verify`.
