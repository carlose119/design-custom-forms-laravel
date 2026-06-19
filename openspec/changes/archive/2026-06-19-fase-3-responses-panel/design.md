# Design: Fase 3 — Responses Panel

## Technical Approach

Ship a Filament v5 `RelationManager` attached to `FormResource::getRelations()`. The existing `EditForm` (extends `EditRecord`, inherits `HasRelationManagers`) renders it as a tab below the form: the table covers US-40, a row `ViewAction` opens an infolist modal for US-42, and a `responses_count` column on `FormResource::table()` covers RF-40. No model/migration/policy changes — RNF-13 isolation is inherited from `FormResource::getEloquentQuery()` and the cross-creator `EditForm` gate already exists in `FormPolicy` + the existing "Cross-creator denied" test. Pure Filament/Livewire surface.

## Architecture Decisions

| # | Choice | Alternatives | Rationale |
|---|--------|--------------|-----------|
| 1 | `ResponsesRelationManager` on `FormResource::getRelations()` | Standalone `ResponseResource` (+policy, +scope, +files); custom Filament page | Idiomatic "related records of THIS form"; `ownerRecord` cascade gives RNF-13 for free |
| 2 | `ViewAction` modal with `infolist()` | `ViewRecord` page (needs `ResponseResource`); external route | One-click inline, no extra resource, testable via `callTableAction('view', $r)` |
| 3 | `TextColumn::make('responses_count')->counts('responses')` on `FormResource::table()` now | Defer to V1.1 | RF-40 mandates it; one aggregate query against the existing `form_id` index; trivially reversible |
| 4 | `modifyQueryUsing(fn ($q) => $q->with(['values.formField']))` on RelationManager query | Load only in `ViewAction` closure | Prevents N+1 in both table and modal; bounded by field count (≤50) |
| 5 | Single `formatStateUsing` closure on a value `TextEntry` inside a `RepeatableEntry`, switching on `formField->type` | Per-type components (overkill); `ViewEntry` Blade (less declarative) | One source of truth, easy to extend in V1.1, unit-testable |
| 6 | `->defaultSort('submitted_at','desc')->defaultPaginationPageOption(25)` | Sort by `id desc` (ignores `(form_id, submitted_at)` index) | Leverages composite index (RNF-31); matches product decisions #4 + #6 |
| 7 | `KeyValueEntry` for metadata inside the same infolist | Separate Blade `ViewEntry` | Native component; `metadata` already cast to array on `Response` |
| 8 | TDD: `Livewire::test(ResponsesRelationManager::class, ['ownerRecord'=>$form,'pageClass'=>EditForm::class])` + `callTableAction('view',$r)` | Test via `EditForm` page | Mirrors `HasRelationManagers::getRelationManagersContentComponent` wiring; faster, focused |

## Data Flow

```
GET /admin/forms/{form}/edit
  FormResource::getEloquentQuery() → scope user_id → Form
  EditForm (EditRecord + HasRelationManagers)
    FormResource::getRelations() → [ResponsesRelationManager]
    mount({ ownerRecord: $form, pageClass: EditForm::class })
  Table 25/page, sort submitted_at DESC
    row click → ViewAction
      modifyQueryUsing eager-loads values.formField
      Modal Infolist
        • RepeatableEntry (values): formField.label + formatStateUsing
        • KeyValueEntry (metadata): IP, user_agent
GET /admin/forms → ListForms → responses_count column (withCount)
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Create | Table (id as `#`, submitted_at sortable), `modifyQueryUsing` eager-load, `defaultSort`/`defaultPaginationPageOption`, `recordActions([ViewAction::make()->infolist(...)])`, infolist with `RepeatableEntry` + `KeyValueEntry` |
| `app/Support/ResponseValueFormatter.php` | Create | Static `format(FormFieldType, mixed $value, array $options): string` — checkbox→`implode(', ', $v)`, radio/select→`$options[$v] ?? $v`, else→raw |
| `app/Filament/Resources/FormResource.php` | Modify | Add `getRelations(): array { return [ResponsesRelationManager::class]; }`; append `TextColumn::make('responses_count')->counts('responses')->label('Responses')` to `table()` |
| `app/Filament/Resources/FormResource/Pages/EditForm.php` | Unchanged | `EditRecord` already pulls `getRelations()`; tab appears automatically |
| `tests/Feature/Filament/ResponsesRelationManagerTest.php` | Create | Strict TDD coverage (below) |

