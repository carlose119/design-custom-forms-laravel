# Exploration: V1.1 — Form Validity Window (vigencia) and Cupo (max responses)

Exploration for change `v1-1-form-validity-cupo` (PRD §4.3 RF-24, RF-25; §3 US-22, US-23, US-64).
Builds on the committed Fase 5 (polish + hardening) and activates the three nullable
columns `forms.opens_at`, `forms.closes_at`, `forms.max_responses` that have been
present and inert since the Fase 1 migration (Fase 2 exploration §8 left them
inert on purpose).

## Current State

Verified from the actual committed code (Fase 0–5 baseline):

- **`app/Models/Form.php`** — `#[Fillable]` already lists `opens_at`, `closes_at`, `max_responses`.
  `casts()` already maps `opens_at` → datetime, `closes_at` → datetime. `max_responses` is left as
  raw `int` (no cast needed: DB column is `unsignedInteger`). No `isWithinValidityWindow()` or
  `hasReachedCupo()` method exists. `publish()` does NOT consult `opens_at`/`closes_at` (correct:
  it is a creator-driven action, not a clock-driven one). `status` lifecycle graph is
  `draft→published↔paused, published→closed, closed→published` (re-openable).
- **`app/Livewire/Public/PublicForm.php`** — `mount()` binds by slug and 404s on miss.
  `render()` flips `notAvailable = form->status !== Published`. `submit()` re-checks
  `status === Published` (TOCTOU guard) and persists transactionally with rate-limit
  `public-form:{slug}:{ip} = 10/min`. No vigencia or cupo check anywhere.
- **`resources/views/livewire/public/public-form.blade.php`** — single `notAvailable` block with
  hard-coded English copy `"Form not available" / "This form is not currently accepting responses."`.
  Renders for every non-`Published` status (draft, paused, closed) but has no branches for
  not-yet-open / window-closed / cupo-reached.
- **`database/migrations/2026_06_18_000000_create_forms_table.php`** — columns exist as designed:
  `opens_at` `timestamp` nullable, `closes_at` `timestamp` nullable, `max_responses` `unsignedInteger` nullable.
  No index on `closes_at` or `max_responses` (acceptable for the V1.1 catalog sizes from RNF-30).
- **`app/Filament/Resources/FormResource.php`** — `form()` schema exposes `title`, `description`,
  and a Repeater for `fields`. No input for `opens_at` / `closes_at` / `max_responses`. The
  publish action is disabled for zero-field forms; nothing else considers the validity window.
- **`app/Enums/FormStatus.php`** — 4 cases (`draft|published|paused|closed`). The docblock
  "Fase 1 only assigns Draft" comment is stale (Fase 2 already uses all four).
- **`app/Models/Response.php`** — `submitted_at` cast as `datetime`, `metadata` cast as `array`.
  No `count()` helper or counter cache. The Form list uses `withCount('responses')` for the
  response-count column.
- **Tests** — `tests/Unit/Models/FormTest.php` (lifecycle + casts), `tests/Feature/Livewire/PublicFormTest.php`
  (mount/render/submit/rate-limit/transactional-rollback). Patterns: Pest 4 with `RefreshDatabase`,
  `Livewire::test(PublicForm::class, ['slug' => $slug])` and `->set("data.field_{id}", ...)->call('submit')`.
  `RateLimiter::clear(...)` is called in `beforeEach` to keep the per-form cache key hermetic.
  `Carbon::setTestNow()` is already used by the "limit resets" test — V1.1 can reuse it for
  opens-at / closes-at scenarios.
- **`openspec/config.yaml`** — `strict_tdd: true`, `apply.tdd: true`, `verify.test_command: php artisan test`.
  Strict RED-GREEN-REFACTOR is mandatory; tests must be written first and the model must expose
  pure functions that the tests can call directly (no Livewire-only assertions for the
  business rules).
