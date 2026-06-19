## Exploration: Fase 3 — Responses Panel

Exploration for change `fase-3-responses-panel` (PRD §9 Fase 3, §4.5 RF-40..43, Épica 5 US-40/US-42): paginated response table and per-response detail view for the creator's Filament admin. Builds on the committed Fase 0/1/2 stack and the `Response` / `ResponseValue` models.

### In scope (Fase 3)
- **US-40** (MVP): "ver las respuestas de un formulario en una tabla paginada" → paginated table of responses for a given form.
- **US-42** (MVP): "ver el detalle de una respuesta individual" → individual response detail showing all `ResponseValue`s per `FormField`.
- **RF-40** partial: "cantidad de respuestas" on the Form list (already exposed at row level; see Open Q3).
- **RF-41**: paginated responses under a form.
- **RF-42** (status actions, already in Fase 2): not in scope.
- **RF-43**: individual response detail.

### Out of scope (deferred, do NOT pull in)
- **US-41** (real-time polling) — Fase 4.
- **US-43** (response metrics: total, completion rate, per-field) — V1.1.
- **US-44** (delete individual response) — V1.1.
- **US-50..52** (Excel export) — Fase 4 / V1.1 / V2.
- **US-33** (search/filter on form list) — V1.1.
- **RF-44** (filters on response table: by date range, by field value) — V1.1.

## Current State

Fase 0/1/2 are committed. Verified facts from the actual code:

- **Stack**: Laravel 13.8, FilamentPHP 5.6.7, Livewire 4.3.1, Pest 4, MariaDB (MySQL driver), Tailwind 4/Vite. `strict_tdd: true`.
- **`app/Models/Form.php`**: `responses()` HasMany exists (line 54-57). `user_id` Fillable. `creating` hook auto-generates 20-char slug. `duplicate()` transactional. Status transition methods `publish()`/`pause()`/`close()` (Fase 2) with guard rails. No `published_responses_count` helper or `withCount` pattern used.
- **`app/Models/Response.php`** (new in Fase 2): `form_id`, `submitted_at` (datetime cast), `metadata` (array cast). `form()` BelongsTo, `values()` HasMany. `Fillable = ['form_id', 'submitted_at', 'metadata']`. **No `id` listed in `$fillable` but `id` is the PK (auto-increment); `id` is available for row identification.**
- **`app/Models/ResponseValue.php`** (new in Fase 2): `response_id`, `form_field_id`, `value` (text). `getValueAttribute()` decoder: returns array for `FormFieldType::Checkbox`, raw string for everything else. `setValueAttribute()` JSON-encodes arrays. **`value` is intentionally NOT cast** — type depends on the related `FormField`.
- **`app/Models/FormField.php`**: casts `type` → `FormFieldType`, `options` → array. Has `form()` BelongsTo.
- **`app/Enums/FormFieldType.php`**: 8 cases. `hasOptions()` only for radio/checkbox/select. `hasOptionsFromValue()` helper used by FormResource repeater.
- **`app/Filament/Resources/FormResource.php`**:
  - Scoped by `user_id` via `getEloquentQuery()` — list-level isolation (RNF-13).
  - Table columns: `title` (searchable, sortable), `status` (sortable), `created_at` (dateTime, sortable). **No `responses_count` column.**
  - Row actions: `EditAction`, `publishAction()`, `pauseAction()`, `closeAction()`, `duplicate` `Action`, `DeleteAction`.
  - No `getRelations()` declared → currently no RelationManagers attached.
  - `EditForm` page only adds the status actions in the header; no relation manager.
- **`app/Providers/Filament/AdminPanelProvider.php`**: `discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')` — auto-discovers any Resource under `app/Filament/Resources/`. Any new `ResponseResource` would appear in the sidebar automatically.
- **`app/Policies/FormPolicy.php`**: per-record abilities `view`, `update`, `delete`, `duplicate` — all owner-only. **No `ResponsePolicy` exists.**
- **Filament v5 `RelationManager` verified available**:
  - Artisan: `php artisan make:filament-relation-manager FormResource responses --related-model=App\\Models\\Response` (confirmed via `php artisan list | Select-String relation`).
  - `--view` flag generates a view modal for the relation manager.
  - Source: `vendor/filament/filament/src/Resources/RelationManagers/RelationManager.php`. `canViewForRecord()` defaults to `authorize('viewAny', $relatedModel)`; mount point is `ownerRecord` (the parent Form). Lazy by default.
  - `EditRecord` uses `Concerns\HasRelationManagers` — exposes `getRelations()` (Resource-level) as tabs on the edit page (verified: `vendor/filament/filament/src/Resources/Pages/Concerns/HasRelationManagers.php`).
  - `Table` API supports `recordActions([ViewAction::make()])`, `defaultSort('submitted_at', 'desc')`, `defaultPaginationPageOption(25)`, `modifyQueryUsing()`.
  - `ViewAction` (`vendor/filament/actions/src/ViewAction.php`) opens a modal with a disabled schema, supports `infolist()` / `schema()` configuration.
  - Infolist entries: `TextEntry`, `KeyValueEntry`, `ViewEntry`, `RepeatableEntry` confirmed in `vendor/filament/infolists/src/Components/`.
