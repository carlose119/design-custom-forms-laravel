# Delta for Form Builder

## ADDED Requirements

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
