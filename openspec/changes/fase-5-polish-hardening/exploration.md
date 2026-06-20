## Exploration: Fase 5 — Polish & Hardening

Scope: PRD §9 "Refinamiento UX, responsive, tests de flujos críticos, hardening de seguridad". This is a POLISH phase on top of the completed Fase 0-4 codebase (208 tests passing, MariaDB stack, Filament v5 + Livewire v4, Pest v4, strict TDD).

### Current State

**Public form (the consumer-facing surface — focus of the polish).**
- `resources/views/livewire/public/public-form.blade.php` is a single-column Blade with a `<form wire:submit="submit">` over a flat list of fields. Container is `max-w-2xl mx-auto` (set in the public layout), which already gives a comfortable mobile reading width.
- Labels are associated to inputs via `for="field-{{ $field->id }}"` + `id="field-{{ $field->id }}"` for `text` / `textarea` / `email` / `number` / `date` / `select`. `radio` and `checkbox` use inline `<label>` wrapping the `<input>` (no `id`/`for`, but the wrapping pattern is also a valid W3C association).
- The required indicator `*` is `aria-hidden="true"` (good — screen readers should not announce the asterisk, they should announce "required").
- Error messages are rendered next to each field with `@error($inputKey)` (RNF-42 satisfied for positioning).
- **No `sm:` / `md:` / `lg:` responsive Tailwind classes on the form itself.** Layout is mobile-first by virtue of being a single column with `block w-full` controls, but there is no explicit breakpoint polish (e.g. larger padding or a two-column layout on desktop).
- **No `wire:loading` / `wire:target` directive** on the submit button. The button is not visually disabled while submission is in flight; the user can double-click and create duplicate submissions (the rate limiter will catch the second one but the UX is rough).
- **No ARIA error association** (`aria-invalid`, `aria-describedby` pointing to the error `<p>`). Position-only error rendering is in place; assistive-tech wiring is not.
- `resources/views/layouts/public.blade.php` has `viewport` meta (`width=device-width, initial-scale=1`) and loads Tailwind via Vite if the manifest exists. No app.blade.php CSS — all utility classes are inline on elements.
- `resources/views/public/home.blade.php` is a 15-line placeholder. Fine for now; out of scope for Fase 5.

**Public submission behavior (`app/Livewire/Public/PublicForm.php`).**
- Rate limiter key is `public-form:{slug}:{ip}`, 10 attempts per minute (RNF-15). Slug is part of the key so a single IP spamming many forms does not exhaust the budget for any one form.
- Validation runs BEFORE the rate limiter `hit()` (so failed validations do not consume a token; the 10th valid submission is allowed, 11th rejected). Confirmed by `tests/Feature/Livewire/PublicFormTest.php`.
- Confirmation: in-component `submitted = true` flips to a `data-testid="thank-you"` block on success (no extra route — US-63).
- `mount()` throws `ModelNotFoundException` on missing slug, which the route layer translates to 404. Non-published states render a `not-available` view with no fields.

**Admin surface (`app/Filament/Resources/FormResource.php` + `ResponsesRelationManager.php`).**
- `FormResource` is a clean Filament v5 Resource with scoped `getEloquentQuery()` (RNF-13 list-level isolation), per-record `FormPolicy` (defence-in-depth), and `publish` / `pause` / `close` / `duplicate` / `delete` actions gated by status.
- `ResponsesRelationManager` carries a 10s `wire:poll.10s.visible` on the table (RNF-04), 25/page pagination, `ViewAction` modal that shows field values ordered by `sort_order` and metadata in a KeyValueEntry.
- Export action is mounted in both surfaces (EditForm header + RelationManager header) and produces a valid `.xlsx` with `form-{slug}-responses-{Y-m-d}.xlsx` filename.

