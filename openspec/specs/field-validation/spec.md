# Field Validation Specification

## Purpose

Per-field validation rules (string length, numeric range, regex pattern) stored on each form field, exposed via a single model contract, and consumed by the public form on submit. Cross-referenced by `form-builder` (admin UI) and `public-forms` (enforcement).

## Requirements

### Requirement: Per-Field Validation Rules Column

The system MUST store validation rules on each form field in a nullable JSON column. Fields without rules MUST persist with the column null and MUST impose no extra validation beyond their type-based rules.

#### Scenario: Field with rules persists the rules

- GIVEN a form field is saved with `validation_rules = {"min_length": 3, "max_length": 100}`
- WHEN the field is reloaded
- THEN the column value is preserved as the same object

#### Scenario: Field without rules is null

- GIVEN a form field is saved with no rules
- WHEN the field is reloaded
- THEN the column value is null
- AND no extra rules are applied

### Requirement: Rule Families per Field Type

The system MUST apply rule families based on field type: `text`, `textarea`, `email` accept `min_length`, `max_length`, `pattern`; `number` accepts `min_value`, `max_value`; `date`, `radio`, `checkbox`, `select` accept none in V1.1.

#### Scenario: Text field with min_length enforced

- GIVEN a text field with `min_length = 3`
- WHEN a submission of two characters arrives
- THEN submission is rejected

#### Scenario: Number field with min_value enforced

- GIVEN a number field with `min_value = 0`
- WHEN a submission of -1 arrives
- THEN submission is rejected

#### Scenario: Select field ignores numeric keys

- GIVEN a select field with `validation_rules = {"min_value": 0}`
- WHEN a submission arrives
- THEN the inapplicable key is ignored and no extra rules apply

### Requirement: Composite Validation Rule Contract

The system MUST expose a single contract that returns the full per-field rule set: the type's base rule plus every applicable overlay key from `validation_rules`, plus the required/nullable prefix.

#### Scenario: Required text with length and pattern

- GIVEN a required text field with `min_length=3`, `max_length=100`, `pattern="^[a-z]+$"`
- WHEN the contract is read
- THEN it returns the required prefix followed by `string`, `min:3`, `max:100`, and a regex wrapping the pattern

#### Scenario: Optional email with pattern

- GIVEN an optional email field with `pattern="^[a-z]+@example\\.com$"`
- WHEN the contract is read
- THEN it returns the nullable prefix followed by `email` and the wrapped regex

#### Scenario: Required number with range

- GIVEN a required number field with `min_value=0`, `max_value=100`
- WHEN the contract is read
- THEN it returns the required prefix followed by `numeric`, `min:0`, `max:100`

### Requirement: Pattern Enforcement at Submit

The system MUST validate each submission value against the field's stored pattern. The pattern MUST be stored as a raw regex string (no delimiters) and wrapped with delimiters at rule-construction time.

#### Scenario: Matching text accepted

- GIVEN a text field with `pattern = "^[a-z]+$"`
- WHEN a submission of `abc` arrives
- THEN submission is accepted

#### Scenario: Non-matching text rejected

- GIVEN a text field with `pattern = "^[a-z]+$"`
- WHEN a submission of `ABC` arrives
- THEN submission is rejected

### Requirement: Pattern Compile Check on Save

The system MUST reject a creator-entered pattern that does not compile as a valid regex before the form is saved. The error MUST identify the pattern input.

#### Scenario: Valid regex accepted

- GIVEN a creator enters `pattern = "^[a-z]+$"` on a text field
- WHEN the form is saved
- THEN the value is persisted

#### Scenario: Invalid regex rejected

- GIVEN a creator enters `pattern = "["` on a text field
- WHEN the form is saved
- THEN the save is rejected with an error on the pattern input

### Requirement: Pattern Length Cap (DoS Mitigation)

The system MUST reject any pattern input longer than 255 characters. The cap protects against catastrophic regex backtracking and PCRE resource exhaustion.

#### Scenario: 255-character pattern accepted

- GIVEN a creator enters a 255-character pattern
- WHEN the form is saved
- THEN the value is persisted

#### Scenario: 256-character pattern rejected

- GIVEN a creator enters a 256-character pattern
- WHEN the form is saved
- THEN the save is rejected with an error on the pattern input

### Requirement: Stale Overlay Key Handling

The system MUST ignore any `validation_rules` key that does not apply to the field's current type at submit time. Stale keys MUST NOT cause validation failures or runtime errors.

#### Scenario: Stale length key on number field ignored

- GIVEN a field whose type was changed from `text` to `number` while a stale `min_length` remains in JSON
- WHEN a submission arrives
- THEN `min_length` is ignored
- AND `min_value` (if set) is enforced

#### Scenario: Stale value key on text field ignored

- GIVEN a text field with a stale `min_value` key in JSON
- WHEN a submission arrives
- THEN `min_value` is ignored
- AND type-based rules apply normally