- **Migrations (Fase 2)**:
  - `responses`: `(id, form_id FK cascade, submitted_at nullable timestamp, metadata JSON nullable, timestamps)` + index `(form_id, submitted_at)`. RNF-31 index already in place.
  - `response_values`: `(id, response_id FK cascade, form_field_id FK cascade, value text nullable, timestamps)` + indexes on `response_id` and `form_field_id`.
- **Factories**:
  - `ResponseFactory::definition()` → `form_id: Form::factory()`, `submitted_at: now()`, `metadata: [ip, user_agent]`. **No state for "oldest" or "with values".**
  - `ResponseValueFactory::definition()` → `response_id, form_field_id, value = fake()->sentence()`. Has `checkbox()` state storing `['A','B']`. **No `forField()` helper to link a value to a specific field of a form.**
- **Tests (existing patterns)**:
  - Pest + `RefreshDatabase` against `formflow_testing` MariaDB.
  - Filament side: `Livewire::actingAs($u)->test(EditForm::class, ['record' => $form->id])` already verified.
  - `tests/Feature/Filament/FormResourceTest.php` is the reference for `callTableAction` and `assertTableActionVisible` patterns.

### Critical existing contract Fase 3 must NOT violate

- `FormResource::getEloquentQuery()` scopes by `user_id`. The RelationManager (if added) inherits the `ownerRecord` which is **already a Form owned by the current user** (because Filament loads the edit page record via the same scoped query) — so responses are doubly isolated by construction. **No `ResponsePolicy` is needed for the RelationManager path.**
- `responses` table has the index `(form_id, submitted_at)` — Fase 3 MUST `defaultSort('submitted_at', 'desc')` to leverage the index; sorting by `id` would still hit the PK (acceptable but less semantic).
- The Fase 2 public-form test asserts `$response->values->firstWhere('form_field_id', $name->id)->value` — the existing accessor returns `array|string|null`. Fase 3 detail view MUST use the same accessor and handle the `array` case (checkbox) explicitly.

## Affected Areas

- `app/Filament/Resources/FormResource.php` — register a `getRelations()` method returning the new `ResponseRelationManager` (one-line change).
- `app/Filament/Resources/FormResource/Pages/EditForm.php` — no change needed; `HasRelationManagers` trait is auto-included by `EditRecord`. The RelationManager appears as a tab below the form.
- `app/Filament/Resources/FormResource/Pages/ListForms.php` — **optionally** add a `responses_count` column on the table (see Open Q3).
- `app/Filament/Resources/FormResource.php` `table()` — optionally add `TextColumn::make('responses_count')->counts('responses')`.
- `app/Filament/Resources/FormResource/RelationManagers/ResponseRelationManager.php` (new) — the table + ViewAction.
- `app/Filament/Infolists/ResponseInfolist.php` (new, optional) — the view modal schema, or inline on the `ViewAction` via `->infolist()`.
- `app/Models/Response.php` — likely NO change (already has the relations and casts needed). Optionally add an `infolist()` method for the ViewAction to discover schema.
- `app/Models/Form.php` — likely NO change. `responses()` already exists.
- `database/factories/ResponseFactory.php` — possibly add a `withValues(int $n)` state to simplify tests (see Open Q5).
- `database/factories/ResponseValueFactory.php` — add a `forField(FormField $f)` state helper.
- `tests/Feature/Filament/ResponseRelationManagerTest.php` (new) — full coverage of the new behavior.
- `tests/Feature/Database/ResponseReadTest.php` (new, optional) — quick sanity test for any model-layer helpers added.
- `openspec/specs/form-builder/spec.md` — MODIFIED to add a "Per-form responses surface" requirement.
- New delta spec domain `response-data` or extension to `form-builder` for the panel surface (proposal decides).

