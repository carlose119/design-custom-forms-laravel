# Proposal: Fase 1 — Form Builder

## Intent

Fase 0 shipped an empty Filament v5 panel with a placeholder "My Forms" widget. Fase 1 delivers the core creator capability: build typed-field forms via a Filament Resource owned by and isolated to the authenticated creator (RNF-13). Public rendering, publishing, and responses stay out (Fase 2+).

## Scope

### In Scope
- `forms` + `form_fields` migrations (PRD §7) + `Form`/`FormField` models + factories.
- Filament v5 `FormResource` at `/admin/forms` (List/Create/Edit/View), scoped by `user_id`.
- Repeater field builder: add/reorder/edit/delete; 8 MVP types (RF-11); conditional `options` editor.
- `Str::random(20)` slug on create (RNF-14); unique + retry loop.
- Duplicate (US-31) + Delete (US-32, cascade FormFields).
- Replace placeholder `MyFormsWidget`; update `DashboardTest`.
- Forward-looking nullable columns (`validation_rules`, `opens_at`, `closes_at`, `max_responses`) added now, unused in Fase 1.
- Strict TDD (RED→GREEN→REFACTOR) per task.

### Out of Scope
- Public `/f/{slug}` rendering + publish action (Fase 2).
- `Response`/`ResponseValue` models (Fase 2/3).
- Validation-rule enforcement, date/cupo gating (V1.1 — columns only now).
- Previsualización (US-16 V1.1), lógica condicional (US-17 V2), branding (US-18 V2).

## Capabilities

### New Capabilities
- `form-builder`: Form + FormField models, FormResource CRUD scoped to creator, Repeater builder with 8 MVP types, slug generation, duplicate, delete.

### Modified Capabilities
- `app-skeleton`: the "Placeholder Dashboard" requirement is superseded by the real Form Resource list once forms exist.

## Approach

Filament v5 Resource (`make:filament-resource Form`). `getEloquentQuery()` scoped by `auth()->id()`; `user_id` injected via `mutateFormDataBeforeCreate()`. Slug generated in the Form `creating` event (`Str::random(20)`, unique, retry). Field builder = a Repeater bound to `fields()` with `orderColumn('sort_order')`; `options` editor visible only when `type ∈ {radio,checkbox,select}`. `FormFieldType` backed enum (text/textarea/email/number/radio/checkbox/select/date). `FormStatus` enum carries all 4 values; Fase 1 sets only `draft` (no publish/pause/close actions). Duplicate = `ReplicateAction` + `afterReplicaSaved` cloning fields + regenerating slug. Delete = Filament delete + DB `onDelete('cascade')`.

## Affected Areas

| Area | Impact |
|------|--------|
| `app/Models/{Form,FormField}.php`, `app/Enums/*` | New |
| `database/migrations/*_forms*.php`, factories | New |
| `app/Filament/Resources/FormResource.php` + Pages | New |
| `app/Models/User.php` | Modified (add `forms()`) |
| `app/Filament/Widgets/MyFormsWidget.php` + blade | Modified |
| `tests/Feature/Panel/DashboardTest.php` | Modified |
| `tests/Feature/Forms/*` | New |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| Repeater payload grows with fields | Low | 50-field cap |
| Cross-tenant exposure via unscoped path | Medium | Scoping tests cover every entry point |
| Filament v5 helpers differ from v3 | Medium | Test Page classes via Livewire |
| `DashboardTest` breaks on placeholder removal | Medium | Update in Fase 1 |
| Strict TDD on UI-heavy Resource | Medium | Model behavior + Livewire Page tests |

## Rollback Plan

Revert Fase 1 commit(s); `php artisan migrate:rollback` drops `forms`/`form_fields`; restore `MyFormsWidget` placeholder + `DashboardTest` to Fase 0 state. No business data lost (no responses exist yet).

## Dependencies

- Fase 0 scaffold (done): Laravel 13 + Filament v5.6.7 + Livewire 4 + MariaDB + Pest v4.
- `strict_tdd: true` active in `openspec/config.yaml`.

## Success Criteria

- [ ] Migrations run green on MariaDB
- [ ] `Form` `belongsTo(User)`/`hasMany(FormField)`, slug auto-generated unique
- [ ] `FormField` `belongsTo(Form)`, `type` cast to `FormFieldType`
- [ ] FormResource `/admin/forms` List/Create/Edit/View scoped by `user_id`
- [ ] Repeater: 8 types, reorder, conditional options, 50-field cap
- [ ] Duplicate clones Form + FormFields; Delete cascades FormFields
- [ ] Placeholder replaced; `DashboardTest` updated
- [ ] Strict TDD evidence per task
- [ ] `php artisan test` green (existing 24 + new)