**Test suite (208 tests, 602 assertions, ~39s).**
- Tests are organized per layer and per surface: `tests/Unit/Models`, `tests/Unit/Enums`, `tests/Unit/Exports`, `tests/Unit/Policies`, `tests/Unit/Support`, `tests/Feature/Auth`, `tests/Feature/Livewire`, `tests/Feature/Filament`, `tests/Feature/Panel`, `tests/Feature/Database`, `tests/Feature/Config`.
- The `tests/Feature/Livewire/PublicFormTest.php` "renders a published form" test exercises `Text` + `Radio` + the `*` indicator. **There are no dedicated `assertSee` render tests for `Textarea`, `Number`, `Date`, `Email`, `Select`, `Checkbox` field types in the public form** (Fase 2 verify follow-up).
- **No end-to-end flow test** chains register → verify → login → create form → add fields → publish → visit `/f/{slug}` → fill + submit → see response in admin → export. Each surface is tested in isolation.

**Security posture (RNF-10..17).**
- **RNF-10 Password hashing** — DONE. `User::casts()` declares `'password' => 'hashed'`; uses `bcrypt`/`argon2id` via the framework's Hash facade. `BCRYPT_ROUNDS=12` in `.env.example` (default; tests use 4 for speed).
- **RNF-11 CSRF** — DONE. Laravel global middleware + Filament v5 form submissions.
- **RNF-12 Server-side validation** — DONE. `PublicForm::rules()` builds per-type rules, validated before persistence.
- **RNF-13 Data isolation** — DONE. `FormResource::getEloquentQuery()` scopes by `user_id`; `FormPolicy` enforces per-record abilities; `RelationManager` cascade inherits.
- **RNF-14 Non-enumerable URLs** — DONE. `Form::generateUniqueSlug()` produces a 20-char random `[A-Za-z0-9]{20}` and retries on collision.
- **RNF-15 Rate limiting on public submit** — DONE. 10/min/IP/slug.
- **RNF-16 XSS sanitization** — DONE. `grep` confirms only `{{ }}` (auto-escaped) is used in app Blade; the only `{!! !!}` candidate in vendor is `welcome.blade.php` (default Laravel welcome, not in our app surfaces). The single `@php` in `public-form.blade.php` builds a variable name from the field id (numeric, safe).
- **RNF-17 Login throttle + password policy** — DONE (already in place from earlier phases). Filament v5's `Login` page uses `WithRateLimiting` (5 failed attempts) and `Register` uses `Password::default()` (Laravel's `min:8` + at-least-one-letter rule). No custom code needed.
- **`.env.example` notes** — `APP_DEBUG=true` is the dev default. There is no inline security comment about flipping `APP_DEBUG=false`, `APP_ENV=production`, and enforcing HTTPS in production. This is a documentation-only gap (the value is overridden in real `.env`); low risk but should be annotated.

**Code quality tooling.**
- `laravel/pint: ^1.27` is a dev dep in `composer.json`. **No `pint.json` exists** at the repo root (only in vendor). Pint runs on Laravel's defaults; no project-specific PSR-12 overrides wired in, no `composer pint` script defined.
- `phpstan` / `larastan` NOT installed.
- `phpunit.xml` has no coverage config; Xdebug/PCOV NOT installed — coverage % is unmeasurable. This is acceptable for MVP but should be a documented follow-up.
- `danharrin/livewire-rate-limiting` is present transitively (via Filament v5); no separate config.

**Follow-ups carried over from prior verify phases (per task brief).**
- Render coverage for all 8 field types in the public form (the gap above).
- TDD evidence table format (process note, not code).
- Slow 50-field cap test (24s mentioned in the brief) — the test does go through the resource path, not an optimized one. Optimization is optional polish.
- Livewire v4.3.1 `BinaryFileResponse` workaround (in `FormResource::exportResponsesAction`) — documented in code, no fix needed (upstream).

### Affected Areas

