# Exploration: Fase 2 — Public Forms

Exploration for change `fase-2-public-forms` (PRD §9, Fase 2): publication lifecycle, public URL,
Livewire rendering + validation + response collection. Builds on the committed Fase 0 scaffold and
Fase 1 form builder.

## Current State

Fase 0 (scaffold) and Fase 1 (form builder) are committed. Verified facts from the actual code:

- **Stack locked**: Laravel 13.8, FilamentPHP 5.6.7, Livewire 4.3.1, Pest 4 + `pestphp/pest-plugin-laravel` 4,
  PHPUnit 12, MariaDB (MySQL driver), Tailwind 4/Vite. `strict_tdd: true` in `openspec/config.yaml`.
- **`app/Models/Form.php`**: `#[Fillable]` for `user_id,title,description,status,validation_rules,opens_at,closes_at,max_responses`.
  `creating` hook auto-generates a 20-char random `slug` (RNF-14). Casts `status` → `FormStatus` enum,
  `validation_rules` → array, `opens_at/closes_at` → datetime. Has `user()` (BelongsTo), `fields()` (HasMany
  ordered by `sort_order`), and `duplicate()` (transactional, fresh id/slug, `status = draft`). **No status
  transition methods, no `responses()` relation yet.**
- **`app/Models/FormField.php`**: `#[Fillable]` for `form_id,type,label,key,help_text,is_required,options,sort_order`.
  `creating` hook auto-generates `key` from label (form-scoped unique with random suffix). Casts `type` →
  `FormFieldType`, `options` → array, `is_required` → boolean. Has `form()` BelongsTo.
- **`app/Enums/FormStatus.php`**: 4 cases `draft|published|paused|closed`. Docblock explicitly states
  "Fase 1 only assigns Draft; Published/Paused/Closed reserved for Fase 2."
- **`app/Enums/FormFieldType.php`**: 8 cases. `hasOptions()` true only for radio/checkbox/select;
  `hasOptionsFromValue()` accepts string|enum|null.
- **`app/Filament/Resources/FormResource.php`**: scoped by `user_id` via `getEloquentQuery()`. Table has
  `EditAction`, `duplicate` `Action`, `DeleteAction` as record actions. **No publish/pause/close actions.**
  `EditForm` only has `DeleteAction` in header actions.
- **`app/Policies/FormPolicy.php`**: defines `view`, `update`, `delete`, `duplicate` abilities — all owner-only.
  **No `publish`/`pause`/`close` abilities.** Status-transition actions can reuse `update` (they mutate the
  record) or define new abilities; design decision.
- **`app/Providers/Filament/AdminPanelProvider.php`**: panel id `admin`, path `/admin`, Filament native auth
  (login/registration/passwordReset/emailVerification/profile). `authMiddleware` = `Authenticate`.
- **`routes/web.php`**: only `GET /` → `public.home` placeholder. **No `/f/{slug}` public route.**
- **Migrations present**: `users`, `forms` (with nullable `validation_rules`,`opens_at`,`closes_at`,`max_responses`),
  `form_fields` (unique `[form_id,key]`). **No `responses` / `response_values` tables.**
- **Factories**: `FormFactory` already exposes a `published()` state method (forward-looking). `FormFieldFactory`
  has `required()` and `choice()` helpers. `UserFactory` verified by default.
- **Tests**: Pest + `RefreshDatabase` against `formflow_testing` MariaDB. Filament tests use
  `Livewire::actingAs(...)->test(ListForms::class)->fillForm(...)->call(...)->assertHasNoFormErrors()`.
- **Views**: `resources/views/public/home.blade.php` placeholder. No Livewire views, no `app/Livewire/` dir.
- **No `config/livewire.php` published** — package defaults used. `danharrin/livewire-rate-limiting` 2.2.0 is
  installed (a Filament dependency) — provides rate-limit primitives usable on public routes.

