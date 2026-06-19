# Design: Fase 4 — Realtime Responses + Excel Export

## Technical Approach

Close PRD §9 Fase 4: (a) 10s visibility-gated poll on the
`ResponsesRelationManager` table; (b) one-click `.xlsx` export
mounted on the RelationManager header AND `EditForm` page header.
Reuses Fase 3's columnar model and `ResponseValueFormatter`. One
composer dep, one new class, plus an action mount and a `->poll()`
call. Implements `realtime-responses` + `excel-export` capabilities
and the `responses-panel` ADDED delta.

## Architecture Decisions

### Decision: Polling transport

**Choice**: `->poll('10s, .visible')` on the `Table` inside
`ResponsesRelationManager`. **Alternatives**: Laravel Echo + Pusher/Ably
(broker infra, cost); Livewire events from `PublicForm` (no cross-user
push without Echo). **Rationale**: PRD §6 endorses polling for MVP.
Filament v5 `Table::poll()` emits `wire:poll` with `.visible`, so
background tabs are silent. The 10s tick re-issues the existing
`with('values.formField')` query in `modifyQueryUsing` — no N+1, no
new infra.

### Decision: Export library

**Choice**: `maatwebsite/laravel-excel: ^3.1`. **Alternatives**: raw
`phpoffice/phpspreadsheet` (more code, no chunking); `fputcsv`
renamed `.xlsx` (invalid, fails RNF-61). **Rationale**: PRD §6 picks
it; `FromCollection` chunked reads satisfy RNF-03 (10k rows < 10s);
`WithMapping`/`WithHeadings` is one-class minimal. Laravel 13 /
PHP 8.3 compatible.

### Decision: Export class shape

**Choice**: `App\Exports\ResponseExport` implements `FromCollection`,
`WithHeadings`, `WithMapping`. Constructor `__construct(Form $form)`.
`collection()` eager-loads `values.formField`, ordered by
`submitted_at, id`. `headings()` returns `[#, Submitted at, IP, User
agent, ...field labels in sort_order]`. `map($r)` builds a
`[form_field_id => column_index]` lookup, then delegates each cell to
`ResponseValueFormatter::format(...)`. **Alternatives**: `FromQuery`
(lower memory, queue-ready); raw PhpSpreadsheet. **Rationale**:
`FromCollection` is the MVP path; the class is shaped (single `Form`
arg, deterministic query) so a one-liner swap to `ShouldQueue` +
`FromQuery` is the documented queue upgrade.

### Decision: Export trigger surface

**Choice**: Single `FormResource::exportResponsesAction()` static
factory mirroring `publishAction()`. Mounted in
`ResponsesRelationManager::getHeaderActions()` AND
`EditForm::getHeaderActions()`. **Alternatives**: relation-manager
only; edit-page only; list row action. **Rationale**: primary
co-location with the data; secondary from the page you're on. Both
share the factory; logic + `->authorize('view')` live in one place
and reuse `FormPolicy::view` (RNF-13 cascade).

### Decision: Filename, sync download, cell formatting

- **Filename**:
  `'form-'.$form->slug.'-responses-'.now()->format('Y-m-d').'.xlsx'`.
  `slug` 20-char unique (RNF-14); ISO date sorts lexicographically.
- **Sync download**: `Excel::download(new ResponseExport($record), $fn)`
  returns `BinaryFileResponse`. RNF-03 budgets 10k rows < 10s; chunked
  reader hits that. Documented `ShouldQueue` upgrade path.
- **Cell formatting**: delegate every cell to
  `ResponseValueFormatter::format(...)` — single source of truth shared
  with the Fase 3 ViewAction modal.

## Data Flow

```
Creator (Form Edit)                    Browser
   │── GET /admin/forms/{id}/edit ──────►│
   │                                      │ render Responses tab;
   │                                      │ wire:poll 10s, .visible
   │◄── Livewire poll every 10s ──────────│ re-issues with('values.formField')
   │── JSON: rows + counts ─────────────►│
   │   (creator clicks "Export")          │
   │── POST (Filament Action) ──────────►│
   │   authorize('view') → FormPolicy     │
   │   Excel::download(ResponseExport, fn)│
   │── BinaryFileResponse ──────────────►│ browser save dialog
   │
   └─ ResponseExport: Form.responses()
                       → with('values.formField')
                       → ResponseValueFormatter per cell
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `composer.json` + `composer.lock` | Modify | Add `maatwebsite/excel: ^3.1`. |
| `config/excel.php` | Create | Published from package; no edits. |
| `app/Exports/ResponseExport.php` | Create | `FromCollection` + `WithHeadings` + `WithMapping`. |
| `app/Filament/Resources/FormResource.php` | Modify | Add `exportResponsesAction(): Action`. |
| `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php` | Modify | `->poll('10s, .visible')`; add `getHeaderActions()`. |
| `app/Filament/Resources/FormResource/Pages/EditForm.php` | Modify | Append action to `getHeaderActions()`. |
| `tests/Unit/Exports/ResponseExportTest.php` | Create | Headings, mapping per type, empty form. |
| `tests/Feature/Filament/ExportActionTest.php` | Create | 200 + xlsx, filename, parse, isolation. |
| `tests/Feature/Filament/RealtimePollTest.php` | Create | `wire:poll` present; new record on re-render. |

## Interfaces / Contracts

```php
// FormResource::exportResponsesAction (factory, dual mount)
Action::make('export')
    ->label('Export XLSX')->icon('heroicon-o-arrow-down-tray')
    ->authorize('view')
    ->action(fn (Form $record) => Excel::download(
        new ResponseExport($record),
        "form-{$record->slug}-responses-".now()->format('Y-m-d').'.xlsx',
    ));

// ResponseExport skeleton
final class ResponseExport implements FromCollection, WithHeadings, WithMapping {
    public function __construct(public Form $form) {}
    public function collection(): Collection {
        return $this->form->responses()->with(['values.formField'])
            ->orderBy('submitted_at')->orderBy('id')->get();
    }
    public function headings(): array { /* [#, 'Submitted at', 'IP', 'User agent', ...labels by sort_order] */ }
    public function map($r): array { /* per-cell ResponseValueFormatter::format via [field_id => col_index] */ }
}
```

## Testing Strategy (Strict TDD)

- **Unit (`ResponseExport`)**: `headings()` order; `map()` per type
  (text, radio, checkbox, select, date, email); empty form; empty
  label falls back to `key`. In-memory fixtures; assert array shape +
  cell strings.
- **Feature (export)**: 200 + xlsx content-type; filename matches;
  bytes round-trip via `Excel::store()` + `::load()` (RNF-61).
  `callTableAction('export')` on RelationManager + `callPageAction`
  on EditForm; assert `streamedContent()` then re-parse.
- **Feature (auth)**: cross-creator denied; both mounts render for
  owner. `actingAs($other)` → 403; owner → `assertActionVisible`.
- **Feature (poll)**: `wire:poll="10s"` + `visible` present; new
  record appears on re-render. Render; assert HTML; `->call('$refresh')`
  then assert records.

## Migration / Rollout

No data migration. Rollback: `composer remove maatwebsite/excel`;
revert 6 PHP files; remove 3 test files. RNF-21: action shown only
for viewable forms; empty form yields a valid header-only xlsx.

## Open Questions

None blocking. Future: "Last refreshed Xs ago" caption (RNF-04),
`FromQuery` + `ShouldQueue` past 10k rows (RNF-03 cap), date-range
export (US-51 = V1.1).