## Approaches

### 1. Where to surface responses (US-40: "ver las respuestas de un formulario en una tabla paginada")

| Approach | Pros | Cons | Effort | Scoping complexity |
|----------|------|------|--------|---------------------|
| **A. Filament v5 `RelationManager` attached to `FormResource::getRelations()`** | Idiomatic Filament for "related records on parent's edit page" (1:1 match to US-40 wording: "respuestas de un formulario"); automatic isolation via `ownerRecord`; reuses the already-scoped Form edit page; `EditRecord` shows it as a tab below the form (free UI); one class; `php artisan make:filament-relation-manager` generates scaffolding; TDD with `Livewire::test(ResponseRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])` | Only visible on Edit; the form must be opened to see responses (one click extra from list) | Low | Zero (cascades from `FormResource` query scope) |
| **B. Separate `ResponseResource` (List/Create/Edit/View) at `/admin/responses`** | Full CRUD; cross-form listing possible; own sidebar entry | Needs explicit scoping (`getEloquentQuery` with `whereHas('form', fn($q) => $q->where('user_id', auth()->id()))`); needs `ResponsePolicy`; doesn't match US-40's "responses of a form" wording; cross-form listing is out of scope for MVP | Medium | High (policy + scoped query + tests) |
| **C. Both: RelationManager + ResponseResource** | Maximum flexibility | B's costs without B's benefits; duplicate scope tests; YAGNI | High | High |

**Recommendation: A (RelationManager).** The PRD says "respuestas DE un formulario" (per-form, scoped to a form), which is exactly what a RelationManager expresses — "responses of THIS form". The existing `FormResource` is already user-scoped, so the `ownerRecord` is guaranteed to be the current user's form, and the `responses()` relationship inherits the cascade. No new policy needed. US-40's "tabla paginada" is the default Filament table behavior (10/25/50 per page). US-42's "detalle de respuesta individual" maps to a `ViewAction` on each row opening a modal with the `ResponseValue`s.

### 2. Response detail view (US-42)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. `ViewAction` on the RelationManager table row** opening a modal with an `infolist()` | One click; no navigation; modal closes to the table; reuses RelationManager's row context; tests with `callTableAction('view', $response)->assertSeeText(...)`; idiomatic for "show me this one record" inside a tabular surface | Modal space is limited (not a full page) | Low |
| **B. `ViewRecord` page on a `ResponseResource`** (requires approach 1-B) | Dedicated URL; bookmarkable; better for printing / long detail | Requires separate Resource; route + page; not needed for MVP per US-42 wording | Medium |
| **C. Custom Filament `Page` rendered from a row action** | Full flexibility | Overkill; duplicates Filament's own ViewAction / ViewRecord | High |

**Recommendation: A (ViewAction on the RelationManager).** A modal with a `RepeatableEntry` (or a `TextEntry` per field) listing each `FormField.label` and the value is the cleanest UX. The values are already loaded via the `Response::values()->with('formField')` relationship; render each as `"{label}: {value}"`. The `view` flag on `make:filament-relation-manager` even scaffolds a view modal automatically.

### 3. Response table columns

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. `id` + `submitted_at` (+ `metadata.ip`)** | Minimal, sorts by `submitted_at` desc (leverages `(form_id, submitted_at)` index); `id` is a natural row number | No preview of the actual answers | Low |
| **B. First text field's value as a "summary" column** | Lets the creator see "what was answered" at a glance | Requires the form to have a first text field; ambiguity when the first field is a checkbox/select with no obvious "primary" | Medium |
| **C. `id` (rendered as "#" row number) + `submitted_at` formatted + `metadata.ip`** | Same as A but formatted for human consumption | Slight display work | Low |

**Recommendation: A or C.** US-40 says "tabla paginada" — the absolute minimum is the row identifier and the submission date. **Product decision needed (Open Q1):** include a summary column (B) or keep it lean (A/C). Lean (A: `id`, `submitted_at`, optionally `metadata.user_agent`) is the safer MVP choice; the detail view is one click away.