### Critical existing contract Fase 2 must modify

`tests/Feature/Filament/FormResourceTest.php` (lines 176–187) currently asserts:

> "does not expose publish, pause or close actions (Publish unavailable)" — `assertTableActionDoesNotExist('publish'|'pause'|'close')`.

This is the Fase 1 spec scenario "Status Lifecycle (Fase 1) → Publish unavailable". Fase 2 **MUST** MODIFIED
this requirement in the `form-builder` delta spec to flip it to "available", and replace that test with
positive assertions. Non-negotiable for strict TDD.

## Affected Areas

- `app/Models/Form.php` — add `publish()`, `pause()`, `close()` transition methods + `responses()` HasMany +
  guard rails (publish requires ≥1 field).
- `app/Enums/FormStatus.php` — activate the 3 unused cases (update docblock that currently says "reserved for Fase 2").
- `app/Policies/FormPolicy.php` — decide whether publish/pause/close reuse `update` or get dedicated abilities.
- `app/Filament/Resources/FormResource.php` + `Pages/EditForm.php` / `ListForms.php` — add publish/pause/close
  Filament v5 Actions (header action on Edit and/or row action on List) with visibility/enable gating by status.
- `app/Livewire/PublicForm.php` (new) + `resources/views/livewire/public-form.blade.php` (new) — full-page
  public component rendering fields by type + dynamic validation + submit.
- `app/Models/Response.php` (new) + `app/Models/ResponseValue.php` (new) + `database/factories/ResponseFactory.php`,
  `ResponseValueFactory.php` (new).
- `database/migrations/2026_06_xx_create_responses_table.php` + `..._create_response_values_table.php` (new).
- `routes/web.php` — add `GET /f/{slug}` (Livewire full-page component) + throttle middleware on the public POST path.
- `tests/Feature/Livewire/PublicFormTest.php` (new) + `tests/Feature/Filament/StatusActionsTest.php` (new) +
  `tests/Unit/Models/ResponseTest.php`, `ResponseValueTest.php` (new) + MODIFIED `FormResourceTest.php`.
- `openspec/specs/form-builder/spec.md` — MODIFIED "Status Lifecycle" requirement (flip publish/pause/close to available).
- New delta spec domain for public-forms / responses (proposal/spec phase decides the domain name).

## Approaches

### 1. Status transitions (draft→published/paused/closed)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Filament v5 Actions calling model methods** `Form::publish()/pause()/close()` | Explicit, auditable transitions; per-status visibility (`publish` hidden when already published, `pause`/`close` only when published); maps 1:1 to PRD RF-42 "pausar, reanudar, cerrar"; testable via `callTableAction`/`callAction`; reuse `update` policy ability | More boilerplate (one Action per transition) | Low |
| **B. Status `Select` field on Edit form** | One component, less code | Implicit transitions; no guard rails (creator can set any status any time); not auditable; doesn't match RF-42 "actions"; harder to gate "publish requires ≥1 field" | Low |

