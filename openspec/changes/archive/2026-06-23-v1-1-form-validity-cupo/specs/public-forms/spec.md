# Delta for Public Forms

## ADDED Requirements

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
