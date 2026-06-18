# Tasks: Fase 1 — Form Builder

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~700–850 |
| 400-line budget risk | High |
| Chained PRs recommended | Yes |
| Suggested split | PR 1 Foundation → PR 2 Resource+Dashboard |
| Delivery strategy | ask-always |
| Chain strategy | pending |

Decision needed before apply: Yes (resolved)
Chained PRs recommended: Yes
Chain strategy: stacked-to-main (resolved — PR 1 merged at 9937f4a; PR 2 this batch)
400-line budget risk: High

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | Enums, migrations, models, factories, unit tests | PR 1 | base=main; `php artisan test` (unit) green |
| 2 | Policy, FormResource+Pages, Dashboard, feature tests | PR 2 | base=PR 1 branch (feature-branch-chain) or main post-merge (stacked-to-main) |

## Phase 1: Foundation (PR 1)

- [x] 1.1 RED `tests/Unit/Models/FormTest.php`: slug auto/unique/retry (Slug Generation), casts, relations, `duplicate()` (Copy with new slug; Fields match), `User::forms()` (Persisted with owner; Titleless rejected)
- [x] 1.2 RED `tests/Unit/Models/FormFieldTest.php`: casts (type→enum, options→array, is_required→bool), `belongsTo(Form)`, key auto-gen from label on `creating` (Persisted with parent; Labelless rejected)
- [x] 1.3 GREEN `app/Enums/FormFieldType.php` (8 cases text/textarea/email/number/radio/checkbox/select/date + `hasOptions()`) and `app/Enums/FormStatus.php` (draft/published/paused/closed)
- [x] 1.4 GREEN migrations `..._create_forms_table.php` (user_id FK, title, description, slug unique, status enum default draft, validation_rules/opens_at/closes_at/max_responses nullable, timestamps) + `..._create_form_fields_table.php` (form_id FK cascade, type enum, label, key, help_text, is_required, options JSON, sort_order, timestamps)
- [x] 1.5 GREEN `app/Models/Form.php` (`booted()` creating `Str::random(20)` slug+retry, casts status→enum, `duplicate()`), `app/Models/FormField.php` (casts, `booted()` creating key=`Str::slug(label)` if empty, form-scoped collision→random suffix fallback), `app/Models/User.php` add `forms(): HasMany`
- [x] 1.6 GREEN `database/factories/{Form,FormField}Factory.php` (mirror UserFactory); REFACTOR dedup slug/key helpers; confirm MariaDB `php artisan test` green (existing 24 + new unit)

## Phase 2: Authorization + Scoping (PR 2)

- [x] 2.1 RED+GREEN `tests/Feature/Filament/FormResourceTest.php` + `app/Policies/FormPolicy.php` (view/update/delete/duplicate: `user->id === form->user_id`; auto-discovered) + `FormResource::getEloquentQuery()` scoped by `auth()->id()`: cross-creator view/edit/delete/duplicate → 403/404 (Cross-creator denied), list own only (Lists own only), create sets `user_id` (Create sets owner)

## Phase 3: Filament Resource + Repeater (PR 2)

- [x] 3.1 RED extend `FormResourceTest.php`: create/edit persist Form+Fields (Form Resource CRUD), duplicate new slug+draft+fields (Duplicate), delete cascades fields others remain (Delete Cascade), 50-cap 50th ok / 51st rejected (50-Field Cap), invalid type rejected (Invalid rejected), no publish action (Publish unavailable)
- [x] 3.2 RED `tests/Feature/Filament/FieldBuilderRepeaterTest.php`: repeater add/reorder/edit/delete (Repeater Field Builder: Add/Reorder/Delete/Edit inline), options editor visible for select / hidden for text (Conditional Options)
- [x] 3.3 GREEN `php artisan make:filament-resource Form` → `app/Filament/Resources/FormResource.php` + `Pages/{List,Create,Edit}Forms.php` (v5.6.7 generator emits List/Create/Edit only; View page deferred — Edit serves as detail view)
- [x] 3.4 GREEN FormResource schema (title required, description, status draft-only) + Repeater `fields` `relationship()->orderColumn('sort_order')` `maxItems(50)` (Select type, label, key, help_text, Toggle is_required, KeyValue options `visible` only for radio/checkbox/select)
- [x] 3.5 GREEN `mutateFormDataBeforeCreate` sets `user_id` on CreateForm; Duplicate `Action` calls `Form::duplicate()` (slug auto-regenerated on create); Delete via DB cascade; REFACTOR extract shared Create/Edit schema; feature tests green

## Phase 4: Dashboard Replacement (PR 2)

- [x] 4.1 RED update `tests/Feature/Panel/DashboardTest.php`: replace `assertSee('You have no forms yet')` with Form Resource list when forms exist (Verified creator sees the Form Resource list) + resource empty state when none (Empty state shown); unauthenticated redirects to login (Unauthenticated dashboard access redirected)
- [x] 4.2 GREEN delete `app/Filament/Widgets/MyFormsWidget.php` + `resources/views/filament/widgets/my-forms.blade.php`; create `app/Filament/Pages/Dashboard.php` rendering Form list / resource empty state; register in `app/Providers/Filament/AdminPanelProvider.php` (replace `Dashboard::class`)

## Phase 5: Finalize

- [x] 5.1 Run full `php artisan test` (existing 24 + new) green; verify all proposal Success Criteria met
- [x] 5.2 Commit per work-unit-commits skill (1–2 logical commits per PR)