- **Existing PRD anchors**: RF-24 (vigencia), RF-25 (cupo), US-22 (creator sets open/close),
  US-23 (creator sets max responses), US-64 (encuestado sees cierre message).
  Current public-forms spec only has one `not available` view; the new behavior is a MODIFIED
  requirement, not a new one. Same for the form-builder spec: the `Forward-Looking Columns`
  requirement (Fase 1) must flip from "inert" to "active and behavior-defining".

## Affected Areas

- `app/Models/Form.php` — add `isWithinValidityWindow(): bool` and `hasReachedCupo(): bool` (pure
  functions, clock-injectable for tests). Decide whether `publish()` should reject
  `closes_at` in the past (creator UX) — recommend warn, not block.
- `app/Livewire/Public/PublicForm.php` — extend `mount()` to redirect/render the matching
  not-available message based on why the form is closed (status, opens_at future, closes_at
  past, cupo reached). Extend `submit()` to re-check both rules after `$this->validate()`
  but before `DB::transaction` (TOCTOU). The existing status check stays; new checks layer on.
- `app/Livewire/Public/PublicForm.php` (render) — replace the single `notAvailable` flag with
  a `$closureReason` enum/string (`'draft' | 'paused' | 'closed' | 'not_yet_open' |
  'window_closed' | 'cupo_reached'`) and pass it to the view.
- `resources/views/livewire/public/public-form.blade.php` — branch the not-available block
  by reason. Need to keep the existing `data-testid="not-available"` (Fase 5 polish test
  asserts it) and add per-reason `data-testid` values for new V1.1 tests.
- `app/Filament/Resources/FormResource.php` (form schema) — add `DateTimePicker` for
  `opens_at` and `closes_at` (Filament v5 has `Forms\Components\DateTimePicker`) plus a
  `TextInput` (numeric, min 1) for `max_responses`. Add a `Section` "Availability" or a
  `Fieldset` to group them.
- `app/Filament/Resources/FormResource.php` (publish action visibility) — decide whether
  publishing with `closes_at` in the past should be blocked or warned.
- `openspec/specs/public-forms/spec.md` — MODIFIED `Non-Published Rejection` requirement:
  split into per-reason scenarios (not-yet-open, window-closed, cupo-reached, draft, paused,
  closed) and add a `Vigencia and Cupo` requirement covering both checks at render and submit.
- `openspec/specs/form-builder/spec.md` — MODIFIED `Forward-Looking Columns` requirement:
  flip from "inert" to "active and behavior-defining". Add a `Creator Availability Settings`
  requirement for the admin UI + publish guard rails.
- `tests/Unit/Models/FormTest.php` — add cases for `isWithinValidityWindow` (all combinations
  of null/past/future opens_at × null/past/future closes_at) and `hasReachedCupo`
  (null, 0, 5, response count < / = / > max). Carbon's `setTestNow` makes the clock injectable.
- `tests/Feature/Livewire/PublicFormTest.php` — new "before opens_at shows not-yet-open" and
  "after closes_at shows window-closed" feature tests; "submit rejected outside vigencia";
  "submit rejected when cupo reached"; "cupo race allows the 50th but rejects the 51st" if
  Approach 1-C (lock) is selected.
- `app/Models/Response.php` (optional) — `withCount` style already in use; if Approach 1-B
  (count in transaction) is selected, no model change is needed. If 1-C (atomic counter), a
  new `responses_count_cache` column on `forms` would be required (migration + model method
  `Form::incrementResponseCount()` called inside the same transaction).
- `tests/Feature/Filament/FormResourceTest.php` (likely) — verify the new fields render on
  the create/edit form, persist, and that `publish()` does not crash when vigencia/cupo are
  unset (nullability).
- PRD / US-22 US-23 US-64 — no doc change; the requirements are already there and we are
  implementing them. Optionally link the relevant spec requirements in a one-line traceability
  note inside the proposal.

## Approaches

