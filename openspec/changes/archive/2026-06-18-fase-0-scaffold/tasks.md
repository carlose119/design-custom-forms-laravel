# Tasks: Fase 0 — Application Scaffold

## Review Workload Forecast

| Field | Value |
|-------|-------|
| Estimated changed lines | ~250-300 human-reviewed (vendor boilerplate excluded) |
| 400-line budget risk | Low |
| Chained PRs recommended | No |
| Suggested split | Single PR |
| Delivery strategy | ask-always |
| Chain strategy | pending |

Decision needed before apply: No
Chained PRs recommended: No
Chain strategy: pending
400-line budget risk: Low

### Suggested Work Units

| Unit | Goal | Likely PR | Notes |
|------|------|-----------|-------|
| 1 | Scaffold + Filament + auth wiring + dashboard + Pest suite + config flip | PR 1 | base=main; single PR; vendor/composer boilerplate excluded from review budget |

## Phase 1: Foundation (Laravel scaffold + MariaDB)

- [x] 1.1 `composer create-project laravel/laravel` into a sibling temp dir; merge skeleton (`app/`, `artisan`, `composer.json`, `package.json`, `public/`, `resources/`, `routes/`, `vite.config.js`, `.env.example`, `bootstrap/`, `config/`, `database/`, `lang/`, `storage/`, `tests/`) into repo root via include-list; verify `PRD.md`/`openspec`/`.atl`/`.git` survive (Scenario: Repo assets survive scaffold).
- [x] 1.2 `composer install` + `php artisan key:generate`.
- [x] 1.3 `.env` + `.env.example`: override DB to MariaDB (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=formflow`, `DB_USERNAME=root`, `DB_PASSWORD=`); `CREATE DATABASE formflow` + `formflow_testing`.
- [x] 1.4 `php artisan migrate` against MariaDB (Scenario: MariaDB configured and migrations run).

## Phase 2: Core packages (Filament v5 + Pest v4)

- [x] 2.1 `composer require filament/filament:^5`; `php artisan filament:install --panels` → panel at `/admin`.
- [x] 2.2 `composer require pestphp/pest:^4 pestphp/pest-plugin-laravel:^4 --dev`; scaffold `tests/Pest.php` per pest-plugin-laravel docs; replace `phpunit.xml` only if the plugin manages it.
- [x] 2.3 Verify `composer.lock` pins filament ^5, livewire ^4, pest ^4 (Scenario: Locked versions and runnable test suite).

## Phase 3: Auth wiring (Filament native auth + verified)

- [x] 3.1 `app/Models/User.php`: add `implements Illuminate\Contracts\Auth\MustVerifyEmail` (Scenario: Verification email sent on registration).
- [x] 3.2 `app/Providers/Filament/AdminPanelProvider.php`: chain `->login()->registration()->passwordReset()->emailVerification()->profile()` + `->middleware('verified')` on panel routes (Scenarios: Verified creator can log in to panel; Unverified creator redirected to verification notice).
- [x] 3.3 Verify `GET /admin/login` + `GET /admin/register` render Filament screens (Scenario: Panel login and front are reachable).

## Phase 4: Front + Placeholder Dashboard

- [x] 4.1 `routes/web.php`: public front placeholder at `/` (Livewire page or simple view returning 200) (Scenario: Panel login and front are reachable).
- [x] 4.2 `app/Filament/Pages/MyForms.php` (or `Widgets/MyFormsWidget.php`): empty-state "You have no forms yet" + disabled "New Form" button; register on Dashboard (Scenario: Verified creator sees empty My Forms).
- [x] 4.3 Verify unauthenticated `GET /admin` redirects to login (Scenario: Unauthenticated dashboard access redirected).

## Phase 5: Pest tests (assert spec scenarios + Success Criteria)

- [x] 5.1 `tests/Unit/UserModelTest.php`: `User implements MustVerifyEmail` + password hashed on save (Scenarios: Password is not stored in plaintext; Verification email sent).
- [x] 5.2 `tests/Feature/Auth/RegistrationTest.php`: registration creates user + dispatches verification email + duplicate email rejected + weak/missing fields rejected (Scenarios: Successful registration; Duplicate email rejected; Weak password or missing fields rejected; Verification email sent).
- [x] 5.3 `tests/Feature/Auth/LoginTest.php`: verified login reaches panel + unverified blocked + wrong password rejected + repeated failures throttled (Scenarios: Successful login for verified user; Login rejected for unverified user; Login rejected for wrong password; Rate limiting after repeated failures).
- [x] 5.4 `tests/Feature/Auth/EmailVerificationTest.php`: notice rendered + verify link sets `email_verified_at` + resend dispatches fresh email (Scenarios: Unverified creator redirected to verification notice; Resend verification link).
- [x] 5.5 `tests/Feature/Panel/DashboardTest.php`: verified user lands on My Forms empty state + unauthenticated redirected to login + logout ends session (Scenarios: Verified creator sees empty My Forms; Unauthenticated dashboard access redirected; Logout ends session).
- [x] 5.6 `tests/Feature/Panel/RoutingTest.php`: `GET /admin/login` 200 + `GET /` 200 (Scenario: Panel login and front are reachable).
- [x] 5.7 `tests/Feature/Config/BootstrapTest.php`: `composer.lock` locks filament^5/livewire^4/pest^4 + `.env` `DB_CONNECTION=mysql` + `config.yaml` `strict_tdd=true` + breeze/fortify absent (Scenarios: Locked versions; Native Filament auth only; Pest is the runner and strict_tdd is on; MariaDB configured).

## Phase 6: Config flip + finalize

- [x] 6.1 `openspec/config.yaml`: set `strict_tdd: true` + `apply.test_command: "php artisan test"` + `verify.test_command: "php artisan test"` (Scenario: Pest is the runner and strict_tdd is on).
- [x] 6.2 Run `php artisan test`; assert green; walk every proposal Success Criteria checkbox.
- [x] 6.3 `git add -A` + initial scaffold commit (work-unit commit; orchestrator handles PR — do NOT open PR here).
