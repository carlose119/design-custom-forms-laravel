# Tasks: Fase 3 — Responses Panel

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~310–340 (helper ~40 + RelationManager ~70 + FormResource delta ~5 + 2 test files ~200) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | single PR |
| Delivery strategy | ask-always |
| Chain strategy | stacked-to-main |

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: stacked-to-main
400-line budget risk: Low

### Suggested Work Units

Not needed — single PR stays well under the 400-line review budget (no migrations, no models, no policy; one helper + one Filament class + one FormResource delta + two test files).

## Phase 1: Formatter + RelationManager (single PR)

### 1.1 RED — Unit tests for `ResponseValueFormatter`

- [x] 1.1.1 Create `tests/Unit/Support/ResponseValueFormatterTest.php` with 4 RED cases: Checkbox `['a','b']`→`"a, b"`; Radio/Select key→option label; missing key→raw; default (text/date/number/email)→raw. Run `php artisan test --filter=ResponseValueFormatterTest` — must fail.

### 1.2 GREEN — `ResponseValueFormatter` helper

- [x] 1.2.1 Create `app/Support/ResponseValueFormatter.php` with static `format(FormFieldType $type, mixed $value, array $options = []): string` — single switch per design #5: `Checkbox`→`implode(', ', $value)`; `Radio`/`Select`→`$options[$value] ?? $value`; default→`(string) $value`. Re-run `php artisan test --filter=ResponseValueFormatterTest` — must pass.

### 1.3 RED — Feature tests for `ResponsesRelationManager`

- [x] 1.3.1 Create `tests/Feature/Filament/ResponsesRelationManagerTest.php` with RED cases for all spec scenarios: Form with/without responses, Pagination 25/page, Default Sort submitted_at desc, Modal field values in sort_order, 4 per-type formatting cases, Metadata footer, responses_count (N and 0), Cross-Creator 403/404. Use `Livewire::actingAs($user)->test(ResponsesRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])` + `assertCanSeeTableRecords` / `callTableAction('view', $r)` per design #8. Run — must fail.

### 1.4 GREEN — `ResponsesRelationManager` class

- [x] 1.4.1 Create `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php`: `protected static string $relationship = 'responses'`, `protected static ?string $title = 'Responses'`, `table(Table $table)` with `->modifyQueryUsing(fn (Builder $q) => $q->with(['values.formField']))`, `TextColumn::make('id')->label('#')`, `TextColumn::make('submitted_at')->dateTime()->sortable()`, `->defaultSort('submitted_at', 'desc')`, `->defaultPaginationPageOption(25)`, `recordActions([ViewAction::make()->infolist(fn (Schema $s) => $s->components([RepeatableEntry::make('values')->schema([TextEntry::make('formField.label')->label('Field'), TextEntry::make('value')->formatStateUsing(fn ($state, ResponseValue $r) => ResponseValueFormatter::format($r->formField->type, $state, $r->formField->options ?? []))]), KeyValueEntry::make('metadata')->keyLabel('Key')->valueLabel('Value')]))])`. Re-run `php artisan test --filter=ResponsesRelationManagerTest` — must pass.

### 1.5 GREEN — Wire RelationManager + `responses_count` on `FormResource`

- [x] 1.5.1 In `app/Filament/Resources/FormResource.php`, add `public static function getRelations(): array { return [ResponsesRelationManager::class]; }` and append `TextColumn::make('responses_count')->counts('responses')->label('Responses')` to `table()` between `status` and `created_at`. Re-run full `php artisan test` — all green.

### 1.6 REFACTOR — small cleanups

- [x] 1.6.1 Run `vendor/bin/pint app/Support/ResponseValueFormatter.php app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php app/Filament/Resources/FormResource.php tests/Unit/Support/ResponseValueFormatterTest.php tests/Feature/Filament/ResponsesRelationManagerTest.php` (PSR-12). Re-run `php artisan test` — still green.

## Phase 2: Finalize

- [x] 2.1 Run `php artisan test` — confirm 176 existing + ~9 new tests are all green.
- [x] 2.2 Manually verify all 5 proposal Success Criteria: table `#` + `submitted_at` + 25/page + default sort, ViewAction modal values sorted by `sort_order` + per-type formatting + metadata footer, `responses_count` on list, cross-creator 403/404.
- [x] 2.3 Commit per `work-unit-commits` skill — single `feat(responses): add paginated responses panel on form edit` with production + tests + FormResource delta, or split formatter/RelationManager commits if reviewer-friendly.
