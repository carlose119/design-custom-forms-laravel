# Proposal: Fase 4 — Realtime Responses + Excel Export

## Intent

Close PRD §9 Fase 4: live response view + one-click Excel download
per form (US-41, US-50, RF-50..62). One composer dep, one new class,
no backend infra.

## Scope

### In Scope
- `wire:poll.10s.visible` on `ResponsesRelationManager` table.
- `composer require maatwebsite/excel: ^3.1` + publish config.
- `App\Exports\ResponseExport` (`FromCollection` + `WithHeadings` + `WithMapping`). Headings: `#`, `Submitted at`, `IP`, `User agent` + one column per `FormField` in `sort_order`. Cells via `ResponseValueFormatter`.
- `FormResource::exportResponsesAction()` on `ResponsesRelationManager` + `EditForm` headers. Sync `BinaryFileResponse` download. Filename `form-{slug}-responses-{Y-m-d}.xlsx`.
- Strict TDD: unit on `ResponseExport` + feature on the action
  (auth, isolation, filename, round-trip parse).
- Delta ADDED Requirements to `openspec/specs/responses-panel/spec.md`.


### Out of Scope
- Notification badge, date-range export, CSV, queued export,
  WebSocket / Echo push.

## Capabilities

### New Capabilities
- `realtime-responses`: `wire:poll.10s.visible` on
  `ResponsesRelationManager` table.
- `excel-export`: `ResponseExport` + `exportResponsesAction()` +
  dual header mount + sync `.xlsx` download.

### Modified Capabilities
- `responses-panel`: ADDED Requirements for realtime poll interval
  and export action surface (RNF-04, RF-50..51, RF-60..62).

## Approach

- `->poll('10s')` on the Filament `Table` inside
  `ResponsesRelationManager`. `modifyQueryUsing` already
  eager-loads `values.formField` — no N+1.
- `ResponseExport(Form $form)`. `collection()` =
  `$form->responses()->with('values.formField')->orderBy('submitted_at')->orderBy('id')->get()`.
  `headings()` = metadata + field labels in `sort_order`. `map($r)`
  uses a `[form_field_id => column_index]` lookup and delegates
  cells to `ResponseValueFormatter::format(...)`.
- Action: `Action::make('export')` →
  `Excel::download(new ResponseExport($record), $filename)`,
  `->authorize('view')` reusing `FormPolicy::view`.


## Affected Areas

- `composer.json` — + `maatwebsite/excel: ^3.1`.
- `app/Exports/ResponseExport.php` — new class.
- `app/Filament/Resources/FormResource.php` — + `exportResponsesAction()`.
- `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` — `->poll('10s')` on table; mount export action in header.
- `app/Filament/Resources/FormResource/Pages/EditForm.php` — mount export action in header.
- `config/excel.php` — published package config (no edits).
- `tests/Unit/Exports/ResponseExportTest.php` (new) + `tests/Feature/Filament/ResponsesRealtimeExportTest.php` (new).
- `openspec/specs/responses-panel/spec.md` — delta ADDED Requirements.

## Risks

| Risk | Lik | Mitigation |
|------|-----|------------|
| N+1 on poll / shared-host load | Low/Med | `modifyQueryUsing` eager-loads (verified) + `wire:poll.visible` |
| Memory > 10k rows | Med | RNF-03 budgets 10k; warn above; queue path documented |
| Cross-creator export | Low | Reuses `FormPolicy::view`; no new ability |
| Laravel-Excel vs PHP 8.4 / L13 | Med | `^3.1` constraint; verify in design |

## Rollback Plan

Revert the commit. `composer remove maatwebsite/excel`. Remove
`wire:poll` and `exportResponsesAction()` mounts. Delete
`app/Exports/ResponseExport.php` and `config/excel.php`. No
migrations, no data loss.

## Dependencies

- Fases 0–3 complete.
- `maatwebsite/excel: ^3.1` to install.
- `strict_tdd: true`.

## Success Criteria

- [ ] `maatwebsite/laravel-excel` installed + config published; `ResponseExport` headings/mapping correct
- [ ] ExportAction on RelationManager AND EditForm headers; reuses `view` ability; download produces `form-{slug}-responses-{Y-m-d}.xlsx`
- [ ] `wire:poll.10s.visible` on `ResponsesRelationManager` table
- [ ] Cross-creator export denied (FormPolicy `view`)
- [ ] Strict TDD RED → GREEN → REFACTOR; `php artisan test` green
