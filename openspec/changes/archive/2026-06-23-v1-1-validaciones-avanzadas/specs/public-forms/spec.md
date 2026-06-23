# Delta for Public Forms

## ADDED Requirements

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