### 4. Response detail rendering per field type

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Definition list via a single `RepeatableEntry` over `values`**: each row is `{label: formField.label, value: value}` with a `formatStateUsing` that handles each `FormFieldType` | Single declarative schema; centralizes the human-readable rendering logic; testable | One entry component, but the formatting function is non-trivial | Low–Medium |
| **B. Plain Blade view via `ViewEntry::make('values')->view('...')`** | Full template control | Less declarative; harder to test individual field types | Medium |
| **C. Eager-load the form's fields and build a `TextEntry` per `FormField` (dynamic schema)** | Predictable ordering matching the form | Schema must be built at runtime (still doable in `infolist()` closure) | Medium |

**Recommendation: A (RepeatableEntry with per-type `formatStateUsing`).** The `value` accessor on `ResponseValue` already returns `array` for checkbox and `string|null` for everything else; a single `formatStateUsing` callback on the value entry switches on `$record->formField->type`:
- text/textarea/email/number/date: render the string as-is.
- radio/select: render the chosen key mapped to its label via `FormField.options[$key]`.
- checkbox (array): join with `, `.

This keeps the rendering logic in one place and is easy to unit-test (call the formatter on a fake `ResponseValue`).

### 5. Scoping

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Rely on `FormResource::getEloquentQuery()` → `ownerRecord` cascade (RelationManager only)** | Zero new code; `EditRecord` already loads the form via the scoped query; the RelationManager is rendered only on a form the user owns; the `responses()` relationship is read from that already-scoped form | Doesn't apply if we ever ship approach 1-B | None |
| **B. Add `ResponsePolicy` (`view`, `viewAny`) gated by `form.user_id === auth()->id()`** | Defense-in-depth; needed for any standalone `ResponseResource` | Adds policy file + tests | Medium |

**Recommendation: A.** With the RelationManager approach, the scoping cascade is automatic: the user can only reach the RelationManager from the Edit page of a form they own. The `FormPolicy` already enforces per-record access on the form itself. A `ResponsePolicy` is not required for MVP. **If** a future change adds a ResponseResource, then B becomes necessary.

### 6. Pagination

Filament tables paginate by default (`defaultPaginationPageOption(25)`) and expose `[10, 25, 50]` per page. US-40's "tabla paginada" is satisfied out of the box. **No product decision needed** — confirm 25 as the default in tests.

### 7. `responses_count` on the Form list (US-30 / RF-40 partial)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Add `TextColumn::make('responses_count')->counts('responses')` to `FormResource::table()`** | Matches RF-40 "listado de mis formularios con su estado y cantidad de respuestas"; gives the creator at-a-glance counts; uses Eloquent's `withCount` (single extra aggregate query, indexed) | Adds a column to the existing list; small N+1 risk only if you also load the form's fields — but the form list doesn't load fields | Low |
| **B. Defer to V1.1** | Keeps Fase 3 strictly to response panel scope; less change to the list page | The dashboard / list still does not show counts; US-30 not fully met; not strictly required by Fase 3 wording | None now / Low later |

**Recommendation: A (lightweight addition).** Adding `responses_count` is a one-line change with no policy implications. The dashboard already embeds the same `FormResource::table()`, so the count surfaces in both surfaces. **Product decision needed (Open Q3):** include in Fase 3 or defer?

### 8. Strict TDD implications

- RelationManager is a Livewire component, testable as `Livewire::test(ResponseRelationManager::class, ['ownerRecord' => $form, 'pageClass' => EditForm::class])`. The `ownerRecord` is passed as a mount parameter by Filament; in tests, it can be injected directly.
- The RelationManager's `canViewForRecord()` runs an `authorize('viewAny', Response::class)`; the test must assert that this passes (default `viewAny` on a model without a policy returns `true`).
- `callTableAction('view', $response)` opens the modal; assertions use `assertSeeText(...)` on the modal content.
- A scope test must verify: when creator A opens a form owned by B (already blocked at the Edit page by `FormPolicy`), the RelationManager is never instantiated. The existing `Cross-creator denied` test covers the upstream gate.
- RED-first for the new tests:
  1. "RelationManager lists only the responses of the owner form" (scoping).
  2. "Default sort is submitted_at desc" (order).
  3. "ViewAction opens a modal showing all response values keyed by field label" (detail).
  4. "Checkbox values are rendered comma-separated" (formatter).
  5. "Date values are rendered in human format" (formatter).
  6. "Pagination default is 25" (if the proposal decides 25).

## Recommendation

Adopt these Approach-A choices:

