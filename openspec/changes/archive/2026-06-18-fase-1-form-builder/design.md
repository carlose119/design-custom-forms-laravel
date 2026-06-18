# Design: Fase 1 — Form Builder

## Technical Approach

Deliver creator-owned typed-field forms via a Filament v5 `FormResource` auto-discovered at `/admin/forms` (zero panel wiring — `AdminPanelProvider` already calls `discoverResources`). Two models (`Form`, `FormField`) with backed enums, a Repeater field builder on Create/Edit, `getEloquentQuery()` scoped by `user_id`, a `FormPolicy` for per-record authz, and `ReplicateAction` for duplicate. The Fase 0 placeholder widget is removed; the dashboard shows the form list or the resource empty state. Maps to `form-builder` spec (13 reqs) + `app-skeleton` delta (placeholder → Form list). Strict TDD via Livewire Page testing (exploration finding #256 — no v3 `assertCanCreateRecord`).

## Architecture Decisions

| Decision | Choice | Alternatives | Rationale |
|---|---|---|---|
| Field builder UX | Repeater on Create/Edit, `->relationship('fields')->orderColumn('sort_order')` | RelationManager (two-step); separate FormField Resource | Idiomatic v5; one-screen UX (US-10..14); cleanest TDD path |
| FormField storage | Normalized `form_fields` table | JSON column on `forms` | PRD §7 normalized; `ResponseValue N—1 FormField` (Fase 2) needs per-field PK; columnar export (RF-61) |
| Slug | `Str::random(20)` + unique index + retry loop on `creating` | UUID (long URL); slug+suffix (title-coupled) | User-confirmed; RNF-14 non-enumerable; compact; immutable |
| Form scoping | `getEloquentQuery()` + `mutateFormDataBeforeCreate` + `FormPolicy` | Global model scope (leaks beyond Filament) | Resource-level scoping = Filament idiom; policy covers per-record authz |
| Field types | Backed enum `FormFieldType: string` (8 cases) | String+const; spatie/enum | Native, type-safe, castable (PHP 8.1+; project ^8.3) |
| Duplicate | `ReplicateAction` + `afterReplicaSaved` clone fields + new slug | Custom job | Eloquent `replicate()` native; slug auto-regenerated on create |
| Delete cascade | DB FK `onDelete('cascade')` on `form_fields.form_id` | Model `deleting` event | DB-level guarantee survives bypassed model events |
| Forward columns | `validation_rules`/`opens_at`/`closes_at`/`max_responses` nullable now, inert | Defer to V1.1 migration | User-confirmed; avoids ALTER later |
| 50-field cap | Repeater `maxItems(50)` + server validation | No cap | User-confirmed; bounds Livewire payload |
| Dashboard | Delete `MyFormsWidget`; custom `Dashboard` page renders Form list / resource empty state | Keep widget as link (spec forbids placeholder); redirect to /admin/forms | Satisfies both app-skeleton delta scenarios; no standalone placeholder |
| Status | `FormStatus` enum (4 values); Fase 1 sets only `draft`, no publish action | Hide column | Enum ready for Fase 2; UI inert in Fase 1 |

## Data Flow

```
Creator ──login──→ /admin (Dashboard: Form list | resource empty state)
   │
   ├─ Create (title, description) → mutateFormDataBeforeCreate sets user_id
   │      → Form::creating → Str::random(20) slug (retry until unique)
   │      → Repeater: add fields (type/label/required/options) → reorder (sort_order)
   │      → save → Form + FormFields persisted (relationship auto-save)
   ├─ List (getEloquentQuery scoped by user_id) → own forms only
   ├─ Edit → same Repeater → add/reorder/edit/delete on save
   ├─ Duplicate → ReplicateAction → replicate Form (new slug on create) + clone fields
   └─ Delete → DB cascade removes FormFields
```

## File Changes

| File | Action | Description |
|---|---|---|
| `app/Models/Form.php` | Create | `belongsTo(User)`, `hasMany(FormField)`, slug on `creating`, casts `status`→enum, `duplicate()` |
| `app/Models/FormField.php` | Create | `belongsTo(Form)`, casts `type`→enum, `options`→array, `is_required`→bool |
| `app/Models/User.php` | Modify | Add `forms(): HasMany` |
| `app/Enums/FormFieldType.php` | Create | Backed enum, 8 cases, `hasOptions()` |
| `app/Enums/FormStatus.php` | Create | Backed enum draft/published/paused/closed |
| `database/migrations/2026_06_18_000000_create_forms_table.php` | Create | `forms` + forward columns |
| `database/migrations/2026_06_18_000001_create_form_fields_table.php` | Create | `form_fields`, FK cascade, `sort_order` index |
| `database/factories/{Form,FormField}Factory.php` | Create | Follow `UserFactory` pattern |
| `app/Filament/Resources/FormResource.php` | Create | Scoped query, form schema w/ Repeater, duplicate/delete actions |
| `app/Filament/Resources/FormResource/Pages/{List,Create,Edit,View}Forms.php` | Create | `make:filament-resource` output; `mutateFormDataBeforeCreate` on Create |
| `app/Policies/FormPolicy.php` | Create | view/update/delete/duplicate: `user->id === form->user_id` (Laravel auto-discovered) |
| `app/Filament/Pages/Dashboard.php` | Create | Custom dashboard embedding Form list / empty state |
| `app/Providers/Filament/AdminPanelProvider.php` | Modify | Register custom `Dashboard` (replace `Dashboard::class`) |
| `app/Filament/Widgets/MyFormsWidget.php` | Delete | Replaced by Form Resource list on dashboard |
| `resources/views/filament/widgets/my-forms.blade.php` | Delete | Placeholder removed |
| `tests/Feature/Panel/DashboardTest.php` | Modify | Replace `assertSee('You have no forms yet')` with Form list / empty-state assertion |
| `tests/Unit/Models/{Form,FormField}Test.php` | Create | Slug, casts, relations, duplicate |
| `tests/Feature/Filament/FormResourceTest.php` | Create | CRUD + scoping + duplicate + delete + 50-cap + invalid type |
| `tests/Feature/Filament/FieldBuilderRepeaterTest.php` | Create | Repeater add/reorder/edit/delete + conditional options |

## Interfaces / Contracts

```php
// Form
public function user(): BelongsTo;
public function fields(): HasMany;      // orderColumn sort_order
public function duplicate(): self;       // replicate + new slug + clone fields
protected static function booted(): void {
    static::creating(function (Form $f) {
        do { $f->slug = Str::random(20); } while (static::where('slug', $f->slug)->exists());
    });
}

// FormResource scoping
public static function getEloquentQuery(): Builder {
    return parent::getEloquentQuery()->where('user_id', auth()->id());
}

// Backed enum
enum FormFieldType: string {
    case Text='text'; case Textarea='textarea'; case Email='email'; case Number='number';
    case Radio='radio'; case Checkbox='checkbox'; case Select='select'; case Date='date';
    public function hasOptions(): bool {
        return in_array($this, [self::Radio, self::Checkbox, self::Select]);
    }
}
```

Repeater (non-obvious):
```php
Repeater::make('fields')->relationship('fields')->orderColumn('sort_order')
    ->maxItems(50)->schema([
        Select::make('type')->options(FormFieldType::class)->required(),
        TextInput::make('label')->required(),
        Toggle::make('is_required'),
        KeyValue::make('options')
            ->visible(fn ($g) => in_array($g('type'), ['radio', 'checkbox', 'select'])),
    ])
```

## Testing Strategy

| Layer | What | Approach |
|---|---|---|
| Unit | Form slug (auto/unique/retry), casts, `duplicate()`, relations; User `forms()` | Pest `it()` + factory; `RefreshDatabase` |
| Feature (Livewire) | List scoping; Create persists Form+Fields+user_id; Edit; Duplicate; Delete cascade; 50-cap rejects 51st; invalid type rejected; conditional options | `Livewire::test(CreateForm::class)->fillForm([...])->call('create')->assertHasNoFormErrors()` + DB assertions |
| Feature (Policy) | Cross-creator view/edit/delete/duplicate → 403/404 | `actingAs` two creators |
| Feature (Dashboard) | Dashboard shows list / resource empty state, no placeholder | Update `DashboardTest` |
| Config | Migrations green on MariaDB; FK cascade confirmed | `php artisan test` |

## Migration / Rollout

No data migration (greenfield). Rollback: revert Fase 1 commits; `migrate:rollback` drops `forms`/`form_fields`; restore `MyFormsWidget` + `DashboardTest` to Fase 0. No business data lost (no responses exist).

## Open Questions

- [ ] `FormField.key`: auto-generate from label (slug) by default, or creator-entered? Spec lists `key`; recommend auto-generated unless provided — confirm in tasks.
