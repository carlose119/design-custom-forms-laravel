# Delta for Form Builder

## ADDED Requirements

### Requirement: Per-Form Responses Surface

The Form Resource MUST expose a responses surface to the creator: a related-records surface attached to the Form Edit page MUST render that form's responses, and the Form list table MUST include a response-count column showing how many responses each form has.

#### Scenario: Form Edit page exposes responses surface

- GIVEN a form owned by the authenticated creator
- WHEN the creator opens the Form Edit page
- THEN a responses surface listing the form's responses is rendered

#### Scenario: Form list shows response count

- GIVEN a form with N responses
- WHEN the Form list is rendered
- THEN the row shows the count N for that form
