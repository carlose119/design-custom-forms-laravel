# Proposal: Fase 0 — Application Scaffold

## Intent

Bootstrap the FormFlow skeleton so Fase 1+ build form builder / public forms / responses / Excel export on a working Laravel 13 + Filament v5 + Livewire 4 + MariaDB base with auth + a passing test suite. Repo today holds only `PRD.md`/`openspec`/`.atl`/`.git` — no app code, no test runner.

**PRD scope adjustment**: email verification (PRD V1.1 / US-04, RF-07) is promoted to MVP — login requires a verified email (user-confirmed decision).

## Scope

### In Scope
- Laravel 13 scaffold via temp-dir + include-list merge (preserves `PRD.md`/`openspec`/`.atl`/`.git`)
- Filament v5 panel at `/admin` with native auth (login, registration, email verification, session)
- Livewire 4 (transitive via Filament) public front at `/`
- MariaDB 10.11 `.env` override (`mysql`, port 3306) + `CREATE DATABASE` + base migrations
- Public self-registration + login + email verification (`MustVerifyEmail` + `verified` middleware)
- Pest v4 (+ pest-plugin-laravel v4); PHPUnit 12 retained as engine
- Tailwind v4 via `@tailwindcss/vite` (public front only; Filament bundles own admin CSS)
- Placeholder "My Forms" dashboard widget (empty-state; real Forms resource = Fase 1)
- Flip `openspec/config.yaml` `strict_tdd: true` + set `test_command`

### Out of Scope
- Form/FormField/Response models + migrations (Fase 1); form builder (Fase 1); public rendering (Fase 2); responses panel (Fase 3); realtime + Excel export (Fase 4)
- Password reset beyond Filament native; social login (V2); multi-tenancy/billing

## Capabilities

> Contract for sdd-spec. `openspec/specs/` is empty (greenfield).

### New Capabilities
- `creator-auth`: registration / login / email-verification / session via Filament native auth + public registration route; verified-only panel access
- `app-skeleton`: Laravel 13 + Filament v5 + Livewire 4 + MariaDB + Pest v4 + Tailwind v4/Vite bootstrap; panel at `/admin`, front at `/`; "My Forms" placeholder dashboard

### Modified Capabilities
- None (greenfield)

## Approach

`composer create-project laravel/laravel` into a sibling temp dir, then merge the skeleton (`app/`, `artisan`, `composer.json`, `package.json`, `public/`, `resources/`, `routes/`, `vite.config.js`, `.env.example`, `bootstrap/`, `config/`, `database/`, `lang/`, `storage/`, `tests/`) into the repo root with an explicit include-list that preserves `PRD.md`, `.atl`, `openspec`, `.git`. Then `composer install`, `php artisan key:generate`. Install Filament v5 (`composer require filament/filament:^5`, `php artisan filament:install --panels`) → panel at `/admin`; enable native auth features + public registration route. Override `.env` → MariaDB; `CREATE DATABASE`; run base migrations. Add Pest v4 + plugin. Implement `MustVerifyEmail` on `User` + `verified` middleware for panel. Add placeholder Filament "My Forms" widget. Finally flip `config.yaml` `strict_tdd: true`.

## Affected Areas

| Area | Impact | Description |
|------|--------|-------------|
| `composer.json` | New | Laravel 13 + filament/filament ^5 + pest ^4 |
| `.env` / `.env.example` | New | sqlite→mysql (MariaDB 10.11, port 3306) |
| `app/Models/User.php` | Modified | implements `MustVerifyEmail` |
| `app/Providers/Filament/` | New | admin panel at `/admin`, native auth |
| `app/Filament/` (MyForms) | New | placeholder empty-state dashboard |
| `routes/web.php` | New | public registration route; placeholder front |
| `tests/` + `tests/Pest.php` | New | Pest v4 bootstrap |
| `openspec/config.yaml` | Modified | `strict_tdd: true`, `test_command` set |

## Risks

| Risk | Likelihood | Mitigation |
|------|------------|------------|
| composer clobbers existing files | Med | temp-dir + include-list; verify `openspec`/`PRD.md` survive pre-commit |
| Filament v5 recency / less community content | Low | official v5 docs (v5.6.x stable) |
| SQLite default vs MariaDB divergence | Med | mandatory `.env` override + test DB; checklist item |
| Email verification login friction | Low | clear verification notice + resend link |
| ext-intl required by Filament | Low | confirm on CI/deploy (local: present) |

## Rollback Plan

Greenfield: delete all scaffolded files except `PRD.md`, `openspec`, `.atl`, `.git`; restore `openspec/config.yaml` `strict_tdd: false`; drop `design_custom_forms` DB. No business migrations to revert.

## Dependencies

- PHP 8.4 (present), MariaDB 10.11 (present), Node 22 (present)
- Composer 2.8, ext-intl (present)
- Internet for Packagist / npm

## Success Criteria

- [ ] `php artisan test` / `pest` passes (green)
- [ ] `php artisan serve` boots without error
- [ ] `/admin/login` renders the Filament login screen
- [ ] A user can register via the public registration route
- [ ] A verification email is sent on registration
- [ ] A verified user logs in and sees the "My Forms" placeholder dashboard
- [ ] MariaDB is the configured DB (not SQLite)
- [ ] `openspec/config.yaml` has `strict_tdd: true`
