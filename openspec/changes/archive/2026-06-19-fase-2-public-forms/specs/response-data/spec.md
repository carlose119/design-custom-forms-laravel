# Response Data Specification

## Purpose

Normalized persistence of form responses: a `Response` per submission and one `ResponseValue` per field (PRD §7), with cascade delete and metadata capture. Sets up the columnar shape used by Fase 4 export.

## Requirements

### Requirement: Response Model

The system MUST persist responses belonging to a form (Form hasMany Response; Response belongsTo Form). Each response has `form_id`, `submitted_at`, and `metadata` (JSON).

#### Scenario: Response persisted with metadata

- GIVEN a submitted response to form F
- WHEN it persists
- THEN it stores form_id=F, a submitted_at timestamp, and a metadata JSON value

### Requirement: ResponseValue Model

The system MUST persist one response value per field (ResponseValue belongsTo Response and belongsTo FormField). Each value has `response_id`, `form_field_id`, and `value` (text).

#### Scenario: Value linked to response and field

- GIVEN a persisted response R for a field Fd
- WHEN a value is stored
- THEN it references response_id=R and form_field_id=Fd with the submitted value

### Requirement: Cascade Delete

Deleting a Form MUST cascade-delete its Responses, and deleting a Response MUST cascade-delete its ResponseValues via FK cascade.

#### Scenario: Delete form cascades responses and values

- GIVEN form F with responses and values, and form G with its own
- WHEN F is deleted
- THEN F's responses and values are removed and G's data remains intact

#### Scenario: Delete response cascades values

- GIVEN a response with values
- WHEN the response is deleted
- THEN its values are removed and other responses are unaffected

### Requirement: Checkbox Value Serialization

For checkbox fields, the value MUST be stored as a JSON array string in the `value` text column.

#### Scenario: Checkbox stored as JSON array

- GIVEN a checkbox field with options A and B selected
- WHEN the value persists
- THEN `value` holds a JSON array string `["A","B"]`
- AND it round-trips to the same array on read

### Requirement: Metadata Schema

The `metadata` JSON column MAY store IP and user_agent for each response.

#### Scenario: Metadata persists IP and user agent

- GIVEN a submission with IP I and user agent U
- WHEN the response persists
- THEN metadata contains IP=I and user_agent=U as JSON
