# Tasks: Fase 4 — Realtime Responses + Excel Export

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | 350-450 (human-reviewed) |
| 400-line budget risk | Medium |
| Chained PRs recommended | Yes |
| Suggested split | PR1: Phase 1 (export class + unit tests) → PR2: Phases 2-3 (action wiring + poll + feature tests) |
| Delivery strategy | ask-always |
| Chain strategy | pending |

Decision needed before apply: Yes
Chained PRs recommended: Yes
Chain strategy: pending
400-line budget risk: Medium

Excludes `config/excel.php` (published boilerplate) and `composer.lock` (auto-generated, not human-reviewed). Borderline; split is clean and the live poll surface deserves its own commit.

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | ResponseExport class + unit tests | PR 1 | Base: main. Standalone; no UI deps. Closes `excel-export` capability core. |
| 2 | Action wiring + realtime poll + feature tests | PR 2 | Base: main (stacked after PR1). Wires export surface and poll. Closes remaining capabilities. |

## Phase 1: Excel Export Foundation

- [x] 1.1 Add `maatwebsite/excel: ^3.1` via `composer require` (modifies `composer.json` + `composer.lock`).
- [x] 1.2 Publish `config/excel.php` via `php artisan vendor:publish --provider="Maatwebsite\Excel\ExcelServiceProvider"`.
- [x] 1.3 RED: write `tests/Unit/Exports/ResponseExportTest.php` asserting `headings()` order (Scenario: "Headers match form fields in display order") and `map()` per type (Scenarios: "Values match stored response data", "Multi-value cell is comma-separated", "Metadata columns present") + empty form.
- [x] 1.4 GREEN: create `app/Exports/ResponseExport.php` implementing `FromCollection` + `WithHeadings` + `WithMapping`; constructor `__construct(Form $form)`; `collection()` eager-loads `values.formField`, orders by `submitted_at, id`; cells delegate to `ResponseValueFormatter::format`.
- [x] 1.5 REFACTOR: extract `[form_field_id => column_index]` lookup; trim dead code; re-run unit tests.

## Phase 2: Export Action Wiring

- [x] 2.1 RED: write `tests/Feature/Filament/ExportActionTest.php` covering 200 + xlsx content-type + filename match (Scenario: "Filename follows convention") + bytes round-trip parse (RNF-61) + cross-creator denied (Scenario: "Non-owner cannot export") + both surfaces (Scenarios: "Owner exports from responses header", "Owner exports from Form Edit header").
- [x] 2.2 GREEN: add `exportResponsesAction(): Action` static factory to `app/Filament/Resources/FormResource.php` mirroring `publishAction()`; uses `Excel::download(new ResponseExport($record), "form-{$record->slug}-responses-".now()->format('Y-m-d').'.xlsx')`; `->authorize('view')`.
- [x] 2.3 GREEN: mount action in `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` via `getHeaderActions()`.
- [x] 2.4 GREEN: mount action in `app/Filament/Resources/FormResource/Pages/EditForm.php` via `getHeaderActions()`.
- [x] 2.5 REFACTOR: extract filename builder if duplicated between mounts; re-run feature tests.

## Phase 3: Realtime Polling

- [x] 3.1 RED: write `tests/Feature/Filament/RealtimePollTest.php` asserting `wire:poll` directive with `10s` + `visible` present in rendered HTML (Scenario: "Poll active on responses table") and a new record appears on `->call('$refresh')` (Scenario: "New response appears without manual reload").
- [x] 3.2 GREEN: add `->poll('10s, .visible')` to the `Table` in `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php`.
- [x] 3.3 REFACTOR: confirm poll scope does not leak to other pages (Scenario: "Poll not active on other pages"); re-run feature tests.

## Phase 4: Finalize

- [x] 4.1 Run full `php artisan test` (existing 197 + new); all green (208 / 602 assertions).
- [x] 4.2 Verify each proposal Success Criteria checkbox; mark green.
- [x] 4.3 Commit per `work-unit-commits` skill (one commit per work unit if chained).