### 1. Vigencia check (opens_at / closes_at)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Model methods** `Form::isWithinValidityWindow(): bool` (and a sibling `validityState(): string` returning `'not_yet_open' \| 'open' \| 'window_closed'`) | Pure functions on the model, testable in `tests/Unit/Models/FormTest.php` without Livewire/DB time travel; reusable from admin (e.g. row badge in the FormResource list) and from any future job; one place to evolve when edge cases appear (e.g. "ignore opens_at for re-publishes") | Adds two methods to the model; needs Carbon `setTestNow` in unit tests (already used in PublicFormTest) | Low |
| **B. Inline checks in `PublicForm::mount()` and `submit()`** | One fewer layer; obvious to a new reader of the component | Scattered logic; not unit-testable on its own (must go through Livewire for every case); admin UI can't reuse it | Low |
| **C. Middleware** | Centralized at the route layer | Public Livewire submits go to `livewire/update`, not `/f/{slug}` (Fase 2 §9 — confirmed); middleware can't render per-reason UX; can't re-check on submit; can't reach the model methods that the admin surface may need | Medium |

**Recommendation: A.** Model methods are the right home: pure, clock-injectable, reusable by
the admin (a future "form list" badge could show "opens tomorrow" or "cupo 3/5"). Tests stay
in `FormTest` and are deterministic with `Carbon::setTestNow()`. The Livewire component then
becomes a thin renderer: ask the model, branch the view.

### 2. Vigencia message (US-64)

| Approach | Pros | Cons | US-64 compliance |
|----------|------|------|------------------|
| **A. Distinct copy per reason** (`not_yet_open`, `window_closed`, `cupo_reached`) and keep the generic copy only for `draft`/`paused`/`closed` (which are creator-driven, not clock-driven) | Matches US-64 literally — "mensaje personalizado de cierre"; the encuestado learns WHY the form is closed (calendar vs quota vs creator paused it); tiny string complexity | More view branches; the public-forms spec's "Non-Published Rejection" requirement is MODIFIED, not just extended | Full |
| **B. Single generic "not available" copy for every reason** | One string; existing Fase 2 test unchanged | US-64 explicitly says "personalizado"; pierde la oportunidad de decir al encuestado cuándo reabre; not compliant | None |
| **C. Hybrid: distinct for clock/cupo, generic for creator-paused** | Same as A | Same as A; equivalent | Full |

**Recommendation: A / C (same thing).** US-64 is unambiguous — the message must be
personalized. The creator-driven states (`draft`, `paused`, `closed`) keep the existing
generic copy; the clock- and quota-driven states get distinct copy. Suggested English
copy (the spec is English; PRD UI strings may localize later): "This form will open on
{opens_at}" / "This form closed on {closes_at}" / "This form has reached its response
limit". The 50-line view branch is cheap; the value to the user is real.

### 3. Cupo check (max_responses) — what happens when reached

| Approach | Pros | Cons | UX |
|----------|------|------|-----|
| **A. Auto-close on reaching cupo** (`status: published → closed` inside the same transaction that persists the Nth response) | No further submissions accepted even if a stale tab tries; admin sees the form in `closed` state in the list (matches the rest of the closed-state UX); satisfies "cerrar automáticamente al alcanzar un cupo" (US-23) literally | The transition is performed by the public surface, not the creator; the status change is invisible to the admin (no toast); needs a new transition in `canTransitionTo` (`published → closed` is already allowed); creates a `responses_count`-based `where` for race detection | Cleanest |
| **B. Reject only, keep `status: published`** | Simplest code (one if-statement in `submit()`); no model state change | US-23 says "cerrar automáticamente" — explicit non-compliance; admin list shows the form as `published` while it's actually closed for new submissions; confusing; the next request from a new client would re-evaluate and still be rejected | Confusing |
| **C. Auto-pause** | Soft-stop, reversible | US-23 says "cerrar", not "pausar"; semantically `paused` is creator-driven; weaker signal | Wrong |

