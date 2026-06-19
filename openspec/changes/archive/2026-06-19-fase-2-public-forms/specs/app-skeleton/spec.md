# Delta for App Skeleton

## MODIFIED Requirements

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
