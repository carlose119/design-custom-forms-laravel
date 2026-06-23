# Public Forms Specification

## Purpose

Unauthenticated rendering of published forms at `/f/{slug}`, per-type dynamic validation, transactional response collection, rate limiting, and confirmation. Non-published forms are rejected with a generic "not available" view.

## Requirements

### Requirement: Public Route

The system MUST serve a public form at `GET /f/{slug}` without authentication.

#### Scenario: Published slug renders

- GIVEN a published form with slug S
- WHEN a client requests `GET /f/S`
- THEN the form returns 200

#### Scenario: Non-existent slug 404s

- GIVEN no form has slug X
- WHEN a client requests `GET /f/X`
- THEN a 404 is returned

### Requirement: Non-Published Rejection (RF-35)

The system MUST NOT render the form for non-published states; a generic "not available" view MUST be shown for `draft`, `paused`, and `closed`.

#### Scenario: Published renders form

- GIVEN a published form
- WHEN requested
- THEN the form fields render

#### Scenario: Paused shows not available

- GIVEN a paused form
- WHEN requested
- THEN a generic "not available" view is shown with no fields

#### Scenario: Closed shows not available

- GIVEN a closed form
- WHEN requested
- THEN a generic "not available" view is shown

#### Scenario: Draft shows not available

- GIVEN a draft form
- WHEN requested
- THEN a generic "not available" view is shown

### Requirement: Field Rendering

The system MUST render all fields ordered by `sort_order`, each by its FormFieldType (text, textarea, email, number, radio, checkbox, select, date).

#### Scenario: Each type renders correct input

- GIVEN a form with one field per type
- WHEN rendered
- THEN each type renders its matching input control

#### Scenario: Fields ordered with help text

- GIVEN fields with sort_order and help_text
- WHEN rendered
- THEN fields appear in sort_order and help_text is displayed

#### Scenario: Required indicator and options shown

- GIVEN a required radio/select/checkbox field with options
- WHEN rendered
- THEN a required indicator and the options are shown

### Requirement: Dynamic Validation (RF-31/32)

The system MUST validate submissions server-side with rules per field type: text/textarea→`string`, email→`email`, number→`numeric`, date→`date`, required→`required`, radio/select→`in:{options}`, checkbox→`array` with each value `in:{options}`.

#### Scenario: Valid submission accepted

- GIVEN a published form with valid input
- WHEN submitted
- THEN validation passes

#### Scenario: Invalid email rejected

- GIVEN an email field submitted with "not-an-email"
- WHEN submitted
- THEN an email validation error is returned

#### Scenario: Required missing rejected

- GIVEN a required field left empty
- WHEN submitted
- THEN a required error is returned

#### Scenario: Out-of-options rejected

- GIVEN a select field submitted with a value not in options
- WHEN submitted
- THEN an in-options error is returned

#### Scenario: Checkbox array validated

- GIVEN a checkbox field with multiple selected values
- WHEN submitted
- THEN each value is validated against the option set

### Requirement: Response Persistence (RF-33)

A successful submission MUST persist a Response and its ResponseValues (one per field) in a single transaction.

#### Scenario: Valid submit creates response and values

- GIVEN a valid submission to a published form
- WHEN submitted
- THEN a Response is created with form_id and submitted_at
- AND one ResponseValue per field is created

#### Scenario: Rollback on value failure

- GIVEN a submission where one value fails to persist
- WHEN submitted
- THEN the transaction rolls back and no Response remains

### Requirement: Confirmation (US-63)

After a successful submit, the system MUST show a thank-you confirmation within the same component (no extra route).

#### Scenario: Confirmation shown on success

- GIVEN a successful submission
- WHEN submit completes
- THEN a thank-you confirmation is displayed on the same route

### Requirement: Rate Limiting (RNF-15)

The system MUST rate-limit submissions to 10 per minute per IP per form slug; exceeding the limit MUST return a rate-limit error.

#### Scenario: Tenth submit allowed

- GIVEN 9 prior submits in the current minute from one IP for slug S
- WHEN the 10th submit arrives
- THEN it is allowed

#### Scenario: Eleventh submit rejected

- GIVEN 10 prior submits in the current minute from one IP for slug S
- WHEN the 11th arrives within that minute
- THEN a rate-limit error is returned

#### Scenario: Limit resets after a minute

- GIVEN the limit was reached
- WHEN a minute elapses
- THEN a new submit is allowed

### Requirement: Metadata Capture

Each Response MUST capture metadata (IP, user_agent) in a JSON column.

#### Scenario: IP and user agent stored

- GIVEN a submission from IP I with user agent U
- WHEN it persists
- THEN the Response metadata JSON contains IP=I and user_agent=U

### Requirement: Responsive Public Form Rendering (RNF-40)

The public form MUST render responsively using a mobile-first approach so it is usable on a 375px viewport and improves on larger viewports. See `ux-polish` for the implementation contract (breakpoints, spacing).

#### Scenario: Renders without overflow at 375px

- GIVEN a published form
- WHEN rendered at a 375px wide viewport
- THEN the form does not introduce horizontal overflow
- AND all controls remain reachable without horizontal scrolling

#### Scenario: Layout improves at larger breakpoints

- GIVEN a published form
- WHEN rendered at progressively larger viewports
- THEN spacing and control sizing adjust at the next defined breakpoint

### Requirement: Accessibility Wiring (RNF-41, RNF-42)

