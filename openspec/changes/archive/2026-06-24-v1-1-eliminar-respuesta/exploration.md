# Exploration: V1.1 — Eliminar respuesta individual (US-44)

## Current State

- `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` exposes a paginated, real-time response table on the Form Edit page. `recordActions` currently contains only `ViewAction`; **no `DeleteAction`**.
- Authorization in this surface is implicit: the RelationManager lives under `FormResource`, so only the form's owner reaches the page. `FormPolicy` (`app/Policies/FormPolicy.php`) gates `view/update/delete/duplicate` on `$user->id === $form->user_id`. **No `ResponsePolicy` exists yet.**
- DB-level cascade is in place per the `response-data` spec: `responses.response_id` (FK on `response_values`) and `responses.form_id` (FK on `responses`) are `onDelete('cascade')`. Deleting a `Response` removes its `ResponseValue` rows automatically — no extra application logic required.
- Existing related capability `responses-panel` already covers the table, modal, and isolation rules. The new behavior extends the same surface (a row action), not a new domain.

## Affected Areas

- `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` — add `DeleteAction::make()` to `recordActions`.
- `app/Policies/ResponsePolicy.php` — **NEW** policy with `delete(User, Response): bool` returning `$user->id === $response->form->user_id`. Laravel auto-discovers by convention; no manual registration needed.
- `tests/Feature/Filament/...` or `tests/Feature/Policies/ResponsePolicyTest.php` — RED tests for owner success, non-owner denial, and `ResponseValue` cascade removal.
- `openspec/specs/responses-panel/spec.md` — delta spec: ADDED Requirements for delete action + authorization.

## Approaches

1. **`DeleteAction` + `ResponsePolicy`** — Add `DeleteAction::make()` to `recordActions`. Laravel/Gate resolves `ResponsePolicy@delete` automatically. Strict TDD: policy test + cascade test + Filament action visibility test.
   - Pros: idiomatic Laravel/Filament, auto-discovered, unit-testable in isolation, matches existing `FormPolicy` pattern in the codebase, cascade handled by DB.
   - Cons: one new file (the policy).
   - Effort: **Low**.

2. **Closure `->authorize()` inline on `DeleteAction`** — Put `$user->id === $response->form->user_id` directly in the action's `authorize()` callback. Skip the policy.
   - Pros: no new file, fewer lines.
   - Cons: authorization logic becomes harder to unit-test (must go through HTTP/feature tests), no reuse if a controller or Livewire component later needs the same check, diverges from the codebase's existing `FormPolicy` pattern.
   - Effort: **Low** (but technical-debt accrues).

3. **Soft delete (`SoftDeletes` trait on `Response`)** — Add a `deleted_at` column, keep rows queryable for V2 restore.
   - Pros: reversible; "undelete" becomes possible.
   - Cons: out of PRD scope (V1.1 = hard delete per RF-45), adds migration + trait + UI, complicates the realtime poll and export, deferred to V2.
   - Effort: **Medium-High**.

## Recommendation

**Approach 1** — `DeleteAction` on the RelationManager + a new `ResponsePolicy::delete` method. It mirrors the existing `FormPolicy` pattern (same ownership rule, same closure style), keeps authorization testable as a pure unit, and lets the DB cascade handle `ResponseValue` removal for free. Approach 2 saves a file at the cost of consistency and testability. Approach 3 is V2 work.

## Risks

- **Authz bypass via direct model access**: if another surface (controller, command) ever needs to delete a response, it MUST go through the same Gate/policy — not via `Response::delete()` directly. Mitigation: cover the policy with a dedicated `ResponsePolicyTest` so the contract is documented in tests.
- **Confirmation UX surprise**: Filament's default `DeleteAction` modal is in English; if the admin panel is localized elsewhere, a follow-up change may be needed. Out of scope for V1.1 — use defaults.
- **Realtime poll after delete**: the existing 10s `poll` should refresh the table automatically; no extra wiring needed. Verify in apply that a deleted row disappears on the next tick.
- **Cascade surprise to other creators**: deleting one of a form's responses never touches another creator's data (FK is local to the form). Already covered by existing isolation scenarios.

## Ready for Proposal

**Yes.** Scope is well-bounded, the cascade contract is already specified (`response-data` spec), the only new spec delta is on `responses-panel`, and all three risks are addressable inside `sdd-apply`/`sdd-verify`. The orchestrator can proceed to `sdd-propose` without asking the user further product questions — the small product decisions (default Filament confirmation, hard delete, policy-based authz) are the recommended defaults and match the existing codebase patterns.
