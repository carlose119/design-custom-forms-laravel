# Delta for App Skeleton

## MODIFIED Requirements

### Requirement: Placeholder Dashboard

The system MUST show authenticated creators a "My Forms" view on panel landing that lists the creator's managed forms via the Form Resource. When the creator has no forms, the Form Resource empty state MUST be shown. A standalone placeholder widget MUST NOT be rendered once the Form Resource exists.

(Previously: a placeholder "My Forms" empty-state widget/page was shown to authenticated creators with no managed forms.)

#### Scenario: Verified creator sees the Form Resource list

- GIVEN a verified creator logged into the panel with one or more forms
- WHEN they land on the panel dashboard
- THEN the Form Resource list of managed forms is shown

#### Scenario: Empty state shown when creator has no forms

- GIVEN a verified creator with zero forms
- WHEN they land on the panel dashboard
- THEN the Form Resource empty state is shown, not a placeholder widget

#### Scenario: Unauthenticated dashboard access redirected

- GIVEN an unauthenticated visitor
- WHEN they request the panel dashboard
- THEN they are redirected to the login page
