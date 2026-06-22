# E2E Flows Specification

## Purpose

Defines the end-to-end test contract for the critical user journeys of the Dynamic Forms Builder. These tests are the regression net for PRD §9 (Fase 5) and RNF-53 (minimum coverage on critical flows). They chain together the isolated per-surface tests into a single assertion of the complete user journey.

## Requirements

### Requirement: Critical Flow E2E Test

The system MUST pass an end-to-end test that exercises the full critical flow: register → verify email → login → create form → add fields → publish → visit `/f/{slug}` → fill and submit → see response in admin → export.

#### Scenario: Full critical flow completes

- GIVEN a clean application state
- WHEN the end-to-end test runs the chained flow
- THEN a creator can register
- AND the verification notification is asserted
- AND the creator can log in
- AND the creator can create a form with one field of each supported type
- AND the creator can publish the form
- AND `GET /f/{slug}` returns 200 with all 8 field types rendered
- AND a public submission persists a response
- AND the creator sees the response in the admin response list
- AND the export action produces a non-empty `.xlsx` payload

### Requirement: Field-Type Render Coverage (8/8)

The system MUST pass a test asserting that every `FormFieldType` (8 in total) renders the correct input control in the public form.

#### Scenario: Text field renders input type=text

- GIVEN a published form with a `text` field
- WHEN the public form is rendered
- THEN the field renders an `<input>` with `type="text"`

#### Scenario: Email field renders input type=email

- GIVEN a published form with an `email` field
- WHEN the public form is rendered
- THEN the field renders an `<input>` with `type="email"`

#### Scenario: Number field renders input type=number

- GIVEN a published form with a `number` field
- WHEN the public form is rendered
- THEN the field renders an `<input>` with `type="number"`

#### Scenario: Date field renders input type=date

- GIVEN a published form with a `date` field
- WHEN the public form is rendered
- THEN the field renders an `<input>` with `type="date"`

#### Scenario: Textarea field renders textarea

- GIVEN a published form with a `textarea` field
- WHEN the public form is rendered
- THEN the field renders a `<textarea>` element

#### Scenario: Radio field renders radio inputs

- GIVEN a published form with a `radio` field with N options
- WHEN the public form is rendered
- THEN the field renders N `<input type="radio">` controls grouped by `name`

#### Scenario: Checkbox field renders checkbox inputs

- GIVEN a published form with a `checkbox` field with N options
- WHEN the public form is rendered
- THEN the field renders N `<input type="checkbox">` controls grouped by `name`

#### Scenario: Select field renders select element

- GIVEN a published form with a `select` field with N options
- WHEN the public form is rendered
- THEN the field renders a `<select>` element containing N `<option>` children
