# Exploration: fase-1-form-builder

Fase 1 — Form model + FormField model + Filament v5 Form Resource CRUD + visual field builder
(constructor de campos). Builds on the Fase 0 scaffold (Laravel 13 + Filament v5.6.7 + Livewire 4 +
MariaDB + Pest v4, strict TDD enabled). Public URL rendering is out of scope (Fase 2); only the
slug column + generation logic land here.

## Current State

The repo has real, committed code from Fase 0:

- **`app/Models/User.php`** — `Authenticatable` implementing `FilamentUser` + `MustVerifyEmail`.
  `canAccessPanel()` returns `true` for any authenticated user. Uses PHP 8 attribute fillables
  (`#[Fillable([...])]`). No relationships yet. Fase 1 adds `forms(): HasMany`.
- **`app/Providers/Filament/AdminPanelProvider.php`** — panel at `/admin`, Amber primary,
  native Filament auth (login/registration/passwordReset/emailVerification/profile). Auto-discovers
  resources via `->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')`
  — a `FormResource` placed there is picked up with zero panel wiring.
- **`app/Filament/Widgets/MyFormsWidget.php`** + `resources/views/filament/widgets/my-forms.blade.php`
  — placeholder "My Forms" empty state with a disabled "New Form" button, rendered on the dashboard.
  `tests/Feature/Panel/DashboardTest.php` asserts `assertSee('You have no forms yet')`. Fase 1 either
  replaces this widget with a real Form Resource list or keeps it as a dashboard summary linking to
  the resource — the existing test must be reconciled.
- **`routes/web.php`** — only `GET /` → `public.home`. Fase 1 does **not** touch public routes
  (publishing/URL is Fase 2).
