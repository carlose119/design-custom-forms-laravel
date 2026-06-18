# Design: Fase 0 — Application Scaffold

## Technical Approach

Bootstrap a greenfield Laravel 13 + Filament v5 + Livewire v4 + MariaDB + Pest v4 skeleton into a repo that already holds `PRD.md`, `openspec/`, `.atl/`, `.git/`. Use a temp-dir `composer create-project` + include-list merge so existing tracked files survive. Wire Filament v5 native auth (login + registration + email verification) on a panel at `/admin`; the creator's only authenticated surface is that panel. Maps to proposal Approach and `creator-auth` + `app-skeleton` specs.

## Architecture Decisions

### Decision: Scaffold strategy

**Choice**: `composer create-project laravel/laravel` into a sibling temp dir, then merge skeleton (`app/`, `artisan`, `composer.json`, `package.json`, `public/`, `resources/`, `routes/`, `vite.config.js`, `.env.example`, `bootstrap/`, `config/`, `database/`, `lang/`, `storage/`, `tests/`) into repo root via explicit include-list.
**Alternatives**: in-place `create-project` (refuses non-empty dir); manual file-by-file copy (error-prone).
**Rationale**: only safe way to bootstrap Laravel into a repo with existing tracked files without clobbering `PRD.md`/`openspec`/`.atl`/`.git`.

### Decision: Auth strategy

**Choice**: Filament v5 native auth only (login + registration + email verification built into the panel). No Breeze, no Fortify.
**Alternatives**: Breeze + Filament (duplicate `/login` vs `/admin/login`, extra maintenance); Fortify + Filament (headless API auth, overkill).
**Rationale**: creator's only authenticated surface is the Filament panel; Filament v5 ships its own auth; adding Breeze duplicates routes/views/middleware for zero gain. Public self-registration is wired via a Filament registration page/route.

### Decision: Email verification wiring

**Choice**: `User` implements `Illuminate\Contracts\Auth\MustVerifyEmail`; Filament panel uses Laravel's `verified` middleware on panel routes.
**Alternatives**: custom middleware; manual check in a base page.
**Rationale**: idiomatic, tested Laravel path; no reinvention. Filament v5 dispatches the verification email on registration when the model is `MustVerifyEmail`.

### Decision: Panel routing

