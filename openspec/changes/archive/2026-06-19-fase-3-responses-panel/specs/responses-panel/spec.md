# Responses Panel Specification

## Purpose

Per-form response viewer: paginated table on the Form Edit page, per-response detail modal, and response-count column on the Form list. Maps PRD US-40, US-42, RF-40..43.

## Requirements

### Requirement: Responses Table on Form Edit

The system MUST show a paginated table of responses on the Form Edit page. Each row MUST display a sequential identifier (`#`) and the submission timestamp.

#### Scenario: Form with responses

- GIVEN a form owned by the creator with N > 0 responses
- WHEN the Edit page is rendered
- THEN a paginated table of those responses is shown
- AND each row shows the number and submission timestamp

#### Scenario: Form with no responses

- GIVEN a form with zero responses
- WHEN the Edit page is rendered
- THEN the table is shown in an empty state

#### Scenario: Pagination at 25 per page

- GIVEN a form with more than 25 responses
- WHEN the table is rendered
- THEN results paginate at 25 entries per page

### Requirement: Default Sort by Submission Time

The responses table MUST default to ordering by submission time descending.

#### Scenario: Most-recent-first on load

- GIVEN responses at multiple timestamps
- WHEN the table loads
- THEN responses appear from most recent to oldest

### Requirement: Response Detail Modal

Selecting a row MUST open a modal showing all values for that response, ordered by field display order. Each value MUST show its field's label.

#### Scenario: Modal renders field values with labels

- GIVEN a response with M values across the form's fields
- WHEN the creator opens the detail
- THEN a modal renders M label-value pairs in field order

### Requirement: Per-Type Value Formatting

The modal MUST render each value per field type. Checkbox MUST be comma-separated. Single-value types (text, textarea, email, number, date, radio, select) MUST be plain text. Radio/select SHOULD render the option label when present.

#### Scenario: Checkbox comma-separated

- GIVEN a checkbox field with multiple options selected
- WHEN the modal renders
- THEN the value is a comma-separated list

#### Scenario: Text shown as-is

- GIVEN a text field with value "hello"
- WHEN the modal renders
- THEN "hello" is displayed as plain text

#### Scenario: Date shown as a date

- GIVEN a date field with a date value
- WHEN the modal renders
- THEN the value is displayed in human-readable date form

#### Scenario: Radio/select shows option label

- GIVEN a radio/select field with options and a stored key
- WHEN the modal renders
- THEN the corresponding option label is shown

### Requirement: Metadata in Modal Footer

The modal MUST display the response's metadata (IP and user_agent) in the footer.

#### Scenario: Footer shows IP and user_agent

- GIVEN a response with metadata `{ip: I, user_agent: U}`
- WHEN the modal renders
- THEN the footer shows IP=I and user_agent=U

### Requirement: Response Count on Form List

The Form list MUST display a response-count column per row.

#### Scenario: Form with 5 responses

- GIVEN a form with 5 responses
- WHEN the form list is rendered
- THEN the row shows 5 in the count column

#### Scenario: Form with 0 responses

- GIVEN a form with 0 responses
- WHEN the form list is rendered
- THEN the row shows 0 in the count column

### Requirement: Cross-Creator Isolation (Cascade)

A creator MUST only see responses for their own forms. The responses surface MUST NOT render data from another creator's form.

#### Scenario: Creator sees own form responses

- GIVEN creator A owns form F
- WHEN A opens F's Edit page
- THEN only F's responses are visible

#### Scenario: Other creator's form inaccessible

- GIVEN creators A and B each own a form
- WHEN A attempts to access B's form
- THEN access is denied and B's responses are not visible
