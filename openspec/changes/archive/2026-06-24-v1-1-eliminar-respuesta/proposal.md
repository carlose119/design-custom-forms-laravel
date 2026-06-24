# Proposal: V1.1 — Eliminar respuesta individual (US-44)

## Intent

Creators currently cannot remove a single bogus or test response from the `ResponsesRelationManager` table. They must delete the whole form (US-32) to get rid of bad data. V1.1 adds a per-row delete action so creators can clean individual responses without losing the rest of the form and its submissions. PRD §4.5 RF-45, US-44.

## Scope

### In Scope
- Add `DeleteAction::make()` to `ResponsesRelationManager::recordActions` (alongside the existing `ViewAction`).
- New `app/Policies/ResponsePolicy.php` with `delete(User $user, Response $response): bool` returning `$user->id === $response->form->user_id` (mirrors `FormPolicy`).
- Rely on the existing DB cascade: deleting a `Response` removes its `ResponseValue` rows via the FK `onDelete('cascade')` already declared in the migration. No migration needed.
- Strict-TDD tests: `ResponsePolicyTest` (owner allowed, non-owner denied), cascade test (values gone after delete), and a Filament action-visibility test.
- Delta spec on `responses-panel` documenting the new action and its authorization.

### Out of Scope
- Soft delete / restore (V2).
- Bulk delete (V2).
- Localization of the Filament confirmation modal (use defaults; revisit if i18n lands).
- Undo / audit log (V2).

## Capabilities

### New Capabilities
None. This change extends an existing surface; no new spec file is introduced.

### Modified Capabilities
- `responses-panel`: ADDED Requirements for **per-response delete action** and **ownership-based authorization** (checked via `ResponsePolicy@delete`). No REMOVED or RENAMED requirements.

## Approach

Wire a Filament `DeleteAction` to the existing `recordActions` array on `ResponsesRelationManager`. Laravel resolves `delete` authorization through `ResponsePolicy` (auto-discovered by convention). The action uses Filament's built-in confirmation modal. The DB-level FK cascade handles `ResponseValue` cleanup; the policy + cascade together satisfy strict TDD isolation. Existing `realtime-responses` polling will refresh the table on the next 10s tick after deletion.

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Modified | Append `DeleteAction::make()` to `recordActions`. |
| `app/Policies/ResponsePolicy.php` | New | `delete(User, Response): bool` checks form ownership. |
| `tests/Feature/Policies/ResponsePolicyTest.php` | New | Owner / non-owner cases. |
| `tests/Feature/Filament/ResponsesRelationManagerDeleteTest.php` | New | Action visible to owner, hidden for non-owner; cascade asserted. |
| `openspec/specs/responses-panel/spec.md` | Modified (delta) | ADDED Requirements for delete action + authz. |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| Non-owner deletes a response via direct model call | Low | `ResponsePolicy` tested explicitly; code review enforces Gate usage in any future surface. |
| Cascade unexpectedly removes values for a sibling response | Low | `response-data` spec already pins the contract; cascade test in `sdd-apply` confirms. |
| Deleted row lingers in the realtime-polled table | Low | Existing 10s poll refreshes the table; verify in apply. |

## Rollback Plan

Revert the change branch. Net effect: no new files except the policy, no migrations. Removing `DeleteAction` from `recordActions` and deleting `ResponsePolicy.php` restores the pre-change state with zero data impact (no schema changes).

## Dependencies

- Existing `responses-panel` spec (Fase 3).
- Existing `response-data` cascade (Fase 2 migrations).
- `Filament\Actions\DeleteAction` (already in the stack).

## Success Criteria

- [ ] `ResponsePolicy::delete` returns `true` for the form owner and `false` for any other authenticated user (unit tests pass).
- [ ] `DeleteAction` is rendered on the RelationManager for the owner and hidden for a non-owner (Filament test passes).
- [ ] After a successful delete, the `Response` and all its `ResponseValue` rows are gone (cascade test passes).
- [ ] Delta spec on `responses-panel` is archived into the main spec by `sdd-archive`.
- [ ] Full test suite (`php artisan test`) green; no regressions in the 293+ existing tests.