**Recommendation: A.** Matches PRD RF-42 (explicit per-form actions) and keeps transitions in the model
(auditable + reusable by the public component's state check). Guard rails live in the model methods:
`publish()` throws/aborts if `fields()->count() < 1`; `pause()`/`close()` only valid from `published`;
re-publish from `paused` allowed (`paused`→`published`). `closed` is terminal for MVP (no re-open) —
**product decision needed** (see Open Questions). Actions: `PublishAction` on Edit header + List row;
`PauseAction`, `CloseAction` similarly, each `->visible(fn(Form $r) => $r->status === ...)` and
`->action(fn(Form $r) => $r->publish())`.

### 2. Public URL + route

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Livewire v4 full-page component** `Route::get('/f/{slug}', PublicForm::class)` | One artifact; route param auto-passed to `mount($slug)`; reactive validation in PHP; PRD §6 choice; no auth middleware; clean | Single component owns load+render+submit | Low |
| **B. Controller + Blade view** | Familiar MVC; easy to cache | No reactive validation; needs separate Livewire/js for RF-32 client-side | Medium |
| **C. Livewire component rendered via a route wrapper** | Same as A with indirection | Redundant | Low |

**Recommendation: A.** Verified Livewire v4 supports full-page components: route params flow into `mount()`
(param name must match argument name). No auth middleware → satisfies RF-21. The 20-char random slug
(non-enumerable, already generated in Fase 1) is the public identifier; route is `GET /f/{slug}`.

### 3. Public form rendering (Livewire)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Livewire component with dynamic `rules()` + per-type Blade partials** | Dynamic validation built from `FormField` records at runtime (Livewire `rules()` method confirmed); shares nothing with Filament admin; responsive Tailwind; mobile-first (RF-40); each type renders a small Blade partial | Must hand-write 8 partials; no drag/reorder needed (read-only) | Medium |
| **B. Filament form builder on public side** | Reuse schema | Overkill; PRD §6.2 explicitly reserves Filament for admin; admin UX wrong for encuestado; couples public to admin package | High |
| **C. Fully hand-rolled Blade (no Livewire)** | Lightest | Loses RF-32 client-side validation; no reactive errors | Medium |

**Recommendation: A.** A `PublicForm` Livewire component loads `Form::with('fields')->where('slug',$slug)->firstOrFail()`,
builds public properties `data.*` keyed by field id, implements `rules()` returning per-field rules, and renders
`@foreach($form->fields as $field) @include('livewire.public-form.fields.'.$field->type->value)` with 8 partials.
Dynamic `rules()` confirmed supported in Livewire v4 (returns array at runtime).

### 4. Response/ResponseValue schema (PRD §7)

| Approach | Pros | Cons | Export implications |
|----------|------|------|---------------------|
| **A. Normalized `response_values` (one row per field)** | Matches PRD §7 exactly; columnar export trivial (Fase 4: one column per `form_field_id`); queryable per field; clean FK cascade | More rows (N per response) | Excellent — `SELECT ... GROUP BY form_field_id` pivots directly to `.xlsx` columns (RF-61/62) |
| **B. JSON column on `responses`** | Fewer rows; simpler write | Per-field queries need JSON extraction; export must unpack JSON per row; loses relational integrity on `form_field_id` | Poor — Fase 4 export must parse JSON, column order fragile |

**Recommendation: A (normalized).** `responses` (id, `form_id` FK cascade, `submitted_at` timestamp,
`metadata` JSON for ip/user_agent, timestamps) + `response_values` (id, `response_id` FK cascade,
`form_field_id` FK cascade, `value` text). Cascade chain: delete Form → cascade FormField (existing) +
cascade Response → cascade ResponseValue (new). `value` as `text` suffices for the 8 MVP types (no file upload
until V1.1 RF-12). Index `responses(form_id, submitted_at)` (RNF-31). Checkbox stores JSON array of chosen keys
in `value`; radio/select store the chosen key.

### 5. Validation (RF-31 server-side, RF-32 client-side)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Livewire `rules()` method built from `FormField` records** | Dynamic per field; reactive client-side for free (Livewire validates on `wire:blur`/`wire:live`); single source of truth; rules map cleanly per type | Rules built per request (cheap: ≤50 fields) | Low |
| **B. Generated `FormRequest` class** | Standard Laravel; reusable outside Livewire | Static rules can't reflect dynamic field set without per-form generation; loses reactive UX | Medium |

**Recommendation: A.** Per-type rule mapping: text/textarea → `string` (+ `required` if `is_required`);
email → `email`; number → `numeric`; date → `date`; radio/select → `in:{option keys}` + required; checkbox →
`array` + each `in:{keys}` (+ min:1 if required). Livewire `rules()` returns `["data.{fieldId}" => [...]]`.
Reactive validation satisfies RF-32; `$this->validate()` satisfies RF-31 server-side.

### 6. Confirmation after submission (US-63)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Redirect to `/f/{slug}/thanks`** | Clean URL; bookmarkable | Extra route + state loss; needs slug re-resolve | Low |
| **B. Livewire state change (show confirmation in same component)** | No extra route; keeps context; one component; `assertSee('thank you')` testable | Stays on same URL (fine) | Low |
| **C. Flash message** | Trivial | Dismissible/lost on refresh; weak UX | Low |

**Recommendation: B.** After `$this->validate()` + persist, set `protected bool $submitted = true` and
conditionally render a confirmation block. Single component, no route, clean test
(`->call('submit')->assertSee('Thank you')`). Message customizable per-form is a V1.1 nice-to-have — **product
decision needed** (see Open Questions).

### 7. Reject submissions to non-published forms (RF-35)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. In-component status check in `mount()` + `submit()`** | Status is model state, not route-level; renders a "closed/paused" message (US-64 V1.1) instead of a raw 404; re-checks on submit (TOCTOU-safe) | Slight duplication (mount + submit) | Low |
| **B. Route middleware reading slug** | Centralized | Middleware can't render nice UX; status check belongs to model; hard to render per-status messaging | Medium |

**Recommendation: A.** `mount()` aborts 404 if form not found; if `status !== published`, render a status-aware
message (paused = "temporarily unavailable", closed = "no longer accepting responses" — US-64). `submit()`
re-checks `status === published` before persisting (prevents a submit racing a pause). RF-35 satisfied.

### 8. Forward-looking gating (V1.1 columns)

`opens_at`, `closes_at`, `max_responses` exist nullable since Fase 1 (migration confirmed). **Fase 2 does NOT
wire them** (V1.1 per PRD RF-24/RF-25, US-22/US-23). The public component MUST ignore them. Document in the
proposal that these columns remain inert; Fase 2 only activates the `status` lifecycle.

### 9. Rate limiting (RNF-15)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Laravel `throttle` middleware on the public route** | Native, config-driven (`throttle:submit`); covers the Livewire update POST; simple | Per-IP only (no per-form); Livewire POSTs hit `livewire/update` not `/f/{slug}` — **caveat** | Low |
| **B. Livewire component-level rate limit** (`RateLimiter` in `submit()`) | Per-component, can key by slug+IP; `danharrin/livewire-rate-limiting` already installed | Manual code in component | Low |

**Recommendation: B (primary) + A (defense).** Important non-obvious fact: Livewire submissions POST to the
generic `livewire/update` endpoint, **not** to `/f/{slug}`. So `throttle` on `Route::get('/f/{slug}')` only
protects the GET (load), not the submit. The `submit()` Livewire action itself should call
`RateLimiter::for()` / `RateLimiter::attempt("public-form:{$slug}:{$ip}", ...)`. Add a `throttle` middleware
on the GET route to protect load from spam too. **Threshold is a product decision** (see Open Questions).

### 10. Strict TDD implications

Strict TDD is on. Verified testing helpers:
- Filament side: `Livewire::test(ListForms::class)->callTableAction('publish', $form)->assertHasNoTableActionErrors()`
  (Filament `fillForm`/`callTableAction` helpers — **Filament-specific**, from `filament/forms`).
- Public side: **pure Livewire** component uses `Livewire::test(PublicForm::class, ['slug' => $slug])` then
  `->set('data.{fieldId}', $value)` or `->fill(...)` (NOT `fillForm` — that's Filament-only) →
  `->call('submit')->assertHasNoErrors()->assertSee('Thank you')`. Confirmed Livewire v4 supports
  `assertHasErrors`/`assertHasNoErrors`/`call`/`set`.
- RED first: write the failing test (e.g. "publish action exists and flips status") before any model method,
  migration, or component. The MODIFIED `FormResourceTest` scenario flips from negative to positive assertions.

## Recommendation

Adopt all Approach-A recommendations above:
1. **Status transitions via Filament Actions → model methods** `publish()/pause()/close()` with guard rails.
2. **`GET /f/{slug}` Livewire v4 full-page component**, no auth middleware.
3. **`PublicForm` Livewire component** with dynamic `rules()` + 8 per-type Blade partials.
4. **Normalized `responses` + `response_values`** (PRD §7), FK cascade chain.
5. **Livewire `rules()`** for server+client validation.
6. **In-component confirmation** (state change, no extra route).
7. **In-component status check** in `mount()` + `submit()` (RF-35 + US-64 messaging).
8. **`opens_at/closes_at/max_responses` stay inert** (V1.1).
9. **Component-level `RateLimiter` on `submit()` + `throttle` on GET route** (Livewire POSTs go to `livewire/update`).
10. **Strict TDD**: RED tests first for status actions, public component, response persistence; MODIFIED
    `FormResourceTest` scenario flips the Fase 1 "publish unavailable" assertion.

## Risks

- **Livewire submit doesn't POST to `/f/{slug}`** — naive `throttle` on the route misses the submit. Mitigated
  by component-level rate limiting (Approach 9-B).
- **Strict TDD contract inversion**: the existing Fase 1 test asserts publish/pause/close actions DON'T exist.
  Fase 2 must MODIFIED that requirement in the `form-builder` delta spec and rewrite the test, or the suite
  breaks when actions are added. Easy to miss in the proposal.
- **Status transition semantics** (closed terminal? re-publish from paused only?) are product decisions — if
  left undefined, the spec/apply phases will guess. Surface in the proposal question round.
- **Checkbox value storage** as JSON array in a `text` column — ensure the spec nails the serialization format
  so Fase 4 export can pivot it deterministically.
- **`FormPolicy` abilities**: reusing `update` for publish/pause/close is simplest but couples authorization
  semantics; new dedicated abilities are cleaner but add policy + test surface. Design decision.
- **Public form with zero fields**: a published form must have ≥1 field (guard rail in `publish()`). Edge case:
  a form published, then all fields deleted while published — `submit()` should still render gracefully.
  Consider re-validating field count on the public side or blocking field deletion when published.
- **CSRF**: public Livewire component needs the `@livewire`/`@csrf` asset bootstrap; the placeholder
  `public/home.blade.php` currently has no layout. A public layout with `<livewire:scripts>` must be added.
- **No `config/livewire.php`** published — relying on defaults is fine, but if Fase 2 needs custom config
  (e.g. `hash_root`), it must be published first.

## Ready for Proposal

**Yes.** The orchestrator should tell the user: exploration is complete; the next phase is `sdd-propose`.
Before/during proposal, the following **product decisions need user input** (surface in the interactive
proposal-question round):

1. **Status transition graph**: Can a `paused` form be re-published (`paused`→`published`)? Can a `closed`
   form be re-opened, or is `closed` terminal for MVP? (PRD RF-23 implies pause keeps responses and can resume;
   `closed` semantics are unstated.)
2. **What the encuestado sees when the form is paused vs closed** (US-64 is V1.1, but Fase 2 needs SOME
   messaging): generic "not available" vs distinct paused/closed copy?
3. **Rate-limit threshold** for public submit (RNF-15): e.g. N submissions per minute per IP per slug?
4. **Thank-you message**: hard-coded generic confirmation (MVP) vs per-form customizable copy (V1.1)?
5. **Max submissions per IP / per encuestado** (US-24 is V2 — confirm Fase 2 does NOT enforce; only generic
   rate limiting applies).
6. **FormPolicy**: reuse `update` ability for publish/pause/close, or add dedicated abilities?
7. **Publish guard rail**: confirm "publish requires ≥1 field" and whether deleting the last field on a
   published form auto-pauses or is blocked.
