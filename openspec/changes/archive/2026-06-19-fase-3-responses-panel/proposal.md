# Proposal: Fase 3 — Responses Panel

## Intent

Close the gap left by Fase 2: the creator cannot yet see responses. Deliver a paginated response table on each form's Edit page, a per-response detail modal, and a response-count column on the Form list. Builds on `FormResource` and existing models — no schema changes.

## Scope

### In Scope

- Filament v5 `ResponseRelationManager` attached to `FormResource::getRelations()` (Edit-page tab)
- Table: `#` (id, `label('#')`), `submitted_at` (sortable, default `desc`). Pagination 25/page.
- `ViewAction` per row → modal with `RepeatableEntry` over `values` (eager-loaded with `formField`); one row = `formField.label` + formatted value; footer shows metadata (IP, user_agent).
- `responses_count` column on `FormResource::table()` via `->counts('responses')` (RF-40).

### Out of Scope

Realtime (US-41) + Excel (US-50) → Fase 4. Metrics (US-43), delete response (US-44), search/filter (US-33/RF-44), date-range export (US-51) → V1.1. Conditional logic, branding, social login, CSV → V2.

## Capabilities

### New Capabilities

- `responses-panel`: RelationManager + ViewAction modal + per-type formatter + `responses_count` column → `specs/responses-panel/spec.md`.

### Modified Capabilities

- `form-builder`: add `Per-Form Responses Surface` requirement (`getRelations()` returns the RelationManager; table exposes `responses_count`) → delta under `specs/form-builder/spec.md`.

`response-data` NOT modified — models unchanged; Fase 3 only adds the admin view layer.

## Approach

- `php artisan make:filament-relation-manager FormResource responses --related-model=App\\Models\\Response`.
- `table()`: `id` (`label('#')`), `submitted_at` (sortable, `dateTime`), `->defaultSort('submitted_at','desc')`, `->defaultPaginationPageOption(25)`, `recordActions([ViewAction::make()])`.
- `ViewAction::infolist()` uses a `RepeatableEntry`; `formatStateUsing` switches on `formField->type` — text/textarea/email/number/date raw, radio/select key→label via `options`, checkbox array → `implode(', ')`. Eager-load `values.formField` via `modifyQueryUsing`.
- `FormResource::table()`: add `TextColumn::make('responses_count')->counts('responses')`.
- Factory states: `ResponseFactory::withValues(int $n)`, `ResponseValueFactory::forField(FormField $f)`.

## Affected Areas

- Modified: `FormResource.php`, `ResponseFactory.php`, `ResponseValueFactory.php`, `specs/form-builder/spec.md` (delta).
- New: `RelationManagers/ResponseRelationManager.php`, `tests/.../ResponseRelationManagerTest.php`, `specs/responses-panel/spec.md`.

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| N+1 on `formField` in detail modal | Med | Eager-load `values.formField` via `modifyQueryUsing` |
| `responses_count` perf on large datasets | Low | Single aggregate query, indexed `form_id` |
| Filament v5 RelationManager testing | Med | Pest `Livewire::test(RelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])` |
| Checkbox render inconsistency | Low | Single `formatStateUsing` per `FormFieldType` |

## Rollback Plan

Revert the Fase 3 commit; remove the RelationManager class + `getRelations()` + `responses_count` column. No migrations, no data loss; 176 tests stay green.

## Dependencies

Fase 0+1+2 (Form, FormField, Response, ResponseValue, FormResource). `strict_tdd: true`; `php artisan test` must stay green.

## Success Criteria

- [ ] `ResponseRelationManager` registered on `FormResource::getRelations()`; table `#` + `submitted_at`, 25/page, default sort `submitted_at desc`
- [ ] `ViewAction` modal: all `ResponseValue`s keyed by `formField.label`, sorted by `formField.sort_order`, eager-loaded; checkbox comma-separated; metadata (IP+user_agent) in footer
- [ ] `responses_count` column on `FormResource` list
- [ ] Cross-creator isolation preserved; strict TDD RED→GREEN→REFACTOR per task
- [ ] `php artisan test` green (existing 176 + new)
