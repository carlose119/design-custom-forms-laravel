# Delta for Responses Panel

## ADDED Requirements

### Requirement: Delete Individual Response

The system MUST allow the form's creator to delete an individual response from the responses table on the Form Edit page. Deleting a response MUST remove the response row and all of its `ResponseValue` rows.

#### Scenario: Owner deletes a response

- GIVEN a creator who owns a form with at least one response
- WHEN the creator triggers the row delete action and confirms
- THEN the response row is removed from the table
- AND all `ResponseValue` rows belonging to that response are removed

#### Scenario: Deleted response no longer appears in the table

- GIVEN a response has just been deleted by the owner
- WHEN the responses table is rendered (initial load or next auto-refresh tick)
- THEN the deleted response is not present in the table
- AND its values are not present in the database

### Requirement: Delete Authorization for Responses

A creator MUST only delete responses that belong to their own forms. The delete action MUST be denied or hidden for any other authenticated user, and the underlying `delete` authorization MUST reject non-owners.

#### Scenario: Owner is allowed to delete a response

- GIVEN a creator who owns the form that owns the response
- WHEN the `ResponsePolicy@delete` check is evaluated for that creator and response
- THEN the check returns `true`
- AND the row delete action is rendered on the responses table

#### Scenario: Non-owner is denied

- GIVEN creator A and creator B each own a different form with responses
- WHEN the `ResponsePolicy@delete` check is evaluated for creator A against creator B's response
- THEN the check returns `false`
- AND the row delete action is not rendered (or is denied) for creator A on B's response surface
