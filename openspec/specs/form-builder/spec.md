# Form Builder Specification

## Purpose

Creator-owned typed-field forms via a Filament v5 Form Resource scoped by `user_id`. Public rendering and responses are Fase 2+.

## Requirements

### Requirement: Form Model & Ownership

Forms MUST be owned by a creator (`user_id`) with `title`, `description`, `status`, `slug`, timestamps; no title, no persist.

#### Scenario: Persisted with owner

- GIVEN an authenticated creator
- WHEN a titled form is created
- THEN it persists with `user_id` set

#### Scenario: Titleless rejected

- GIVEN an authenticated creator
- WHEN a form lacks a title
- THEN persistence is rejected

### Requirement: Slug Generation

A 20-char random slug MUST be generated on create (RNF-14), unique with retry, immutable.

#### Scenario: Auto-generated

- GIVEN a new form
- WHEN it persists
- THEN a 20-char random slug is stored

#### Scenario: Collision retried

- GIVEN a form with slug S
- WHEN a new form gets S
- THEN it retries until unique

### Requirement: Status Lifecycle (Fase 1)

`status` supports `draft|published|paused|closed` with a reversible transition graph: `draft→published`, `published→paused`, `paused→published`, `published→closed`, `closed→published` (re-openable; `closed` is NOT terminal). Publish, pause, close, re-publish, and re-open MUST be exposed as Filament Resource actions reusing the `update` ability. Publish MUST be rejected when the form has zero fields. Invalid transitions (e.g. `draft→paused` directly, or a no-op `published→published`) MUST be rejected. If the last field is deleted while `published`, the form MUST auto-transition to `paused`.

(Previously: Fase 1 only used `draft`; publish/pause/close actions were not available.)

#### Scenario: Defaults to draft

- GIVEN a new form
- WHEN it persists
- THEN status is `draft`

#### Scenario: Publish available with field guard

- GIVEN a draft form with at least one field
- WHEN the creator triggers publish
- THEN status becomes `published`
- AND publish/pause/close actions are available on the resource

#### Scenario: Publish rejected with zero fields

- GIVEN a draft form with zero fields
- WHEN the creator triggers publish
- THEN the transition is rejected and status stays `draft`

#### Scenario: Pause and re-publish

- GIVEN a published form
- WHEN the creator pauses
- THEN status becomes `paused`
- WHEN the creator re-publishes
- THEN status becomes `published`

#### Scenario: Close and re-open

- GIVEN a published form
- WHEN the creator closes
- THEN status becomes `closed`
- WHEN the creator re-opens
- THEN status becomes `published`

#### Scenario: Invalid transition rejected

- GIVEN a draft form
- WHEN the creator attempts to pause or close directly
- THEN the transition is rejected and status stays `draft`

#### Scenario: No-op transition rejected

- GIVEN a published form
- WHEN the creator triggers publish again
- THEN the no-op transition is rejected and status stays `published`

#### Scenario: Auto-pause on last field delete

- GIVEN a published form with exactly one field
- WHEN that field is deleted
- THEN status auto-transitions to `paused`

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

### Requirement: FormField Model

Fields belong to a form with `type`, `label`, `key`, `help_text`, `is_required`, `options` (JSON), `sort_order`, `form_id`; no label, no persist.

#### Scenario: Persisted with parent

- GIVEN an existing form
- WHEN a labeled field is added
- THEN it persists with `form_id` set

#### Scenario: Labelless rejected

- GIVEN an existing form
- WHEN a field lacks a label
- THEN persistence is rejected

### Requirement: MVP Field Types

Exactly 8 types as a backed enum: text, textarea, email, number, radio, checkbox, select, date.

#### Scenario: Each creatable

- GIVEN the 8 types
- WHEN each is created
- THEN each persists correctly

#### Scenario: Invalid rejected

- GIVEN a form
- WHEN an unsupported type is used
- THEN persistence is rejected

### Requirement: Conditional Options

`options` applies only to radio/checkbox/select; the editor SHOULD hide for other types.

#### Scenario: Visible for select

- GIVEN a `select` field
- WHEN the builder renders
- THEN the options editor shows

#### Scenario: Hidden for text

- GIVEN a `text` field
- WHEN the builder renders
- THEN the options editor hides

### Requirement: Field Ordering

Order is preserved via `sort_order`; the builder allows reordering.

#### Scenario: Reorder persists

- GIVEN fields F1, F2
- WHEN reordered to F2, F1
- THEN `sort_order` reflects it

### Requirement: 50-Field Cap

A form holds at most 50 fields.

#### Scenario: 50th accepted

- GIVEN 49 fields
- WHEN a 50th is added
- THEN it persists

#### Scenario: 51st rejected

