# Delta for Public Forms

## ADDED Requirements

### Requirement: Responsive Public Form Rendering (RNF-40)

The public form MUST render responsively using a mobile-first approach so it is usable on a 375px viewport and improves on larger viewports. See `ux-polish` for the implementation contract (breakpoints, spacing).

#### Scenario: Renders without overflow at 375px

- GIVEN a published form
- WHEN rendered at a 375px wide viewport
- THEN the form does not introduce horizontal overflow
- AND all controls remain reachable without horizontal scrolling

#### Scenario: Layout improves at larger breakpoints

- GIVEN a published form
- WHEN rendered at progressively larger viewports
- THEN spacing and control sizing adjust at the next defined breakpoint

### Requirement: Accessibility Wiring (RNF-41, RNF-42)

The public form MUST expose accessible markup so that required fields, errors, and the form structure are announced correctly by assistive technologies. The full implementation contract lives in `ux-polish`; this requirement declares the behavioral obligation on the public form.

#### Scenario: Required field is announced

- GIVEN a required field
- WHEN rendered
- THEN the input exposes `aria-required="true"`
- AND a screen-reader-only text alternative is present

#### Scenario: Validation error is associated and announced

- GIVEN a validation error is displayed for a field
- WHEN the error message appears
- THEN the input exposes `aria-invalid="true"`
- AND the input references the error message via `aria-describedby`
- AND the error message container is announced to assistive technologies

### Requirement: Submit Loading and Disabled State (UX polish)

The submit control on the public form MUST show a visible loading state and MUST be disabled while a submission is in flight. See `ux-polish` for the implementation contract (loading indicator binding).

#### Scenario: Submit is disabled while in flight

- GIVEN a valid submission is initiated
- WHEN the request is in flight
- THEN the submit control is `disabled`
- AND the user cannot trigger a second submission until the first completes

#### Scenario: Loading indicator is visible while in flight

- GIVEN a submission is in flight
- WHEN the user views the page
- THEN a loading indicator is visible
- AND the indicator is hidden once the request resolves (success or validation error)