The public form MUST expose accessible markup so that required fields, errors, and the form structure are announced correctly by assistive technologies. The full implementation contract lives in `ux-polish`; this requirement declares the behavioral obligation on the public form.

#### Scenario: Required field is announced

- GIVEN a required field
- WHEN rendered
- THEN the input exposes `aria-required="true"`
- AND a screen-reader-only text alternative is present

#### Scenario: Validation error is associated and announced

- GIVEN a validation error is displayed for a field
- WHEN the error message appears
- THEN the input exposes `aria-invalid="true"`
- AND the input references the error message via `aria-describedby`
- AND the error message container is announced to assistive technologies

### Requirement: Submit Loading and Disabled State (UX polish)

The submit control on the public form MUST show a visible loading state and MUST be disabled while a submission is in flight. See `ux-polish` for the implementation contract (loading indicator binding).

#### Scenario: Submit is disabled while in flight

- GIVEN a valid submission is initiated
- WHEN the request is in flight
- THEN the submit control is `disabled`
- AND the user cannot trigger a second submission until the first completes

#### Scenario: Loading indicator is visible while in flight

- GIVEN a submission is in flight
- WHEN the user views the page
- THEN a loading indicator is visible
- AND the indicator is hidden once the request resolves (success or validation error)

### Requirement: Vigencia Check on Render

The public form rendering MUST evaluate the form's validity window at render time. When the form is `published` but the current time is before `opens_at` or after `closes_at`, the public form MUST show the matching distinct message (per `form-validity`) instead of the form fields. The existing generic not-available view MUST be preserved for creator-driven states.

#### Scenario: Before opens_at shows not-yet-open

- GIVEN a published form with `opens_at` in the future
- WHEN a client requests `GET /f/{slug}`
- THEN the not-yet-open distinct message is rendered
- AND form fields are not rendered

#### Scenario: After closes_at shows window-closed

- GIVEN a published form with `closes_at` in the past
- WHEN a client requests `GET /f/{slug}`
- THEN the window-closed distinct message is rendered
- AND form fields are not rendered

#### Scenario: Within window renders form

- GIVEN a published form whose `opens_at` is past and `closes_at` is future
- WHEN a client requests `GET /f/{slug}`
- THEN the form fields are rendered normally

#### Scenario: Paused still shows generic not-available

- GIVEN a paused form
- WHEN a client requests `GET /f/{slug}`
- THEN the generic not-available view is shown (creator-driven state)

### Requirement: Vigencia and Cupo Re-Check on Submit

The public form submission MUST re-evaluate the validity window and the cupo inside the same transaction that persists the response. If the form is no longer within the validity window, the submission MUST be rejected with the matching distinct message. If the cupo has been reached, the submission MUST be rejected with the cupo-reached distinct message. Re-evaluation MUST be guarded by pessimistic locking on the form row to prevent concurrent over-cupo.

#### Scenario: Submit before opens_at is rejected

- GIVEN a published form with `opens_at` in the future
- WHEN a client submits valid responses
- THEN the submission is rejected with the not-yet-open message
- AND no Response or ResponseValue is persisted

#### Scenario: Submit after closes_at is rejected

- GIVEN a published form with `closes_at` in the past
- WHEN a client submits valid responses
- THEN the submission is rejected with the window-closed message
- AND no Response or ResponseValue is persisted

#### Scenario: Submit when cupo is reached is rejected

- GIVEN a published form whose cupo is reached
- WHEN a client submits valid responses
- THEN the submission is rejected with the cupo-reached message
- AND no Response or ResponseValue is persisted

#### Scenario: Concurrent submits do not exceed cupo

- GIVEN a published form with `max_responses = 1` and 0 responses
- WHEN two concurrent submissions arrive
- THEN exactly one submission is accepted
- AND the form's `status` becomes `closed`
- AND the second submission is rejected with the cupo-reached message

### Requirement: Advanced Per-Field Validation Enforcement

The public form MUST enforce per-field advanced validation rules — `min_length`, `max_length`, `min_value`, `max_value`, and `pattern` — in addition to the type-based rules already enforced. See `field-validation` for the storage and rule-construction contract. Each rule MUST be applied only to fields whose type supports that rule family.

#### Scenario: min_length violation rejected

- GIVEN a published text field with `min_length = 3`
- WHEN a submission of one character arrives
- THEN the submission is rejected with a length error

#### Scenario: max_length violation rejected

- GIVEN a published text field with `max_length = 5`
- WHEN a submission of ten characters arrives
- THEN the submission is rejected with a length error

#### Scenario: min_value violation rejected

- GIVEN a published number field with `min_value = 0`
- WHEN a submission of `-1` arrives
- THEN the submission is rejected with a range error

#### Scenario: max_value violation rejected

- GIVEN a published number field with `max_value = 100`
- WHEN a submission of `101` arrives
- THEN the submission is rejected with a range error

#### Scenario: pattern violation rejected

- GIVEN a published email field with `pattern = "^[a-z]+@example\\.com$"`
- WHEN a submission of `User@other.com` arrives
- THEN the submission is rejected with a pattern error

#### Scenario: Valid submission within rules accepted

- GIVEN a published text field with `min_length = 3`, `max_length = 100`, `pattern = "^[a-z]+$"`
- WHEN a submission of `hello` arrives
- THEN the submission is accepted

#### Scenario: No rules means no extra enforcement

- GIVEN a published text field with `validation_rules = null`
- WHEN a submission of any string arrives
- THEN only the existing type-based rule applies
- AND no length or pattern error is returned