## Interfaces / Contracts

**`ResponsesRelationManager`** (extends `Filament\Resources\RelationManagers\RelationManager`):

```php
protected static string $relationship = 'responses';
protected static ?string $title = 'Responses';

public function table(Table $table): Table
{
    return $table
        ->modifyQueryUsing(fn (Builder $q) => $q->with(['values.formField']))
        ->columns([
            TextColumn::make('id')->label('#'),
            TextColumn::make('submitted_at')->dateTime()->sortable(),
        ])
        ->defaultSort('submitted_at', 'desc')
        ->defaultPaginationPageOption(25)
        ->recordActions([ViewAction::make()->infolist(fn (Schema $s) => $s->components([
            RepeatableEntry::make('values')->schema([
                TextEntry::make('formField.label')->label('Field'),
                TextEntry::make('value')->formatStateUsing(
                    fn ($state, ResponseValue $r): string =>
                        ResponseValueFormatter::format($r->formField->type, $state, $r->formField->options ?? [])),
            ]),
            KeyValueEntry::make('metadata')->keyLabel('Key')->valueLabel('Value'),
        ]))]);
}
```

**`ResponseValueFormatter::format()`** — single switch on `FormFieldType`: `Checkbox`→`implode(', ', $value)`; `Radio`/`Select`→`$options[$value] ?? $value`; else→`$value` verbatim. Date passes through as stored `Y-m-d` (spec "human-readable date form"; richer `Carbon` formatting is a future tweak).

**`FormResource::getRelations()`**: `return [ResponsesRelationManager::class];`
**`FormResource::table()`**: append `TextColumn::make('responses_count')->counts('responses')->label('Responses')` between `status` and `created_at`.

## Testing Strategy (Strict TDD)

| Layer | Scenario | Approach |
|---|---|---|
| Feature | Table renders owner responses only; empty state at 0 | `Livewire::actingAs($a)->test(ResponsesRelationManager::class,['ownerRecord'=>$aForm,'pageClass'=>EditForm::class])->assertCanSeeTableRecords([$r])->assertCanNotSeeTableRecords([$bResponse])`; empty form → `assertSeeText('No responses')` |
| Feature | Default sort submitted_at desc; pagination 25 | 3 distinct timestamps → `assertSeeTextInOrder`; 30 rows → 25 visible + page-2 link |
| Feature | ViewAction modal shows all values in sort_order | 3 fields + 1 response; `callTableAction('view',$r)->assertSeeTextInOrder([field labels + values])` |
| Feature | Per-type formatting: checkbox comma, date as date, radio shows option label | `ResponseValueFactory::checkbox()`→`'A, B'`; value `'2026-06-01'`→date; `options=['yes'=>'Yes please']` key `'yes'`→label |
| Feature | Metadata footer shows IP + user_agent | Seed metadata; `assertSeeText($ip)->assertSeeText($ua)` |
| Feature | `responses_count` on Form list | Seed N; `Livewire::test(ListForms::class)->assertSeeText((string)$n)` |
| Feature | Cross-creator isolation cascade | `Livewire::actingAs($a)->test(EditForm::class,['record'=>$bForm->id])` → 403/404 (upstream gate re-asserted) |
| Unit | `ResponseValueFormatter` per type | 4 inputs → expected strings (no Livewire mount) |

Order: RED for empty class → GREEN render → REFACTOR → repeat per scenario. Each new test must be RED before its production code lands.

## Migration / Rollout

No migration required. Additive: one new Filament class, one helper, two lines in `FormResource.php`. Rollback = delete the new class + remove the two modified lines. Existing 176 tests remain green.

## Open Questions

None blocking. Product decisions resolved in proposal.
