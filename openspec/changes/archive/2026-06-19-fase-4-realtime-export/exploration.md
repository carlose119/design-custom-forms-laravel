# Exploration: Fase 4 — Realtime + Excel Export

## Current State

Fases 0–3 are complete: Laravel 13 + Filament 5 + Livewire 3 + Pest 4, strict TDD
enabled. The Form Resource exists with a `ResponsesRelationManager` rendered as a
tab on `EditForm` (default sort `submitted_at desc`, 25/page, ViewAction modal
that already uses `ResponseValueFormatter` and renders `metadata` as a
KeyValueEntry). The Form list table shows `responses_count` via
`counts('responses')`. Cross-creator isolation is enforced at three layers:
`FormResource::getEloquentQuery()`, `FormPolicy`, and the relation manager
inheriting the owner scope.

Data is already columnar (one `ResponseValue` per field, see
`response-data` spec), so Excel export maps directly to a single
`Response::with('values.formField')` query. The `Response` model already
carries `submitted_at` and a JSON `metadata` column (`ip`, `user_agent`).

Stack relevant to Fase 4: `livewire/livewire` is in the tree, but
`maatwebsite/excel` is NOT installed (absent from `composer.json` and
`vendor/`). `wire:poll` is available out of the box on any Livewire
component — including RelationManagers.

No `app/Exports` directory exists yet. No `state.yaml` or other change
artifacts exist for `fase-4-realtime-export`.

## Affected Areas

- `composer.json` — add `maatwebsite/excel: ^3.1` (new dep).
- `app/Exports/ResponseExport.php` (new) — `FromCollection` + `WithHeadings`
  + `WithMapping` exporter; reads `Form` and renders rows.
- `app/Filament/Resources/FormResource/RelationManagers/ResponsesRelationManager.php`
  — add `->poll(string)` to the table; mount an `Action` that triggers
  the download. Will reuse `ResponseValueFormatter` for cell rendering.
- `app/Filament/Resources/FormResource/Pages/EditForm.php` — alternative
  surface for the export action (header), if trigger is Edit page instead
  of the relation manager.
- `app/Filament/Resources/FormResource.php` — alternative surface for the
  export action (header), if trigger is Edit page header.
- `app/Filament/Resources/FormResource/Pages/ListForms.php` — only if a
  list-row action is chosen (see comparison below).
- `app/Models/Response.php`, `app/Models/Form.php` — read-only access via
  existing relations; no model changes expected unless we add an
  `Exportable` query scope.
- `routes/web.php` — only if we choose a controller route over a Filament
  Action URL.
- `tests/Unit/Exports/ResponseExportTest.php` (new) — unit tests for the
  export class (headings, mapping, checkbox decoding, radio label
  resolution, empty form).
- `tests/Feature/Filament/ResponsesRealtimeExportTest.php` (new) —
  feature tests for the polling + download action (returns XLSX,
  content-disposition, isolation).
- `config/excel.php` (new, published from package) — extension config;
  no expected edits.
- `openspec/specs/responses-panel/spec.md` — delta: add realtime and
  export requirements.
- `openspec/changes/fase-4-realtime-export/{exploration,proposal,design,tasks,specs,verify-report}.md`
  — SDD artifacts for this change.

## Approaches

### 1. Realtime transport

| Option | Pros | Cons | Effort |
| --- | --- | --- | --- |
| `wire:poll="10s"` on RelationManager | Zero infra, ships with Livewire, no JS; PRD §6 explicitly endorses polling for MVP; pairs naturally with the existing `submitted_at desc` sort so the new row just appears at the top | Latency floor = poll interval; creates one HTTP request per creator tab per interval; small CPU cost on Filament bootstrap | Low |
| Laravel Echo + Pusher/Ably | Sub-second push; scales to many open tabs; no wasted polls | Requires a WebSocket broker (Pusher, Ably, Soketi), env config, third-party cost or self-host; PRD §6 marks it as future | High |
| Livewire `dispatch` events from public submit | No polling, no broker; reactive push within the same Livewire context | Public submission is a Livewire form, not a relation manager; events only reach the same tab/window without a backend; would need Echo anyway for cross-user push | Medium-High |

