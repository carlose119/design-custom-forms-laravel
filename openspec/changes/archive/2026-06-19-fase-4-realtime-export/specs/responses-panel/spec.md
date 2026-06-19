# Delta for Responses Panel

## ADDED Requirements

### Requirement: Responses Table Auto-Refreshes While Visible

The responses table on the Form Edit page MUST auto-refresh on a
recurring interval while the creator's browser tab is visible, and
MUST NOT auto-refresh while the tab is hidden. See the
`realtime-responses` capability for the interval and scope contract.

#### Scenario: New response appears without manual reload

- GIVEN the creator is viewing the responses table on the Form Edit page
- AND a new response is submitted by an external user
- WHEN the next auto-refresh tick fires with the tab visible
- THEN the new response row is visible in the table
- AND no manual reload was performed

#### Scenario: No auto-refresh while tab hidden

- GIVEN the creator's browser tab is in the background
- WHEN time passes and new responses are submitted
- THEN no auto-refresh request is issued from this surface

### Requirement: Export Action on Responses Table

An export action MUST be available in the responses table header. The
action MUST be governed by the same authorization as viewing the form,
and MUST produce a `.xlsx` download of all the form's responses. See
the `excel-export` capability for the full structure, filename, and
scope contract.

#### Scenario: Owner exports from responses table header

- GIVEN a creator who owns the form whose responses are displayed
- WHEN the creator clicks the export action in the responses table header
- THEN a `.xlsx` download is initiated
- AND the file contents conform to the `excel-export` capability

#### Scenario: Non-owner cannot export from this surface

- GIVEN a creator who does not own the displayed form's responses
- WHEN that creator views the responses table
- THEN the export action is denied or hidden
- AND no download is produced

#### Scenario: Export surface coexists with the existing detail modal

- GIVEN the responses table is rendered
- WHEN the creator views the table
- THEN the existing per-row detail modal remains available
- AND the export action appears in the table header without replacing
  the existing row actions