1. **RelationManager** attached to `FormResource::getRelations()` (one-line registration). `ResponseRelationManager` table shows `id` (as "#"), `submitted_at` (sortable, default desc), and optionally `metadata.user_agent` (see Open Q1).
2. **`ViewAction` on the table row** opening a modal with a `RepeatableEntry` over `values` (preload `formField`) and a `formatStateUsing` that handles each `FormFieldType` (checkbox → comma-joined array; radio/select → key mapped to label via `options`; others → string).
3. **Scoping** relies entirely on the existing `FormResource::getEloquentQuery()` cascade — no new policy.
4. **Pagination** uses Filament's default (10/25/50 per page, default 25).
5. **Add `responses_count` to `FormResource::table()`** in the same change (Open Q3 — see Risks).
6. **Strict TDD**: RED tests first for the RelationManager table, the ViewAction modal content, the per-type formatter, and the `responses_count` column.

## Risks

- **Actionability gate**: a RelationManager with `defaultSort('id', 'desc')` and no `id` column would render an empty-looking table. The `id` column MUST be present (or the table must `->recordTitleAttribute('id')` to label each row); the `recordTitleAttribute` is what the `ViewAction` modal heading uses.
- **Checkbox rendering**: the existing `ResponseValue::getValueAttribute()` already returns an `array` for checkboxes. The formatter must detect `is_array($state)` and `implode(', ')`. If a future field type (e.g. file path) is added in V1.1, the formatter must be updated — the proposal must call this out.
- **`ResponseValue` eager-loading N+1**: the detail modal renders `values` per row; without `->with('formField')`, every `value` triggers a `formField` query. Fix: the RelationManager's `modifyQueryUsing` (or the `ViewAction`'s record) should `with('values.formField')`. The view modal is one-row-at-a-time, so the cost is bounded by the number of fields (≤50).
- **`metadata.user_agent` can be very long**; if added as a column, truncate in the table. The detail modal can show it raw.
- **Infolist `RepeatableEntry` over `values`**: must sort by `formField.sort_order` to match the form's field order. Add `->modifyQueryUsing` on the infolist schema or `with(['values' => fn($q) => $q->whereHas('formField')->orderBy(...)])`. Easiest: pre-sort in the modal's record load.
- **`responses_count` introduces an aggregate query per row** on the form list. Acceptable for MVP scale (RNF-30: 100 forms/creator). Indexed by `form_id`. **If deferred to V1.1, US-30/RF-40's "cantidad de respuestas" is partially unmet in MVP.**
- **Filament v5 `getRelations()` deprecation**: confirmed `EditRecord` uses `Concerns\HasRelationManagers` which calls `$this->getResource()::getRelations()`. The Resource method is the standard pattern. No risk.
- **The Fase 2 `ResponseResourceTest` patterns** must not be confused with the future `ResponseRelationManagerTest` (RelationManager tests, not Resource tests). The new file goes under `tests/Feature/Filament/ResponseRelationManagerTest.php` (not `ResponseResourceTest.php`).
- **Strict TDD order**: the `RelationManager` test must RED on a fresh class before the class exists. The test file can use a forward-reference class name (Pest does not require the class to exist at parse time when using `Livewire::test(FQCN::class, ...)` — Pest's `it()` is a closure). Confirm by writing the first failing test for "RelationManager lists only the owner's form responses".

## Ready for Proposal

**Yes.** The orchestrator should tell the user: exploration is complete; the next phase is `sdd-propose`. Before/during the proposal, the following **product decisions need user input** (surface in the interactive proposal-question round):

1. **Response table columns**: keep it lean (`id` + `submitted_at`) or include a `metadata.user_agent` column / a "first text-field value" summary? Lean is recommended.
2. **Detail view shape**: `ViewAction` modal with `RepeatableEntry` (recommended) vs a dedicated `ViewRecord` page (requires a `ResponseResource` and a `ResponsePolicy`).
3. **`responses_count` on the Form list**: add it in this change (1 line) or defer to V1.1? Recommended: add it now (US-30 explicitly says "cantidad de respuestas").
4. **Pagination default**: 25 (Filament default) vs 50 (more rows per page for power users)?
5. **Detail modal: also show `metadata` (IP + user agent)?** Recommended: yes, in a small footer of the modal (one `KeyValueEntry`). Confirms RF-33 traceability per response.
6. **Default sort on the response table**: `submitted_at desc` (recommended — leverages the `(form_id, submitted_at)` index) vs `id desc` (insertion order, faster, less semantic).
