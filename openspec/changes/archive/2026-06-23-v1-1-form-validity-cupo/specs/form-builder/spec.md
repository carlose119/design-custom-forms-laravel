# Delta for Form Builder

## MODIFIED Requirements

### Requirement: Forward-Looking Columns

`forms` MUST have nullable `validation_rules` (JSON), `opens_at`, `closes_at`, and `max_responses`. The `opens_at`, `closes_at`, and `max_responses` columns MUST be active and behavior-defining: they are evaluated on every public render and submission to determine validity window and cupo (see `form-validity`).
(Previously: the three columns were present and nullable but inert; no code or spec consulted them.)

#### Scenario: Nullable and inert baseline (historical)

- GIVEN the migration ran
- WHEN a form is created
- THEN the columns are nullable and unused

#### Scenario: opens_at and closes_at drive validity state

- GIVEN a form with `opens_at` and `closes_at` set
- WHEN the form is rendered publicly
- THEN the validity window is evaluated against the current time
- AND the matching state (`not_yet_open` / `open` / `window_closed`) is used

#### Scenario: max_responses drives cupo

- GIVEN a form with `max_responses` set
- WHEN submissions are persisted
- THEN the response count is compared against `max_responses`
- AND the form auto-closes when the count reaches the limit

## ADDED Requirements

### Requirement: Creator Availability Settings (US-22, US-23)

The Form Resource form schema MUST include an Availability section exposing three nullable inputs: `opens_at` (datetime), `closes_at` (datetime), and `max_responses` (numeric, minimum 1). The section MUST be visible on both Create and Edit pages. All three inputs MUST be nullable (a form may have no apertura, no cierre, and no cupo). Values MUST persist on save.

#### Scenario: Availability section renders on Edit

- GIVEN an existing form
- WHEN the creator opens the Edit page
- THEN an Availability section is rendered
- AND the three inputs are present and labeled

#### Scenario: Saving values persists them

- GIVEN a form in Edit
- WHEN the creator sets `opens_at`, `closes_at`, and `max_responses` and saves
- THEN the values are persisted on the form
- AND they appear on subsequent reloads

#### Scenario: Null values are accepted

- GIVEN a form in Edit
- WHEN the creator leaves all three Availability inputs null and saves
- THEN the form persists successfully
- AND no validity or cupo rules are applied

### Requirement: Cross-Field Validation of Availability Dates

When both `opens_at` and `closes_at` are set, the system MUST reject a save where `closes_at` is strictly before `opens_at`. The error MUST identify which field is invalid. When only one date is set, no cross-field rule applies.

#### Scenario: closes_at before opens_at is rejected

- GIVEN a form in Edit
- WHEN the creator sets `opens_at = 2026-07-01 10:00` and `closes_at = 2026-06-30 10:00` and saves
- THEN the save is rejected
- AND an error identifies the `closes_at` field

#### Scenario: closes_at equal to opens_at is allowed

- GIVEN a form in Edit
- WHEN the creator sets `opens_at` and `closes_at` to the same value and saves
- THEN the form persists successfully

#### Scenario: Only one date set skips cross-field validation

- GIVEN a form in Edit
- WHEN the creator sets only `opens_at` (no `closes_at`) and saves
- THEN the form persists successfully with no cross-field error
