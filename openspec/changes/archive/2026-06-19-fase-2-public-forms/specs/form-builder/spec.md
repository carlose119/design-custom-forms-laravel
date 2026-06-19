# Delta for Form Builder

## MODIFIED Requirements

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