**Pick: `wire:poll` at 10s.** PRD §6 explicitly says MVP starts with polling;
the relation manager is the natural surface (the creator is staring at it);
10s is the sweet spot — responsive for a "live" feel, low enough request
rate to keep a tab open for hours without load issues. The relation
manager table re-queries on each poll, so the `modifyQueryUsing`
eager-loads `values.formField` once per poll to avoid N+1 in the modal.

### 2. Export library

| Option | Pros | Cons | Effort |
| --- | --- | --- | --- |
| `maatwebsite/excel` (Laravel-Excel) | PRD §6 names it; chunked `FromCollection` for 10k+ rows; queued exports via `ShouldQueue` for free later; first-class Laravel integration; CSV/Excel switchable later | New composer dep; adds ~5MB; learning curve for `WithHeadings`/`WithMapping` | Low (1 new class) |
| `phpoffice/phpspreadsheet` direct | No wrapper; full API control | Reinvented chunking/streaming; more code; more bugs around memory; PRD doesn't endorse it | Medium |
| Raw `fputcsv` to a `.xlsx` rename | Zero deps | Not a real `.xlsx` (RNF-61 requires Excel/Sheets/Calc to open it correctly); fails the spec | Low but invalid |

**Pick: `maatwebsite/excel: ^3.1`.** It's the PRD choice, the only one that
satisfies RNF-61 (real `.xlsx` opened in Excel/Sheets/Calc) and RNF-03
(10k rows < 10s) via its `FromCollection` chunked reader. The wrapper
gives us `ShouldQueue` for free when we need to move off sync.

### 3. Export trigger location

