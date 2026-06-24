# Design: V1.1 — Eliminar respuesta individual (US-44)

## Technical Approach

Extend the existing `ResponsesRelationManager` row-actions array with a Filament `DeleteAction`. The action's `delete` authorization is resolved by Laravel/Gate through a new `ResponsePolicy`, mirroring the existing `FormPolicy` ownership rule. `ResponseValue` cleanup is delegated to the existing DB-level FK cascade declared in the Fase 2 migrations — no application code and no new migration.

## Architecture Decisions

### Decision: Row-level `DeleteAction` on the RelationManager

**Choice**: Add `Filament\Actions\DeleteAction::make()` to `ResponsesRelationManager::recordActions` alongside the existing `ViewAction`.
**Alternatives considered**: bulk delete (out of scope — V2), custom Livewire action with a hand-rolled modal (duplicates Filament behavior), closure `->authorize()` inline (worse testability).
**Rationale**: idiomatic Filament v5; auto-discovered authorization; one-line addition; reuses built-in confirmation modal.

### Decision: New `ResponsePolicy::delete`

**Choice**: Create `app/Policies/ResponsePolicy.php` with `delete(User $user, Response $response): bool` returning `$user->id === $response->form->user_id`. Auto-discovered by Laravel's policy convention (`{Model}Policy`).
**Alternatives considered**: closure `->authorize()` on the action (not reusable, harder to unit-test), gating only at the `FormResource` level (does not protect future non-Filament surfaces).
**Rationale**: mirrors the existing `FormPolicy` pattern in this codebase; authorization becomes a pure unit-testable function; protects any future controller/command/Job that calls `Response::delete()`.

### Decision: Cascade via existing DB FK

**Choice**: No new code. The `response_values.response_id` FK already declares `onDelete('cascade')` from the Fase 2 migration, so `Response::delete()` removes its `ResponseValue` rows automatically.
**Alternatives considered**: model `deleting` event that iterates values (duplicate work, race-prone), Eloquent cascade via `hasMany()->cascade()` (defeats DB-level guarantee).
**Rationale**: single source of truth at the schema level; no extra application code; already covered by the `response-data` spec.

## Data Flow

```
Creator (form owner) ──▶ Filament row action ──▶ DeleteAction::make()
                                                       │
                                                       ▼
                                              Gate::authorize('delete', $response)
                                                       │
                                                       ▼
                                          ResponsePolicy::delete(User, Response)
                                                       │ true
                                                       ▼
                                                Response::delete()
                                                       │
                                                       ▼
                                       DB: ON DELETE CASCADE on response_values
                                                       │
                                                       ▼
                                   ResponseValue rows removed (no app code)

Next 10s poll tick ──▶ ResponsesRelationManager re-renders ──▶ row gone
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `app/Policies/ResponsePolicy.php` | Create | `delete(User $user, Response $response): bool` — returns `$user->id === $response->form->user_id` |
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Modify | Append `DeleteAction::make()` to `recordActions` (next to the existing `ViewAction`) |
| `tests/Unit/Policies/ResponsePolicyTest.php` | Create | Pest unit: owner allowed, non-owner denied |
| `tests/Feature/Filament/ResponsesRelationManagerTest.php` | Modify | Add Filament action-visibility test (owner sees, non-owner hidden) and cascade test (values gone after delete) |

## Interfaces / Contracts

```php
// app/Policies/ResponsePolicy.php
final class ResponsePolicy
{
    public function delete(User $user, Response $response): bool
    {
        return $user->id === $response->form->user_id;
    }
}
```

```php
// inside ResponsesRelationManager::recordActions (existing array)
ViewAction::make(),
DeleteAction::make(), // ← added
```

## Testing Strategy

| Layer | What to Test | Approach |
|-------|--------------|----------|
| Unit | `ResponsePolicy::delete` — owner returns `true`, non-owner returns `false` | Pest + factories (`UserFactory`, `FormFactory`, `ResponseFactory`); no DB writes |
| Feature | `DeleteAction` rendered for the owner, hidden for a non-owner | `Livewire::test(ResponsesRelationManager::class, ...)` — assert action present / absent |
| Feature | Cascade — after `Response::delete()`, all its `ResponseValue` rows are removed | `Livewire::test` calling the action + `assertDatabaseMissing` for the response and its values |

## Migration / Rollout

No migration required. Rollback: revert the change branch and delete `app/Policies/ResponsePolicy.php`; remove the `DeleteAction` line from `recordActions`. Zero data impact (no schema changes).

## Open Questions

- None. The cascade contract, authorization pattern, and action shape are all pinned by the existing codebase.