- GIVEN 50 fields
- WHEN a 51st is added
- THEN it is rejected

### Requirement: Form Resource CRUD (Scoped)

List/Create/Edit/View scoped by `user_id` (RNF-13); create sets owner; no cross-creator access.

#### Scenario: Lists own only

- GIVEN creators A and B
- WHEN A lists forms
- THEN only A's show

#### Scenario: Cross-creator denied

- GIVEN A and B's form
- WHEN A targets B's form
- THEN access is denied (403/404)

#### Scenario: Create sets owner

- GIVEN an authenticated creator
- WHEN they create a form
- THEN `user_id` is set

### Requirement: Duplicate Form

Duplicate replicates a Form and its fields with a new `id`, new slug, `status = draft`; original unaffected.

#### Scenario: Copy with new slug

- GIVEN a form with fields
- WHEN duplicated
- THEN a new form gets a fresh slug and `draft`

#### Scenario: Fields match

- GIVEN N fields
- WHEN duplicated
- THEN the copy has N matching fields; original unchanged

### Requirement: Delete Form (Cascade)

Delete cascades FormFields; other forms' fields remain.

#### Scenario: Cascades fields

- GIVEN forms F and G with fields
- WHEN F is deleted
- THEN F's fields go; G's remain

### Requirement: Repeater Field Builder

Create/Edit uses a repeater for add, reorder, edit, delete inline.

#### Scenario: Add

- GIVEN a form in edit
- WHEN a row is added
- THEN it persists on save

#### Scenario: Reorder

- GIVEN repeater rows
- WHEN dragged to reorder
- THEN order persists on save

#### Scenario: Delete

- GIVEN a repeater row
- WHEN removed
- THEN the field is deleted on save

#### Scenario: Edit inline

- GIVEN a repeater row
- WHEN edited inline
- THEN changes persist on save

### Requirement: Per-Form Responses Surface

The Form Resource MUST expose a responses surface to the creator: a related-records surface attached to the Form Edit page MUST render that form's responses, and the Form list table MUST include a response-count column showing how many responses each form has.

#### Scenario: Form Edit page exposes responses surface

- GIVEN a form owned by the authenticated creator
- WHEN the creator opens the Form Edit page
- THEN a responses surface listing the form's responses is rendered

#### Scenario: Form list shows response count

- GIVEN a form with N responses
- WHEN the Form list is rendered
- THEN the row shows the count N for that form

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

### Requirement: Per-Field Validation Rules UI

The field builder Repeater MUST expose a Validation section that shows rule inputs conditionally based on the field's selected type. The inputs MUST bind to the field's per-field rules store. See `field-validation` for the storage contract.

| Field type | Inputs shown |
|------------|--------------|
| text, textarea, email | min_length, max_length, pattern |
| number | min_value, max_value |
| date, radio, checkbox, select | none |

The section MUST default to collapsed and MUST be visible on both Create and Edit pages. The default value for the per-field rules store MUST be null (no rules) when a field is added.

#### Scenario: Length inputs visible for text

- GIVEN the creator selects a `text` field
- WHEN the Repeater row renders
- THEN `min_length` and `max_length` inputs are visible

#### Scenario: Range inputs visible for number

- GIVEN the creator selects a `number` field
- WHEN the Repeater row renders
- THEN `min_value` and `max_value` inputs are visible

#### Scenario: No inputs for select

- GIVEN the creator selects a `select` field
- WHEN the Repeater row renders
- THEN no validation inputs are visible

#### Scenario: Rules persist on save

- GIVEN the creator enters `min_length = 3` and `max_length = 100` on a text field
- WHEN the form is saved
- THEN the values are persisted on the field
- AND they reload on subsequent edits

#### Scenario: New field defaults to null rules

- GIVEN the creator adds a new field
- WHEN the field is saved without entering any rules
- THEN the per-field rules store is null
- AND no extra validation is applied

### Requirement: Pattern Compile Validation on Save

The pattern input MUST be validated as a valid regex before the form is saved. An unparsable pattern MUST be rejected with an error on the pattern input. The pattern input MUST also be limited to 255 characters to mitigate catastrophic regex backtracking.

#### Scenario: Valid regex accepted

- GIVEN the creator enters `pattern = "^[a-z]+$"` on a text field
- WHEN the form is saved
- THEN the save succeeds

#### Scenario: Invalid regex rejected with input error

- GIVEN the creator enters `pattern = "["` on a text field
- WHEN the form is saved
- THEN the save is rejected
- AND an error is shown on the pattern input

#### Scenario: Pattern length capped at 255

- GIVEN the creator enters a 256-character pattern
- WHEN the form is saved
- THEN the save is rejected with an error on the pattern input