| Option | Pros | Cons | Effort |
| --- | --- | --- | --- | --- |
| `EditForm` header action | Discoverable (creator is on the form's edit page, looking at the response tab); consistent with `publish`/`pause`/`close` header actions; the URL can carry `record=form` so the policy can authorize via `FormPolicy::view` | Triggers an action while a RelationManager tab is mounted — fine, action redirects to a download | Low |
| `ListForms` row action | Accessible from the index without opening the form | Hidden in the row's overflow menu; competes with `Edit`/`Duplicate`/`Delete`/status actions; no visual cue that the form has responses | Low |
| `ResponsesRelationManager` header action | Co-located with the data being exported; only meaningful when the user is viewing responses | Lives in a tab inside another page; the relation manager header is small; some users may never click into the tab | Low |
| Dedicated public route (`/admin/forms/{form}/export.xlsx`) | Bookmarkable; testable with a plain HTTP test; no Filament lifecycle to mock | Splits the surface; URL hygiene (CSRF, signed URL) | Low |

**Pick: `ResponsesRelationManager` header action** with the Edit page
header action as a secondary trigger. Primary placement puts the export
button next to the data it exports; secondary on `EditForm` covers the
"opened the form to manage fields" case. Both go through a single
`FormResource::exportResponsesAction()` static factory (mirrors the
existing `publishAction()` pattern) so logic lives in one place.

### 4. Export structure (RF-61, RF-62)

- **Class**: `App\Exports\ResponseExport implements FromCollection,
  WithHeadings, WithMapping, WithColumnFormatting`.
- **Constructor**: takes `Form $form`. The form is the security anchor:
  the resource route + policy already guarantee `$form` belongs to the
  authenticated creator.
- **Headings** (order matters, RF-62):
  1. `#` — sequential row number
  2. `Submitted at` — ISO-8601
  3. `IP` — `metadata->ip` or empty
  4. `User agent` — `metadata->user_agent` or empty
  5. Then one column per `FormField` ordered by `sort_order` (label as
     header; falling back to `key` if label is empty — defensive).
- **Mapping**: for each `Response` in the chunked collection, produce a
  flat array. Use a `[form_field_id => column_index]` map pre-built from
  `$form->fields` so lookups are O(1). Cell value = `ResponseValueFormatter::format($field->type, $value, $field->options ?? [])` — single
  source of truth shared with the modal.
- **Source query**: `$form->responses()->with('values.formField')->orderBy('submitted_at')->orderBy('id')` — order is monotonic so re-exports
  are stable.

### 5. Export scope

- **All responses** (RF-60, US-50). No date filter (US-51 = V1.1; explicitly
  out of scope this phase).
- The action is visible on every form, regardless of status. Empty
  form → action still works, just downloads a header-only xlsx (valid
  file, empty data sheet). This is a known RNF-21 property: never
  produce a partial file.

### 6. Synchronous vs queued

- **Sync for MVP.** RNF-03 budgets 10k rows < 10s, which the chunked
  `FromCollection` reader can hit without a queue. Filament Actions
  can return a `BinaryFileResponse` directly — the browser shows the
  download dialog while the request blocks.
- **Queue path documented.** The `ResponseExport` class will implement
  the minimum surface needed to flip to `ShouldQueue` later (no
  controller state, single `Form` arg, deterministic query). Switching
  is a one-line change in the action: return a `Notification` that
  sends a signed download URL when the queued file is ready. Not built
  now.

### 7. Export testing strategy

| Layer | Pros | Cons | Thoroughness |
| --- | --- | --- | --- |
| Unit test on `ResponseExport` (build collection + headings + map one row) | Fast, hermetic, no Filament/IO; pins down RF-61, RF-62, checkbox decoding, radio label, empty form | Doesn't prove the download path works end-to-end | High for logic, none for HTTP |
| Feature test that hits the action and asserts `BinaryFileResponse` headers + parses the returned xlsx | Catches routing, auth, filename, MIME, CSRF, and that the bytes are a real xlsx | Slower; needs `maatwebsite/excel` facades in the test env | High for HTTP, partial for logic |
| File-parse assertion via `::load($path)` and read back the cells | Catches "the file is openable in real Excel" — RNF-61 | Extra dep on the spreadsheet reader | Highest overall |
| Snapshot of the full xlsx bytes | Catches accidental reordering of columns | Brittle, byte-level | Overkill |

**Pick: unit + feature-with-parse.** Unit covers RF-61/62/checkbox/radio/empty;
feature covers the download surface, scope by `user_id`, and the
filename. Use `maatwebsite/excel\Facades\Excel::store()` in tests to
write to `Storage::fake('local')` and then re-load with the same package
to assert cell values — no extra dep, RNF-61 verified at the parsing
layer.

### 8. Realtime indicator (RF-51)

- A small "Last refreshed Xs ago" caption under the table updates on
  each poll. This is a 3-line Livewire `#[Computed]` that returns
  `now()->diffForHumans()` from the `submitted_at` of the newest
  response. Free, gives the creator a visible signal that polling is
  alive (RNF-04: don't degrade the browser).
- RF-52 (visual toast on new response) is V1.1 — explicitly out of scope.

## Recommendation

**Realtime**: `wire:poll="10s"` on the `ResponsesRelationManager` table,
plus a "Last refreshed Xs ago" computed caption. Polls re-issue the
existing `with(['values.formField'])` query — no N+1, no new infra.

**Export**:
1. Add `maatwebsite/excel: ^3.1` to `composer.json`.
2. New `App\Exports\ResponseExport` (FromCollection + WithHeadings +
   WithMapping) — one column per `FormField` in `sort_order`, four
   metadata columns (`#`, `Submitted at`, `IP`, `User agent`). Cells
   formatted by the existing `ResponseValueFormatter`.
3. New `FormResource::exportResponsesAction()` static factory
   (mirrors `publishAction()`). Mounted on the
   `ResponsesRelationManager` header **and** the `EditForm` header
   (primary + secondary).
4. Synchronous download via `BinaryFileResponse`. Filename:
   `responses-{form-slug}-{YYYY-MM-DD}.xlsx`.
5. Delta `responses-panel` spec: ADDED requirements for `Realtime Poll`
   and `Excel Export`.
6. Test pyramid: unit on `ResponseExport` (RF-61/62/checkbox/radio/empty)
   + feature on the action (auth, isolation, filename, parse round-trip).

**Why this combo**: it satisfies all the MVP tags (US-41, US-50, RF-50,
RF-51, RF-60, RF-61, RF-62, RNF-03, RNF-04, RNF-21, RNF-61) with one
new composer dep, one new class, and minimal touches to existing files.
The async migration is a 1-line future change.

## Risks

- **N+1 on poll**: if a creator leaves the Edit page open with 1k
  responses visible, the 10s poll would re-fetch the visible page's
  records. Mitigated because Filament's `Table` already loads
  `values.formField` via the existing `modifyQueryUsing` — and the modal
  only opens for one row. Still, watch the modal reopening pattern in
  tests.
- **Memory ceiling on huge exports**: 50k responses (RNF-30) × ~20
  values each is ~1M cells. `FromCollection` with `chunk()` keeps it
  streaming, but a synchronous PHP-FPM request still has 60–120s
  timeout on most setups. Document the soft cap: warn on the action
  if `$form->responses()->count() > 10_000`. RNF-03 is the contractual
  budget; anything beyond is the queue path.
- **Cross-creator leak via the export URL**: the relation manager
  already scopes to the owner, but the action URL must hit the same
  `FormPolicy` (or a new `export` ability returning the same boolean).
  Reuse `FormPolicy::view` rather than creating a new ability — same
  trust boundary.
- **Polling cost on shared hosting**: 10s × N open tabs is a real load
  on small VPSes. PRD §6 RNF-04 only forbids degradation of the
  *browser*; server load is implicit. Mitigation: the relation manager
  only polls when the tab is visible (Livewire's `wire:poll.visible`).
  Use that directive, not raw `wire:poll`.
- **CSV/Excel ambiguity** (US-52 = V2): hardcode `.xlsx` for now, but
  pick the `maatwebsite/excel` writer type from config so adding CSV
  later is a 5-line change.

## Ready for Proposal

Yes — all four areas (realtime transport, export library, trigger
location, structure) have a clear single pick and a documented
rejection path for the alternatives. No new design questions block
the proposal; the product-decision surface for the proposal-question
round is:

1. **Poll interval**: 5s / 10s / 30s. (Recommendation: 10s +
   `wire:poll.visible` so the browser only polls when the tab is
   focused.)
2. **Export trigger location**: RelationManager header (primary) +
   EditForm header (secondary) / EditForm header only / RelationManager
   header only. (Recommendation: both — discoverable from the page
   you're on, and the relation manager is where the data lives.)
3. **Sync vs queued for MVP**: sync vs document-only-queue-path.
   (Recommendation: sync for MVP, queue path documented but not
   implemented.)
4. **Metadata columns in Excel**: which subset of
   `#, submitted_at, ip, user_agent` ships in v1. (Recommendation: all
   four — RF-61 explicitly lists "submission date and identifier";
   `ip` and `user_agent` are already captured in the JSON metadata
   column and cost nothing to add.)
5. **Filename convention**:
   `responses-{form-slug}-{YYYY-MM-DD}.xlsx` vs
   `responses-{form-id}-{YYYY-MM-DD}.xlsx` vs
   `{form-title}-{YYYY-MM-DD}.xlsx` (slugified). (Recommendation: use
   the existing 20-char `form->slug` + ISO date — already unique, no
   extra work, safe for filesystems.)
