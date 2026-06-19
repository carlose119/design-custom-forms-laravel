# Proposal: Fase 2 — Public Forms

## Intent

Activate the publication lifecycle (publish/pause/close + re-open) and public URLs `/f/{slug}` so encuestados submit responses. Fase 1 used only `draft`; Fase 2 turns reserved statuses into a real transition graph and collects normalized responses (PRD §9, RF-20..35, US-20..64).

## Scope

### In Scope
- Form: `publish()`/`pause()`/`close()` transition guards; `responses()`; `published` scope.
- FormResource: Filament v5 Publish/Pause/Close Actions reusing `update` ability; publish disabled if 0 fields.
- Guard rail: ≥1 field to publish; auto-pause on last-field-delete-while-published.
- `responses` + `response_values` migrations (FK cascade) + models.
- `GET /f/{slug}` (no auth) → Livewire v4 `PublicForm`: per-type validation, component-level rate limiting (10/min/IP/slug), transactional persist, in-component confirmation, generic "not available" for non-published.
- MODIFIED `form-builder` spec: flip "Publish unavailable" → available.

### Out of Scope
Admin preview (US-16, V1.1); per-state encuestado copy (US-64, V1.1); per-form thank-you (V1.1); per-encuestado cap (US-24, V2); date/cupo gating (V1.1, columns inert); responses panel/export/realtime (Fase 3/4); conditional logic (V2).

## Capabilities

### New
- `public-forms`: `/f/{slug}` route, Livewire rendering of 8 types, dynamic validation, rate limiting, confirmation, non-published rejection.
- `response-data`: Response + ResponseValue models + migrations (normalized, PRD §7), cascade delete, metadata.

### Modified
- `form-builder`: "Status Lifecycle (Fase 1)" → reversible graph (draft↔published, published↔paused, published↔closed) + actions + guard rails.
- `app-skeleton`: public front at `/` supplemented by `/f/{slug}`.

## Approach

Model methods own transitions (auditable, reused by public status check); Filament Actions call them, `->visible()` on status, reusing `update` ability. Normalized `response_values` (one row/field) for clean Fase 4 export pivots. Component-level `RateLimiter` because Livewire POSTs hit `livewire/update`, not `/f/{slug}` (exploration #266). Confirmation = in-component state flag.

## Affected Areas

- `app/Models/Form.php` — Modified: transitions, `responses()`, scope
- `app/Filament/Resources/FormResource.php` — Modified: Actions
- `app/Models/{Response,ResponseValue}.php` — New
- `database/migrations/*responses*.php` — New: FK cascade
- `app/Livewire/PublicForm.php` + view — New: 8 partials
- `routes/web.php` — Modified: `/f/{slug}`
- `tests/.../FormResourceTest.php` — Modified: flip assertion
- `openspec/specs/{form-builder,app-skeleton}` — Modified: deltas

## Risks

- Livewire POSTs to `livewire/update` → RateLimiter keyed slug+IP
- Fase 1 test asserts "publish unavailable" → MODIFIED spec + rewrite test
- Slug enumeration → 20-char random slug + status check
- Auto-pause race → model event / transaction
- Checkbox in `text` column → JSON array; document for Fase 4

## Rollback Plan

Revert commits; `migrate:rollback` (drops responses + response_values); remove `/f/{slug}`; restore Fase 1 test; remove Form transition methods. No business data lost.

## Dependencies

Fase 0 + Fase 1 (committed); `strict_tdd: true`.

## Success Criteria

- [ ] Migrations green on MariaDB with FK cascade
- [ ] Form transitions + `responses()` + `published` scope
- [ ] Actions reuse `update`; publish disabled if 0 fields; auto-pause on last-field-delete
- [ ] `/f/{slug}` renders PublicForm; 8 types; dynamic validation; required enforced
- [ ] Submit validates, rate-limits (10/min/IP/slug), persists transactionally
- [ ] Non-published → generic "not available"; confirmation after submit
- [ ] MODIFIED specs; Fase 1 test rewritten; strict TDD; `php artisan test` green