**Recommendation: A (auto-close).** US-23 says "cerrar automáticamente al alcanzar un cupo".
Auto-close is the only option that both (1) makes "cupo reached" visually consistent with
the rest of the closed-form UX in the admin list and (2) makes the form unavailable even
to a stale client tab that rendered before the last response. Implementation: inside
`DB::transaction` in `submit()`, after the `Response::create`, re-check
`$form->fresh()->responses()->count() >= $form->max_responses` and call `$form->close()`.
The transition is already legal in `canTransitionTo` (`published → closed`).

### 4. Cupo race condition (two simultaneous submits when 1 < max_responses left)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. `SELECT ... FOR UPDATE` on the `forms` row inside the transaction** (`Form::lockForUpdate()->find($form->id)`) | Hard guarantee: only one submitter at a time can pass the count check; no over-count possible; works on MariaDB; no new column | One extra SQL statement; slight latency under contention (acceptable for V1.1 — public forms are low-contention per slug per second) | Low |
| **B. Re-check the count inside the transaction (no lock)** | Simpler; idempotent for the "auto-close" path: the first submitter that finds `count >= max` flips the form to `closed`; the second submitter now hits the status check in `mount()` / `submit()` and is rejected | Over-count is possible by 1: if two submitters both pass the initial check at the same time, both persist their `Response` and the form goes to `count == max + 1`. The form is then auto-closed, so no more submits follow, but the over-count violates US-23 "cupo máximo" | Low |
| **C. Atomic counter on `forms.responses_count_cache` with `DB::raw("UPDATE forms SET responses_count_cache = responses_count_cache + 1 WHERE id = ? AND (max_responses IS NULL OR responses_count_cache < max_responses)")`** | Race-free by design; no SELECT-then-INSERT pattern | New column + migration + backfill from the existing `count` for existing forms; admin must reset on delete (or the count gets out of sync); one more model concept (`Form::tryIncrementResponseCount(): bool`) | Medium |

**Recommendation: A** (`lockForUpdate`). The latency cost is negligible for V1.1 traffic
shapes (one form, one slug, low concurrent submit rate from real users). The over-count
in B is a real product bug for the "100 free registrations, first 100 win" use case. C is
the technically cleanest but adds a column and a sync burden for a problem that A solves
in two lines.

### 5. Admin UI for setting vigencia/cupo (US-22, US-23)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Inline fields on the existing `FormResource::form()` schema** | One place; discoverable next to title/description; matches Filament conventions; visible on Create AND Edit; trivially testable with `assertFormFieldExists` + `fillForm` | Clutters the form (mitigated by wrapping in a `Section` or `Fieldset`); creator sees fields even when leaving them null | Low |
| **B. Separate "Settings" modal/page** | Clean separation | Adds a route + Livewire action; breaks the "everything in one edit page" mental model the team already uses (Fase 1/2/3/4 kept it flat); creator has to navigate to a new surface | Medium |
| **C. Dedicated "Availability" tab** | Same as B | Same as B; extra surface for the creator to forget | Medium |

**Recommendation: A.** A `Section::make('Availability')` group with `DateTimePicker`
for `opens_at` and `closes_at` and a `TextInput::numeric()->minValue(1)` for
`max_responses`. All three nullable. The Section is collapsed by default to keep the
default-edit form simple. Visible on both Create and Edit; null is fine for any of them.

### 6. Auto-close when `closes_at` passes (scheduler vs runtime-only)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Runtime check only** (form stays `published` in the DB; `mount()`/`submit()` reject on `closes_at` < now) | No scheduler, no new command, no kernel entry; the closed-state UX is identical to a `closed`-by-cupo form but the DB status stays `published` (which can confuse the admin list badge) | Admin list still shows the form as `published` with a stale "closes_at: yesterday" until the creator manually closes; no automatic admin notification | Low |
| **B. Scheduled command** `forms:close-expired` (hourly) that calls `Form::close()` on every published form with `closes_at < now` | Admin list stays accurate; the form's status reflects reality everywhere (not just on the public surface); clean | New artisan command, new scheduler entry in `routes/console.php` or `bootstrap/app.php`, new test that asserts the command only acts on the right forms; runs even when no traffic hits the form (wasteful for low-traffic forms); idempotent | Medium |

