# Form Validity Specification

## Purpose

Combine creator-driven `status`, clock-driven validity window (`opens_at` / `closes_at`), and quota-driven cupo (`max_responses`) to decide if a form is open for submission. Closes PRD §4.3 RF-24/25, §3 US-22/23/64.

## Requirements

### Requirement: Validity Window (RF-24)

The system MUST determine validity state from `opens_at` and `closes_at` (both nullable) versus current time. State MUST be `not_yet_open`, `open`, or `window_closed`. Null dates remove the corresponding constraint.

#### Scenario: No dates or within window → open

- GIVEN null dates or current time between `opens_at` and `closes_at`
- WHEN state is evaluated
- THEN state is `open`

#### Scenario: opens_at future → not yet open

- GIVEN `opens_at` in the future
- WHEN state is evaluated
- THEN state is `not_yet_open`

#### Scenario: closes_at past → window closed

- GIVEN `closes_at` in the past
- WHEN state is evaluated
- THEN state is `window_closed`

### Requirement: Cupo / Response Limit (RF-25)

The system MUST determine if a form reached its response limit. When `max_responses` is null, no limit applies. When set, cupo is reached if count is `>= max_responses`.

#### Scenario: null → no limit

- GIVEN `max_responses = null`
- WHEN cupo is evaluated
- THEN cupo is not reached

#### Scenario: below max → not reached

- GIVEN `max_responses = 50` and 49 responses
- WHEN cupo is evaluated
- THEN cupo is not reached

#### Scenario: at or above max → reached

- GIVEN `max_responses = 50` and 50 or 51 responses
- WHEN cupo is evaluated
- THEN cupo is reached

### Requirement: Open for Submission

The system MUST consider a form open for submission only when ALL hold: `status` is `published`, validity is `open`, and cupo is not reached.

#### Scenario: All met → open

- GIVEN a published, in-window, below-cupo form
- WHEN the check runs
- THEN the form is open

#### Scenario: Any condition unmet → not open

- GIVEN status is not published, OR window is closed, OR cupo is reached
- WHEN the check runs
- THEN the form is not open

### Requirement: Auto-Close on Cupo Reached (US-23)

When a submission causes count to reach `max_responses`, the system MUST transition `status` to `closed` in the same transaction that persisted the response.

#### Scenario: Nth response auto-closes

- GIVEN `max_responses = 50` and 49 responses
- WHEN the 50th submission persists
- THEN `status` becomes `closed`

#### Scenario: Under cupo → stays published

- GIVEN `max_responses = 50` and 10 responses
- WHEN a submission persists
- THEN `status` remains `published`

### Requirement: Race Protection on Cupo

The system MUST use pessimistic locking on the form row during submission so concurrent submissions cannot exceed the cupo. The check MUST occur inside the same transaction that persists the response.

#### Scenario: Concurrent submits when 1 below max

- GIVEN `max_responses = 50` and 49 responses
- WHEN two submissions arrive concurrently
- THEN exactly one is accepted as the 50th
- AND the other is rejected with the cupo-reached message
- AND `status` becomes `closed`

### Requirement: Distinct Rejection Messages (US-64)

The system MUST show distinct messages per rejection reason: `not_yet_open`, `window_closed`, `cupo_reached`. The generic "not available" message MUST remain for creator-driven states (`draft`, `paused`, `closed`).

#### Scenario: not_yet_open → distinct

- GIVEN a published form with `opens_at` in the future
- WHEN rendered
- THEN the not-yet-open message is shown

#### Scenario: window_closed → distinct

- GIVEN a published form with `closes_at` in the past
- WHEN rendered
- THEN the window-closed message is shown

#### Scenario: cupo_reached → distinct

- GIVEN a published form with cupo reached
- WHEN rendered
- THEN the response-limit-reached message is shown

#### Scenario: Creator-paused → generic

- GIVEN a form with `status = paused`
- WHEN rendered
- THEN the generic not-available message is shown
