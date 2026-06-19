# App Skeleton Specification

## Purpose

Bootstrap the FormFlow application skeleton on Laravel 13 + FilamentPHP v5 + Livewire 4 + MariaDB + Pest v4 + Tailwind v4/Vite, with the panel at `/admin`, a public front at `/`, and a placeholder "My Forms" dashboard. Repo assets (`PRD.md`, `openspec/`, `.atl/`, `.git`) MUST be preserved during scaffold.

## Requirements

### Requirement: Framework Versions

The application MUST run on Laravel 13 with FilamentPHP v5, Livewire 4, Pest v4, and Tailwind v4 via Vite. PHPUnit 12 is retained as the test engine.

#### Scenario: Locked versions and runnable test suite

- GIVEN the scaffolded composer.json and package.json
- WHEN dependencies are installed
- THEN Laravel 13, filament/filament ^5, livewire ^4, pest ^4, and @tailwindcss/vite are locked
- AND `php artisan test` (Pest) runs

### Requirement: Database

The application MUST use MariaDB (MySQL driver) as the default database, NOT SQLite.

#### Scenario: MariaDB configured and migrations run

- GIVEN the scaffolded `.env`
- WHEN the app boots
- THEN `DB_CONNECTION=mysql` with the configured MariaDB host/port
- AND base migrations run against MariaDB with a test DB configured

### Requirement: Panel Routing

The Filament admin panel MUST be served at `/admin`. The public front MUST be served at `/`. A public form route `GET /f/{slug}` MUST be served without authentication, rendering the public form component for a given slug.

(Previously: only the `/` placeholder public front existed; no public per-form route.)

#### Scenario: Panel login and front are reachable

- GIVEN the scaffolded app is serving
- WHEN a client requests `GET /admin/login`
- THEN the Filament login screen returns 200
- WHEN a client requests `GET /`
- THEN the public front placeholder returns 200

#### Scenario: Public form route is reachable without auth

- GIVEN the app is serving and a published form with slug S exists
- WHEN an unauthenticated client requests `GET /f/S`
- THEN the public form route returns 200 without requiring authentication

### Requirement: Placeholder Dashboard

The system MUST show authenticated creators a "My Forms" view on panel landing that lists the creator's managed forms via the Form Resource. When the creator has no forms, the Form Resource empty state MUST be shown. A standalone placeholder widget MUST NOT be rendered once the Form Resource exists.

(Previously: a placeholder "My Forms" empty-state widget/page was shown to authenticated creators with no managed forms.)

#### Scenario: Verified creator sees the Form Resource list

- GIVEN a verified creator logged into the panel with one or more forms
- WHEN they land on the panel dashboard
- THEN the Form Resource list of managed forms is shown

#### Scenario: Empty state shown when creator has no forms

- GIVEN a verified creator with zero forms
- WHEN they land on the panel dashboard
- THEN the Form Resource empty state is shown, not a placeholder widget

#### Scenario: Unauthenticated dashboard access redirected

- GIVEN an unauthenticated visitor
- WHEN they request the panel dashboard
- THEN they are redirected to the login page

### Requirement: Auth Integration

The panel MUST use Filament native auth. Breeze and Fortify MUST NOT be installed.

#### Scenario: Native Filament auth only

- GIVEN the scaffolded composer.json
- WHEN dependencies are inspected
- THEN laravel/breeze and laravel/fortify are absent
- AND login uses Filament's native auth flow

### Requirement: Test Tooling

The application MUST ship with Pest v4 configured. `strict_tdd` in `openspec/config.yaml` MUST be `true` after scaffold, and `test_command` MUST be set.

#### Scenario: Pest is the runner and strict_tdd is on

- GIVEN the scaffolded app and updated openspec/config.yaml
- WHEN `php artisan test` is invoked
- THEN Pest runs the suite
- AND `openspec/config.yaml` reflects `strict_tdd: true` with a set `test_command`

### Requirement: Repo Preservation

The scaffold MUST preserve `PRD.md`, `openspec/`, `.atl/`, and `.git/` during the merge.

#### Scenario: Repo assets survive scaffold

- GIVEN the scaffold merge has completed
- WHEN the repo root is inspected
- THEN `PRD.md`, `openspec/`, `.atl/`, and `.git/` still exist and are untouched