- **`database/migrations/`** — only `users`, `cache`, `jobs`. Fase 1 adds `forms` + `form_fields`.
- **`composer.lock`** — `filament/filament v5.6.7` (all filament/* at 5.6.7), `livewire/livewire v4.3.1`,
  `pestphp/pest v4.7.3`, `pestphp/pest-plugin-laravel v4.1.0`. PHP `^8.3` (backed enums supported).
- **`tests/Pest.php`** — binds `Tests\TestCase` + `RefreshDatabase` to both `Feature` and `Unit`,
  against the MariaDB test DB. Established test idioms: `User::factory()->create()`, `Livewire::test(...)`,
  `->fillForm()->call()->assertHasNoFormErrors()`, `Notification::fake()`, `actingAs`, `assertRedirect`.
- **`database/factories/UserFactory.php`** — has an `unverified()` state; Fase 1 adds `FormFactory` +
  `FormFieldFactory` following the same `definition()`/state pattern.

### Filament v5 facts verified against vendored source (non-obvious)

1. **No `assertCanCreateRecord` / `assertCanListRecords` / `assertCanEditRecord` in v5.** Those were
   Filament v3 (`Filament\Resources\Testing\TestsResources`). In v5 you TDD a Resource by
   Livewire-testing the **Page classes** directly: `Livewire::test(CreateRecord::class)->fillForm([...])->call('create')->assertHasNoFormErrors()`,
   then assert DB state. List testing uses table helpers `assertCanSeeTableRecords()`,
   `assertCountTableRecords()` (`Filament\Tables\Testing\TestsRecords`). Form-level helpers
   `fillForm`, `assertHasFormErrors`, `assertHasNoFormErrors`, `assertFormFieldExists`,
   `assertFormFieldVisible` come from `Filament\Forms\Testing\TestsForms`.
2. **Resource scoping** — override `Resource::getEloquentQuery()` to add `->where('user_id', auth()->id())`.
   Inject `user_id` on create via `CreateRecord::mutateFormDataBeforeCreate()`. Both confirmed present
   (`CreateRecord.php:235`, `Resource.php:88`).
3. **Repeater** (`filament/forms/src/Components/Repeater.php`) supports `addable()`, `deletable()`,
   `reorderable()`, `reorderableWithDragAndDrop()`, `orderColumn('sort_order')` (writes the order
   column), `relationship()` (binds a `HasMany` + auto-saves/sorts), `defaultItems()`, `itemLabel()`,
   and the `CanLimitItemsLength` trait (max fields). Per-item conditional visibility via
   `->visible(fn ($get) => in_array($get('type'), [...]))` to show the `options` editor only for
   radio/checkbox/select.
4. **ReplicateAction** (`filament/actions/src/ReplicateAction.php`) exists with `beforeReplicaSaved()`
   / `afterReplicaSaved()` hooks — but it replicates only the parent row. Duplicating a Form's fields
   must be done manually in `afterReplicaSaved` (`$replica->fields()->saveMany($original->fields->replicate())`).
5. **All MVP field-type components exist**: `TextInput`, `Textarea`, `Select`, `Radio`, `Checkbox`,
   `CheckboxList`, `DatePicker`, `Toggle`, `KeyValue`, `Builder` — all in `filament/forms/src/Components`.

## Affected Areas

- `app/Models/User.php` — add `forms(): HasMany` relationship.
- `app/Models/Form.php` (NEW) — Form Eloquent model, `FormFieldType`/`FormStatus` backed enums,
  `user()` belongsTo, `fields()` hasMany, slug generation, `Replicate` support.
- `app/Models/FormField.php` (NEW) — FormField model, `form()` belongsTo, `options` JSON cast.
- `database/migrations/xxxx_create_forms_table.php` (NEW) — `forms` table.
- `database/migrations/xxxx_create_form_fields_table.php` (NEW) — `form_fields` table with
  `onDelete('cascade')` on `form_id` (US-32 cascade; responses arrive in Fase 2).
- `database/factories/FormFactory.php`, `database/factories/FormFieldFactory.php` (NEW).
- `app/Filament/Resources/FormResource.php` (NEW) + Pages (`List`, `Create`, `Edit`, optional `View`)
  + `getEloquentQuery()` user scope + `mutateFormDataBeforeCreate` user_id injection.
- `app/Filament/Resources/FormResource/Pages/` (NEW) — `CreateForm`, `EditForm`, `ListForms`.
- `app/Filament/Widgets/MyFormsWidget.php` + its blade view — reconcile/replace with real list.
- `tests/Feature/Panel/DashboardTest.php` — existing `assertSee('You have no forms yet')` test must be
  updated (the empty-state string disappears when a real resource exists).
- `tests/Feature/Forms/` (NEW) — Pest tests for model, resource CRUD, scoping, builder, duplicate, delete.
- `app/Enums/` (NEW, optional) — `FormFieldType`, `FormStatus` backed enums.

## Approaches

### 1. Field builder UX — how creators add/reorder/edit/delete fields

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Filament Repeater** on Create/Edit page, bound to `fields()` HasMany via `->relationship()->orderColumn('sort_order')` | Single-page UX (US-10…US-14 in one screen); native drag-and-drop reorder + add/delete; auto-persists `sort_order`; conditional `options` editor trivial via `->visible()`; matches Filament idioms; best TDD story (test the whole Create page at once) | Heavy DOM if a form has many fields (acceptable for MVP; RNF-30 implies moderate field counts); one big Livewire component | Low–Medium |
| **B. Relation Manager** (FormFields as a related manager on Edit page) | Cleaner separation; fields managed independently of form metadata | Two-step UX (create form, then manage fields); cannot build fields while creating the form; more files; weaker fit for "build a form" story | Medium |
| **C. Separate FormField Resource** with `form_id` filter | Full per-field CRUD | Clunky — navigating between two resources to build one form; poor UX for a form builder; most files | High |

**Recommendation: A (Repeater).** It is the idiomatic Filament v5 answer for a "build a list of child
rows inline", directly satisfies US-11/US-12/US-13/US-14 in one screen, and has the cleanest TDD
path (one `Livewire::test(CreateForm::class)->fillForm([...fields...])->call('create')` covers form +
fields together). `orderColumn('sort_order')` auto-handles RF-14 reordering persistence.

### 2. Slug strategy for the non-enumerable public URL (RNF-14)

| Approach | Pros | Cons | RNF-14 compliance |
|----------|------|------|-------------------|
| **A. UUID** (`Str::uuid()`) | Universally unique; zero collision worry; no title dependency | 36 chars (longer URLs); visually noisy | Yes (non-sequential) |
| **B. `Str::random(20)`** | Compact; fully random/non-enumerable; no title dependency; trivial | Must enforce uniqueness on generation loop (rare collisions) | Yes |
| **C. Slugified title + random suffix** (`{slug}-{random6}`) | Human-readable prefix; shareable URLs hint at topic | Title can change — slug must NOT change after creation (or URL breaks); more logic | Yes |

**Recommendation: B (`Str::random(20)`, uniqueness-guarded in a generation loop on the model).** RNF-14
demands non-enumerable; a pure random string is the simplest, has no title-coupling (titles are
editable, slugs are permanent), and keeps URLs compact. The slug is generated once on Form creation
(in `creating` model event or factory) and never mutated. (Public URL *route* is Fase 2; Fase 1 only
owns the column + generation logic.) **User input requested** — see Ready for Proposal.

### 3. FormField storage — normalized table vs JSON column

| Approach | Pros | Cons | Query/export implications |
|----------|------|------|---------------------------|
| **A. Normalized `form_fields` table** (PRD §7) | Per-field FK so `ResponseValue` can reference `form_field_id`; clean reorder via `sort_order` index; standard Eloquent relations; matches PRD §7 exactly; trivial to export "one column per field" (RF-61/RF-62) | Extra table/join | Excellent — indexed `form_id`, joins are cheap, export iterates ordered fields |
| **B. JSON column on `forms`** | One table; fewer migrations | Cannot FK a response value to a single field; reordering is array juggling; harder to query/index per field; diverges from PRD §7 and §10 data-isolation testing | Poor — export must parse JSON; breaks the normalized `ResponseValue → FormField` relation PRD §7 relies on |

**Recommendation: A (normalized table).** PRD §7 explicitly normalizes and `ResponseValue N—1 FormField`
(Fase 2) requires a stable per-field primary key. JSON would break that contract.

## Recommendation (summary)

- **Form model**: `forms` table — `id`, `user_id` (FK, indexed), `title`, `description` (nullable),
  `slug` (unique, non-enumerable via `Str::random(20)`), `status` (backed enum `FormStatus`:
  `draft|published|paused|closed`, default `draft`), `opens_at`/`closes_at` (nullable, V1.1 columns
  added now), `max_responses` (nullable unsigned int, V1.1 added now), timestamps.
- **FormField model**: `form_fields` table — `id`, `form_id` (FK, `onDelete('cascade')`, indexed),
  `type` (backed enum `FormFieldType`: text/textarea/email/number/radio/checkbox/select/date),
  `label`, `key`, `help_text` (nullable), `is_required` (bool, default false), `options` (JSON,
  nullable — `{label,value}[]` for radio/checkbox/select), `sort_order` (unsigned int, indexed),
  `validation_rules` (JSON, nullable — V1.1 column added now, unused in Fase 1), timestamps.
- **Filament Resource**: `FormResource` at `/admin/forms`, records scoped to `user_id` via
  `getEloquentQuery()`; `user_id` injected in `mutateFormDataBeforeCreate()`. List + Create + Edit
  pages. Field builder = a **Repeater** bound to `fields()` with `orderColumn('sort_order')`, the
  `options` editor shown conditionally per `type`.
- **Dashboard**: keep `MyFormsWidget` as a lightweight summary that links to the Form Resource list
  (or remove it once the resource is the landing) — reconcile the existing dashboard test.
- **Duplicate (US-31)**: `ReplicateAction` on the list row + `afterReplicaSaved` to clone fields and
  regenerate slug. **Delete (US-32)**: standard delete action + DB `cascade` on `form_fields`
  (responses cascade in Fase 2).
- **Strict TDD**: RED test first using `Livewire::test(CreateForm::class)->fillForm([...])->call('create')`
  + `assertHasNoFormErrors()` + DB assertions; then GREEN (model/migration/resource); then REFACTOR.
  Scoping tests: creator A cannot see/edit creator B's forms (drives the `getEloquentQuery` scope).

## Risks

- **Filament v5 testing-helper gap**: no v3-style `assertCanCreateRecord`. Team used to v3 helpers
  must adopt Livewire-page-level testing. Mitigated: verified helpers above; documented in design.
- **Dashboard test breakage**: `DashboardTest.php` asserts the placeholder string; introducing a
  real resource removes the empty state. Must update that test in Fase 1 (or keep the widget for the
  truly-empty case).
- **Repeater performance with many fields**: large forms produce a big Livewire payload. Acceptable
  for MVP; `CanLimitItemsLength` caps fields. Need a max-fields decision.
- **Slug uniqueness race**: `Str::random(20)` collisions are astronomically rare but a generation
  loop + unique index are required.
- **Forward-looking columns** (`validation_rules`, `opens_at`, `closes_at`, `max_responses`) added
  now for V1.1 — slight schema bloat vs. avoiding a future migration. Trade-off to confirm with user.
- **Scope leak**: any query path that bypasses `getEloquentQuery()` (custom actions, RelationManagers)
  risks cross-tenant exposure; RNF-13/RNF-13 testing must cover every entry point.

## Product decisions needing user input (for the proposal question round)

1. **Slug strategy preference** — confirm `Str::random(20)` vs UUID vs slugified-title+suffix
   (recommendation: `Str::random(20)`).
2. **Max fields per form** — propose a default cap (e.g. 50) via Repeater `maxItems()`; RNF-30 is
   silent on per-form field count.
3. **Forward-looking V1.1 columns now?** — add `validation_rules`, `opens_at`, `closes_at`,
   `max_responses` as nullable columns in Fase 1 (avoid a V1.1 migration) vs. defer them to V1.1.
   Recommendation: add now (nullable, unused by Fase 1 UI).
4. **Status field exposure in Fase 1** — include the `status` Select in the Form Resource form
   (limited to `draft` in Fase 1, publishing action in Fase 2) vs. hide the field entirely until
   Fase 2. Recommendation: include the column + enum, default `draft`, but do not expose a publish
   action in Fase 1.

## Ready for Proposal

**Yes.** Proceed to `sdd-propose`. The orchestrator should run an interactive proposal-question round
to resolve the four product decisions above before `sdd-propose` finalizes the scope/approach. No
code has been written; this is investigation only.