**Choice**: Filament panel at `/admin` (default). Public front placeholder at `/` (Livewire page, minimal).
**Alternatives**: panel at `/panel` (rejected per user decision #4).
**Rationale**: user-confirmed.

### Decision: Database

**Choice**: MariaDB via MySQL driver. `.env`: `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=formflow`, `DB_USERNAME=root`, `DB_PASSWORD=` (Laragon default; document prod override). Test DB: MariaDB `formflow_testing` (parity-by-default).
**Alternatives**: sqlite in-memory for tests (fast but diverges from prod MariaDB semantics — JSON columns, strict mode).
**Rationale**: parity-by-default prevents migration/test drift; sqlite-in-memory is documented as a faster-but-divergent fallback for unit-only runs.

### Decision: Test tooling

**Choice**: Pest v4 + pest-plugin-laravel v4; PHPUnit 12 retained as engine. `php artisan test` invokes Pest via the plugin. After scaffold: `openspec/config.yaml` → `strict_tdd: true`, `test_command: php artisan test`.
**Alternatives**: PHPUnit-only (verbose, diverges from Filament's own test style); Pest+PHPUnit dual config (collapses into Pest — Pest is PHPUnit-compatible).
**Rationale**: Pest v4 is idiomatic modern Laravel testing, less boilerplate, expressive Given/When/Then via `it()->...`; Filament v5 itself dev-depends on `pest ^4.0`.

### Decision: Tailwind v4 via Vite

**Choice**: `@tailwindcss/vite` plugin for the public front; Filament v5 bundles its own admin CSS.
**Alternatives**: Tailwind v3 (legacy); Twin (overkill).
**Rationale**: Laravel 13 skeleton ships Tailwind v4 + Vite; Filament self-contains admin styles. Do NOT run Tailwind on Filament views.

### Decision: Placeholder "My Forms" dashboard

**Choice**: a Filament custom Page (or widget) registered on the panel Dashboard, rendering an empty-state "You have no forms yet" with a disabled "New Form" button.
**Alternatives**: bare Filament default dashboard (rejected per user decision #5).
**Rationale**: user-confirmed; sets the expectation for Fase 1.

## Data Flow

```
Visitor ──→ /register (Filament) ──→ User created (MustVerifyEmail)
   │                                       │
   │                                       └──→ verification email dispatched
   │                                                  │
   │ ←── user clicks signed link ←────────────────────┘
   │
   ↓
email_verified_at set ──→ /admin/login ──→ Filament session
                                                  │
                                                  └──→ /admin (Dashboard: "My Forms" empty state)
```

## File Changes

| File | Action | Description |
|------|--------|-------------|
| `composer.json` | Create | laravel/framework ^13, filament/filament ^5, pestphp/pest ^4, pestphp/pest-plugin-laravel ^4 |
| `.env` + `.env.example` | Create/Modify | MariaDB config (mysql, 3306, formflow); sqlite default overridden |
| `app/Models/User.php` | Modify | implements `MustVerifyEmail` |
| `app/Providers/Filament/AdminPanelProvider.php` | Create | panel at `/admin`, native auth features, `verified` middleware |
| `app/Filament/Pages/MyForms.php` (or `Widgets/MyFormsWidget.php`) | Create | placeholder empty-state dashboard |
| `routes/web.php` | Create | public front placeholder at `/` |
| `tests/Pest.php` | Create | Pest bootstrap |
| `tests/Feature/Auth/*` + `tests/Feature/Panel/*` | Create | auth + panel tests |
| `openspec/config.yaml` | Modify | `strict_tdd: true`, `test_command` set |

## Interfaces / Contracts

- `App\Models\User` implements `Illuminate\Contracts\Auth\MustVerifyEmail`.
- `AdminPanelProvider`:
  ```php
  ->path('admin')
  ->login()->registration()->passwordReset()->emailVerification()->profile()
  ->authenticated(fn () => redirect()->route('filament.admin.pages.dashboard'))
  ->middleware('verified') // on panel routes
  ```
- Placeholder page/widget contract: renders view `filament.pages.my-forms` with a disabled "New Form" button (no Form resource yet).

## Testing Strategy

| Layer | What to Test | Approach |
|-------|-------------|----------|
| Unit | `User` implements `MustVerifyEmail`; password hashed on save | Pest assertion tests |
| Feature/Integration | registration creates user + dispatches verification email; unverified blocked from `/admin`; verified logs in; `/admin/login` + `/` render; logout ends session | Pest `it()->...` with `RefreshDatabase` against `formflow_testing` |
| Config | composer.lock pins filament ^5, livewire ^4, pest ^4; `.env` `DB_CONNECTION=mysql`; config.yaml `strict_tdd: true` | Assert on locked files + config |
| E2E | NOT in Fase 0 | Dusk deferred |

## Migration / Rollout

Greenfield — no migration. Rollout = single scaffold commit (or small set of work-unit commits). Rollback = delete scaffolded files except `PRD.md`/`openspec`/`.atl`/`.git`; restore `config.yaml` `strict_tdd: false`; drop `formflow` + `formflow_testing` DBs.

## Open Questions

- [ ] Test DB default: chosen MariaDB `formflow_testing` (parity); in-memory sqlite documented as faster-but-divergent fallback. Confirm parity is the production intent.
- [ ] CI/deploy ext provisioning beyond local: local has `ext-intl` present (per exploration); confirm CI image + deploy server enable `ext-intl`/`ext-bcmath` or Filament install fails.