- `resources/views/livewire/public/public-form.blade.php` — responsive polish (Tailwind breakpoints), ARIA error association, wire:loading on submit, no-`{!! !!}` audit, success-page polish.
- `resources/views/layouts/public.blade.php` — viewport meta confirmed; ensure consistent Vite include; no change expected.
- `resources/views/public/home.blade.php` — placeholder. Out of scope unless a quick rebrand is desired.
- `app/Livewire/Public/PublicForm.php` — no code change expected (validation and rate limit are correct). Maybe add a top-of-method comment to document the order: validate → rate-limit → persist.
- `tests/Feature/Livewire/PublicFormTest.php` — add dedicated `assertSee` render tests for `Textarea`, `Number`, `Date`, `Email`, `Select`, `Checkbox`. Add a "thank-you" UX test (e.g. submit button is disabled mid-submit if `wire:loading` is added).
- `tests/Feature/Flows/` — NEW directory for the end-to-end Pest flow tests. One file per critical flow: registration → email verification → login, and creator journey → form creation → publish → public submission → response surface → export.
- `.env.example` — add an inline security comment block (APP_DEBUG=false in production, APP_ENV=production, force HTTPS at the proxy).
- `composer.json` — add a `composer pint` script (or document the no-config approach). No new deps required for Pint (already installed).
- `pint.json` — NEW, optional. If we want a project-specific config (e.g. `test`/`preset laravel` + minor trim rules), this is the file. Effort: Low.
- `phpstan.neon` — NEW, optional. If we add larastan for type checking. Effort: Medium (adds CI step).
- `openspec/specs/public-forms/spec.md` — minor MODIFIED scenario for ARIA / loading states (optional, can be a new ADDED requirement if the spec stays lean).
- `openspec/changes/fase-5-polish-hardening/specs/public-forms/spec.md` (delta) — likely the home for the polish scenarios.
- `openspec/changes/fase-5-polish-hardening/specs/security/` (delta) — new domain to document the hardening pass as a discrete contract.

### Approaches

#### 1. End-to-end test strategy (PRD §9 "tests de flujos críticos")

| Approach | Pros | Cons | Effort | Setup |
|----------|------|------|--------|-------|
| **A. Pest feature tests chaining steps in one `it()`** | Stays in the existing test pattern; no new tooling; fast; deterministic | One test asserts many things (less granular failures); harder to debug which step broke | Low | None — Pest is already there |
| **B. Laravel Dusk (browser E2E)** | Real browser, JS, Livewire; most realistic | Heavy install (chromedriver, etc.); flaky; not currently installed; ~minutes per test | High | Install Dusk + Chrome + driver |
| **C. HTTP simulation (`$this->get/post`) chained with `actingAs()`** | Fast; explicit; fits the public form route which is a real HTTP route | Doesn't exercise Livewire wire:model directly; would need to mix with `Livewire::test()` anyway | Low | None |

**Recommendation: A** (Pest feature flows). Two flow tests:
1. *Creator journey*: register → verify email (via `Notification::fake()` assert) → login → create form with one field → publish → see it in the list.
2. *Encuestado journey*: creator creates + publishes a form via factories → `GET /f/{slug}` 200 → submit via `Livewire::test()` → response persisted → creator opens EditForm and sees the response in `ResponsesRelationManager` → click export → xlsx bytes produced.

These two tests already cover most of the critical path. Dusk is overkill for MVP. The `Http::fake` approach is unnecessary because we already have HTTP routing tests (`RoutingTest`) and Livewire tests (`PublicFormTest`); E2E is a chain of those primitives.

#### 2. Code quality tooling (Pint + PHPStan decision)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Pint only (no config)** | Already installed; one `vendor/bin/pint` command; enforces PSR-12; zero new deps | No project-specific rules; no static type analysis; coverage % still unknown | Low (no install) |
| **B. Pint + PHPStan/Larastan** | Catches type bugs Pint cannot; better IDE feedback; gates regressions | New dev dep; baseline + cleanup; needs to be wired into composer scripts; learning curve | Medium |
| **C. Skip (rely on tests + manual review)** | Zero new tooling | No PSR-12 enforcement; diverges from Laravel default; no static check | None |