**Recommendation: A for V1.1.** PRD §10.3 keeps "scheduled jobs" out of MVP and V1.1 has
no explicit scheduler requirement. Runtime check gives the public side the right
behavior; the admin list badge is a small UX cost. A scheduled command is a clean V1.2
or V2 follow-up. (If the orchestrator wants to surface this as a product decision, the
trade-off is "admin list accuracy now vs zero infrastructure now".)

### 7. Strict TDD implications

`strict_tdd: true` and `apply.tdd: true` apply. The test surface splits naturally:

- **Unit (`tests/Unit/Models/FormTest.php`)** — `isWithinValidityWindow()` and
  `validityState()` (or `hasReachedCupo()`) get a data-provider test for every
  combination of `opens_at` / `closes_at` (null/past/future) and the cupo variants
  (null, 0, 5; response count < / = / > max). These are pure functions — RED tests
  written first, GREEN by adding the methods, REFACTOR as needed.
- **Feature (`tests/Feature/Livewire/PublicFormTest.php`)** — render-side tests for
  "before opens_at shows not-yet-open", "after closes_at shows window-closed",
  "cupo reached shows cupo message"; submit-side tests for "submit rejected outside
  vigencia", "submit rejected when cupo reached", and "the Nth submit auto-closes the
  form so a follow-up submit is rejected even with no other action".
- **Feature (`tests/Feature/Filament/FormResourceTest.php` or new)** — the new admin
  fields persist, null is accepted, invalid (closes_at < opens_at) is accepted as a
  creator responsibility (no spec says we must block it; we just won't validate
  cross-field order).

The Fase 5 polish test that asserts the generic `data-testid="not-available"` is
preserved: that branch still exists for `draft`/`paused`/`closed`. New `data-testid`
values (`"not-yet-open"`, `"window-closed"`, `"cupo-reached"`) are added for the new
branches. No test deletion — only additions and one MODIFIED scenario per spec.

## Recommendation

Adopt the following combination:

1. **Vigencia = model method** (Approach 1-A): `Form::validityState(): string` returning
   one of `not_yet_open | open | window_closed` (or `Form::isWithinValidityWindow(): bool`
   for the binary check). Tested in `FormTest` with `Carbon::setTestNow()`. Reused in
   `PublicForm::mount()`/`render()`/`submit()`.
2. **Cupo = model method** (Approach 3-A + 4-A): `Form::hasReachedCupo(): bool` for the
   read; submit-side does `Form::lockForUpdate()->find($form->id)` then
   `$form->fresh()->hasReachedCupo()` inside the transaction, persists, then
   `$form->close()` on the cupo's Nth response. Tested in `FormTest` (the boolean) and
   `PublicFormTest` (the auto-close flow).
3. **Vigencia messaging = distinct per reason** (Approach 2-A): one `data-testid` per
   reason, distinct copy, generic copy kept for `draft`/`paused`/`closed`.
4. **Admin UI = inline Section on the form schema** (Approach 5-A): "Availability"
   section with two `DateTimePicker`s and a `TextInput(numeric)`. All nullable.
   Visible on Create and Edit.
5. **Auto-close on `closes_at` = runtime-only** (Approach 6-A). No scheduler in V1.1.
6. **Strict TDD**: RED unit tests for the model methods first, RED feature tests for
   the Livewire branches second, GREEN by implementing. Preserve all Fase 2/5 tests;
   modify the public-forms spec's "Non-Published Rejection" requirement to a
   `Vigencia and Cupo` requirement with per-reason scenarios.

