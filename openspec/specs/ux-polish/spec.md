# UX Polish Specification

## Purpose

Cross-cutting UX, accessibility, and code-quality polish applied to the public form surface and project configuration. Closes PRD §9 (Fase 5), RNF-40..42, RNF-50..52, and the `.env.example` documentation gap. Sibling to `public-forms` (behavioral contract) and `e2e-flows` (test contract).

## Requirements

### Requirement: Responsive Mobile-First Rendering (RNF-40)

The public form MUST be usable on a 375px viewport (mobile-first) and MUST improve its layout at larger breakpoints.

#### Scenario: Usable at 375px

- GIVEN a published form
- WHEN rendered at 375px wide
- THEN no horizontal overflow is introduced
- AND every control is reachable without zooming

#### Scenario: Improves at larger breakpoints

- GIVEN a published form
- WHEN rendered at progressively larger viewports
- THEN spacing, typography, and control sizing adjust at the next breakpoint

### Requirement: Label-Input Association (RNF-41)

Each form input MUST have an associated label so the input has an accessible name. Association MUST use an explicit `for`/`id` pair OR a wrapping `<label>` element.

#### Scenario: Explicit for/id on single-control fields

- GIVEN a form with `text`, `textarea`, `email`, `number`, `date`, or `select` fields
- WHEN rendered
- THEN each input has a matching `id` and a `<label for="…">` referencing that id

#### Scenario: Wrapping label for grouped controls

- GIVEN a form with `radio` or `checkbox` options
- WHEN rendered
- THEN each option is wrapped in (or explicitly tied to) a `<label>`

### Requirement: ARIA for Required and Error States (RNF-41, RNF-42)

Required fields MUST be announced as required, and validation errors MUST be programmatically associated with their input and announced when they appear.

#### Scenario: Required field exposes aria-required

- GIVEN a required field
- WHEN rendered
- THEN the input has `aria-required="true"`
- AND a screen-reader-only "required" text is available

#### Scenario: Error is associated and announced

- GIVEN a validation error is shown for a field
- WHEN the error renders
- THEN the input has `aria-invalid="true"`
- AND `aria-describedby` points to the error message
- AND the error container has `role="alert"` (or equivalent live region)

### Requirement: Keyboard Navigation (RNF-41)

The public form MUST be fully navigable via keyboard, following natural document order.

#### Scenario: Tab traversal follows field order

- GIVEN a published form with N fields
- WHEN the user presses Tab repeatedly from the first focusable element
- THEN focus reaches each field and the submit control in document order
- AND no field is unreachable by keyboard

### Requirement: Submit Loading and Disabled State

The submit control MUST show a loading indicator and MUST be disabled while a submission is in flight, preventing duplicate submissions from re-clicks.

#### Scenario: Submit disabled while in flight

- GIVEN a valid form ready to submit
- WHEN the user activates submit
- THEN the submit control is `disabled` until the request completes
- AND the user cannot re-submit while the request is in flight

#### Scenario: Loading indicator visible while in flight

- GIVEN a submission is in flight
- WHEN the user views the page
- THEN a loading indicator is visible
- AND it is hidden once the request resolves

### Requirement: Production Environment Documentation

The repository MUST ship an `.env.example` documenting production-required values for `APP_DEBUG` and `APP_ENV`.

#### Scenario: .env.example documents production values

- GIVEN a developer clones the repository
- WHEN they inspect `.env.example`
- THEN inline comments indicate `APP_DEBUG=false` and `APP_ENV=production` for production
- AND no new environment variables are introduced

### Requirement: Code Quality Tooling (Pint) (RNF-50)

The project MUST expose `laravel/pint` as a Composer script and the formatted code under `app/`, `tests/`, and `config/` MUST pass a Pint check.

#### Scenario: composer pint passes on scoped paths

- GIVEN the developer runs the Pint script
- WHEN Pint inspects `app/`, `tests/`, and `config/`
- THEN the check exits with status 0
- AND no style fixes are required on the scoped paths