**Recommendation: A for MVP polish, B as an optional follow-up.** Run `vendor/bin/pint` once to fix the codebase in place, commit the diff, and add a `composer pint` script. Do NOT add PHPStan in this change — the codebase is small and tests are strict TDD; the value-per-effort ratio is low for a one-time polish. If a V1.1 follow-up wants PHPStan, that is a separate change.

#### 3. Responsive / accessibility approach (RNF-40, 41, 42)

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. Tailwind responsive utilities on the existing Blade** | No new tooling; minimal diff; same view; one source of truth | Touches the live template | Low |
| **B. Separate mobile/desktop Blade** | Independent UX tracks | Duplicates markup; risk of drift; YAGNI for a one-page form | Medium |
| **C. CSS framework component library** | Pre-built a11y patterns | Heavy install; style lock-in; contradicts the Tailwind we already have | High |

**Recommendation: A.** The public form is already a single column with `block w-full` controls; mobile-first by construction. Polish = (1) add a `sm:mt-2 md:mt-4` or similar breakpoint ladder for spacing on wider screens, (2) add ARIA `aria-required` and `aria-invalid` on inputs, (3) add `wire:loading.attr="disabled"` + `wire:target="submit"` on the submit button, (4) add a `role="alert"` on the error `<p>` (or `aria-live="polite"`), (5) add a `sr-only` "required" text alternative to the `*` indicator for screen readers, (6) keep the existing label association.

#### 4. UX polish scope

| Approach | Pros | Cons | Effort |
|----------|------|------|--------|
| **A. `wire:loading` + submit disabled + success animation** | Real UX win; small diff; prevents double-submits | Adds Livewire attribute wiring | Low |
| **B. Skip (functional is enough for MVP)** | Zero risk | Double-submit possible; rough edge on slow connections | None |
| **C. Add a comprehensive UX overhaul (multi-step, autosave, etc.)** | Big polish | Out of scope; US-17 (V2 conditional) territory; not a Fase 5 ask | High |

**Recommendation: A** for the public form submit button only. Admin (`Filament`) is already polished by Filament v5 itself; no extra work.

### Recommendation

Apply a **focused, TDD-driven polish change** scoped to:
1. **Responsive + accessibility** on `public-form.blade.php`: breakpoint spacing, ARIA `aria-required` + `aria-invalid` + `aria-describedby` on the error `<p>`, `wire:loading.attr="disabled"` on submit, `aria-live="polite"` on the error region, `sr-only` "required" text for screen readers. Keep the same `for`/`id` association.
2. **End-to-end flow tests**: two Pest feature tests in a new `tests/Feature/Flows/` directory — creator journey (register → verify → login → create → publish) and encuestado journey (visit → submit → see in admin → export). Use existing test primitives; do NOT add Dusk.
3. **Render coverage for all 8 field types** in the public form: add dedicated `assertSee` tests for `Textarea`, `Number`, `Date`, `Email`, `Select`, `Checkbox` (Text + Radio already covered by the existing "renders a published form" test). Small follow-up that closes the Fase 2 verify gap.
4. **Security hardening pass (mostly already done)**: add an inline security comment block in `.env.example` (APP_DEBUG=false, APP_ENV=production, HTTPS at the proxy). Add a `composer pint` script + run Pint once to fix style drift. Confirm RNF-17 with a unit test that Filament's login throttles at 5 attempts (already covered by `LoginTest::it('throttles repeated failed login attempts')`). Document the 208-test green + RNF-10..17 status in the proposal.
5. **Code quality**: add a project-local `pint.json` extending the `laravel` preset (low effort, no new deps) OR skip the config and rely on defaults. Add a `composer pint` script. Do NOT add PHPStan.
6. **No scope creep**: skip welcome.blade.php rebrand, skip 50-field test optimization, skip V2 conditional logic, skip social login, skip CSV export. These are explicitly out of Fase 5.

