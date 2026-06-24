# Tasks: v1-1-date-range-export

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~100-150 (1 modified Export class + 1 modified Resource + new test file) |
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
| 1 | Date-range export filtering (US-51) | PR 1 (or single) | Base: `main`; includes Export class edit + Resource edit + new Pest cases + delta spec already authored. |

## Phase 1: Date-Range Export (TDD)

- [x] 1.1 RED: create `tests/Feature/Filament/DateRangeExportTest.php` — add case `exports all responses when no date filter is provided (No date filter exports all)` using `Livewire::actingAs($user)->test(EditForm::class, ['record' => $form->getKey()])->callAction('export')`; parse the downloaded xlsx and assert row count equals total responses.
- [x] 1.2 RED: same file — add case `filters responses after the from date (From date filters responses)`; create responses across multiple days, set from date to a specific day, assert only responses on or after that day are exported.
- [x] 1.3 RED: same file — add case `filters responses before the to date (To date filters responses)`; create responses across multiple days, set to date to a specific day, assert only responses on or before that day are exported.
- [x] 1.4 RED: same file — add case `filters responses within a date range (Both dates filter range)`; create responses across multiple days, set both from and to dates, assert only responses within that inclusive range are exported.
- [x] 1.5 RED: same file — add case `produces header-only file when no responses match the date range (No responses in range)`; create responses outside the range, assert only header row is exported.
- [x] 1.6 GREEN: modify `app/Exports/ResponseExport.php` — add optional `?Carbon $from = null` and `?Carbon $to = null` parameters to constructor; in `collection()` method, add conditional `where('submitted_at', '>=', $from)` and `where('submitted_at', '<=', $to)` when parameters are provided.
- [x] 1.7 GREEN: modify `app/Filament/Resources/FormResource.php` — update `exportResponsesAction()` to include `DateTimePicker` fields for "From" and "Until" in the action modal; pass the date values to `ResponseExport` constructor.
- [x] 1.8 REFACTOR + full suite green — run `php artisan test`; confirm all 1.1-1.5 pass and no prior export tests regressed.

## Phase 2: Finalize

- [x] 2.1 Run full `php artisan test` green (existing suite + the 5 new cases). Cross-check the Success Criteria from `proposal.md`: export with no date filter includes all responses, from date filters responses after that date, to date filters responses before that date, both dates filter responses in range, no responses in range produces header-only file, full suite green.
- [x] 2.2 Commit per `work-unit-commits`: one commit for the test additions (RED), one commit for the Export class and Resource changes (GREEN + refactor). Optional docs commit if any inline comment is added.
- [x] 2.3 Sanity check the delta spec `openspec/changes/v1-1-date-range-export/specs/excel-export/spec.md` matches the implemented behavior before handing off to `sdd-verify`.