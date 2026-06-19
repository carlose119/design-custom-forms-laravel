# Realtime Responses Specification

## Purpose

Live auto-refresh of the responses table on the Form Edit page so the creator
sees new submissions arrive without manual reload. Maps PRD US-41, RF-50, RF-51,
and RNF-04.

## Requirements

### Requirement: Auto-Refresh Interval

The system MUST auto-refresh the responses table every 10 seconds while the
creator's browser tab is visible. The auto-refresh MUST NOT issue requests
while the tab is hidden (background tab).

#### Scenario: Table refreshes while tab is visible

- GIVEN the creator is on the Form Edit page with the responses tab open
- AND a new response is submitted by an external user
- WHEN 10 seconds elapse with the tab in the foreground
- THEN the table re-renders and the new response row appears
- AND no manual page reload is required

#### Scenario: No polling while tab is hidden

- GIVEN the creator is on the Form Edit page
- WHEN the browser tab loses visibility (background tab or minimized)
- THEN the system MUST NOT issue auto-refresh requests for the responses table
- AND when the tab regains visibility, the next refresh occurs on schedule

#### Scenario: No degradation of browser responsiveness

- GIVEN the creator leaves the Form Edit page open for an extended session
- WHEN auto-refresh is active
- THEN the creator's browser remains responsive (no perceptible slowdown)

### Requirement: Poll Scope Is Limited to Responses Table

The auto-refresh behavior MUST apply only to the responses table on the
Form Edit page. Other pages and other tables MUST NOT auto-refresh on a
recurring timer.

#### Scenario: Poll active on responses table

- GIVEN the creator is viewing the responses tab on the Form Edit page
- WHEN 10 seconds elapse with the tab visible
- THEN the responses table re-queries and re-renders

#### Scenario: Poll not active on other pages

- GIVEN the creator navigates to the Form list, a field editor, or any
  page other than the responses table
- WHEN the creator remains on that page
- THEN no recurring refresh request is issued for that page
- AND only the responses table exhibits the auto-refresh behavior

#### Scenario: Poll stops on navigation away

- GIVEN auto-refresh is running on the responses table
- WHEN the creator navigates to a different page
- THEN the recurring refresh stops and no further requests are made