## Risks

- **Strict TDD on a public component**: it's easy to write only feature tests and
  accidentally couple the model methods to Livewire. Mitigation: model methods are
  pure (no request, no response), the unit tests cover them, and the feature tests
  exercise only the Livewire integration.
- **`Form::lockForUpdate` on the public submit path** could surprise a reader. Mitigation:
  one-line comment in `submit()` explaining the race (two simultaneous submits, cupo 1
  left) and the chosen mitigation.
- **US-22 / US-23 / US-64 have no explicit copy in the PRD**. The team must decide
  what "personalized close message" looks like (English copy, or also Spanish, or a
  customizable per-form message). The recommendation above is hard-coded English
  strings in the view; per-form customization is a V2 concern. Surface as a product
  decision in the proposal round.
- **`closes_at < opens_at`** is not validated in the recommended approach. A creator
  who sets `closes_at` before `opens_at` will see "form not yet open" forever. Option:
  add a cross-field validation in `FormResource::form()`. Recommend adding it (cheap
  `->rule(fn ($get) => ...)`) — propose in design.
- **Existing `not available` view's `data-testid`** is asserted in Fase 5 tests. The new
  branches must keep the testid for the generic case. Verified above.
- **Response counting cost**: V1.1 RNF-30 says up to 50,000 responses per form. A
  `responses()->count()` on every submit is O(N) at the DB level. For V1.1 the index
  on `responses(form_id)` is already implied by FK; at 50K rows MariaDB counts via
  index in milliseconds. Acceptable; revisit if V1.2 needs `lockForUpdate + count` to
  become a cached counter.
- **No scheduler**: a form with `closes_at: yesterday` and 0 responses still shows as
  `published` in the admin list. The public form correctly rejects, but the admin list
  is visually stale. A V1.2 cron command is a clean follow-up.
- **Cupo on a deleted form**: `Form::close()` is allowed from `published` (existing
  `canTransitionTo`). After `close()`, `submit()` rejects via the existing status check.
  No new edge case.

## Open Product Decisions (surface in proposal round)

The following are decisions the orchestrator should ask the user before
`sdd-propose` locks the approach:

1. **Cupo reached behavior** (already recommended: auto-close to `closed`). Confirm
   or pick "reject only, keep `published`" if the creator wants to inspect responses
   before deciding.
2. **Vigencia close message copy** — hard-coded English strings (current recommendation)
   vs. per-form customizable message (V2 deferred). The PRD US-64 says "personalizado";
   interpret as "per reason", not "per form". Confirm.
3. **Admin UI placement** — inline `Section` on the existing form (recommended) vs.
   separate "Availability" page or modal. Recommended for V1.1 simplicity.
4. **Auto-close on `closes_at` passing** — runtime check only (recommended, no
   scheduler) vs. scheduled command (adds infra). Recommended for V1.1 to keep
   change scope small.
5. **Cross-field validation** `closes_at >= opens_at` — add it (recommended) or leave
   to the creator. Recommended because the failure mode (form forever "not yet open")
   is silent and confusing.
6. **Locale for the new close messages** — English (recommended, matches the
   existing `not available` copy and the rest of the app) vs. Spanish (matches the
   PRD's primary language). The app's existing copy is English; recommend English.
7. **Cupo race mitigation** — `lockForUpdate` (recommended) vs. atomic counter column
   (V2-grade). Recommended for V1.1 simplicity.

## Ready for Proposal

**Yes.** Exploration is complete. The next phase is `sdd-propose` with the seven
product decisions above surfaced to the user. The recommended combination (model
methods + distinct per-reason copy + auto-close on cupo + runtime-only for closes_at
+ inline admin Section) is concrete enough to drive a delta spec, design, and
strict-TDD task list. Estimated scope: ~200–300 changed lines including tests,
under the 400-line PR review budget — no chained PRs required.