Reasoning: this is the smallest diff that satisfies PRD §9, the most RNFs (10..17, 40..42, 50..53), and the remaining verify follow-ups. It stays inside strict TDD by adding tests before the view changes and confirming all 208 + new tests pass.

### Risks

- **View regression on responsive changes.** Touching the public form is a hot path. Mitigation: add render-coverage tests for all 8 types first (TDD red), then make the ARIA + breakpoint edits (green), then re-run the existing public-form tests to confirm no visual diff.
- **Tailwind classes not present if Vite hasn't built `app.css`.** The public layout only loads Vite when `public/build/manifest.json` or `public/hot` exists. Tests run in headless mode without Vite; the view renders fine because classes are strings (Tailwind v4 doesn't need to "see" the markup at render time). For the production browser, Vite builds must include the new classes — Tailwind v4's JIT scans the source files automatically, so any new `sm:`, `md:`, `aria-` etc. utilities will be in the bundle.
- **Double-submit on slow connections without `wire:loading.attr="disabled"`.** Already mitigated by the rate limiter (10/min), but the UX is poor — the user sees a stale form and may click twice. The polish fix is the recommendation above.
- **End-to-end flow test brittleness.** A long chained `it()` may produce noisy failures. Mitigation: keep each flow test under ~30 assertions; use descriptive test names; isolate cache between tests (already done with `Cache::flush()` in `beforeEach`).
- **Pint style fixes may produce a noisy diff.** Mitigation: scope the first Pint run to a `--test` dry-run to estimate the diff before committing; if it's large, run only on `app/`, `tests/`, `config/` and exclude `database/factories/` if needed.
- **PHPStan deferred.** PHPStan would catch a few subtle issues (`Request::ip()` trust, `Str::random(20)` collision probability) but is out of scope for Fase 5 polish. Document as a V1.1 follow-up.
- **Coverage % still unmeasurable.** Xdebug/PCOV not installed. Documented as a known gap; not blocking MVP.
- **`.env.example` documentation drift.** If we add comments, they may not match what the operations team actually does. Keep the comment short and reference the README (or this proposal) for the full production checklist.

### Ready for Proposal

Yes. The change is well-scoped, the codebase is complete, and the recommendations are clear. The orchestrator should ask the user these product decisions in the proposal-question round:

1. **End-to-end flow scope** — accept the two recommended flows (creator journey + encuestado journey) or expand to a third (e.g. duplicate-then-edit flow, pause-then-resume flow)? Recommend: keep it to the two recommended; the spec already covers the alternatives at the unit/feature level.
2. **Code quality tooling** — Pint only (recommended) or Pint + PHPStan? Recommend Pint only for this change; PHPStan as a V1.1 follow-up.
3. **Accessibility level target** — WCAG 2.1 AA "good faith" (recommended: ARIA on errors + label association + submit disabled state + screen-reader text) vs. a deeper audit (focus order testing with axe-core, contrast verification). Recommend: good-faith AA. A full audit is a V1.1 follow-up.
4. **Responsive breakpoints** — accept mobile-first + minor `sm:`/`md:` polish (recommended), or commit to a separate tablet/desktop layout pass? Recommend: single layout, breakpoint polish.
5. **UX polish on the public form** — `wire:loading` + submit disabled + screen-reader "submitting" live region (recommended), or skip UX and ship as-is? Recommend: ship the polish; small effort, big UX win.
6. **`.env.example` security note** — add the inline comment block (recommended) or rely on a separate `DEPLOYMENT.md`? Recommend: add the comment (cheap, in-place), and reference the comment from the proposal.
7. **Welcome/landing page** — keep the placeholder (recommended) or replace with a small marketing stub? Recommend: keep the placeholder; out of Fase 5 scope.
