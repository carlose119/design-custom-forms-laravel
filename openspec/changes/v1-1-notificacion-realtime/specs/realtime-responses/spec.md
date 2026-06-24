# Delta for realtime-responses

## ADDED Requirements

### Requirement: New Response Notification

The system MUST show a transient notification when one or more new
responses are detected on a poll tick while the creator is viewing the
responses table. The notification MUST indicate the number of new
responses since the last refresh. The system MUST NOT show a
notification when no new responses have arrived.

#### Scenario: New response arrives between polls

- GIVEN the creator is on the Form Edit page with the responses tab open
- AND a `lastSeenMaxId` baseline has been recorded
- WHEN a new response is inserted against the form
- AND the next poll tick fires
- THEN the system dispatches a success notification whose title states
  the count of new responses since `lastSeenMaxId`
- AND `lastSeenMaxId` advances to the new maximum response ID

#### Scenario: No new responses between polls

- GIVEN the creator is on the Form Edit page with the responses tab open
- AND `lastSeenMaxId` equals the current maximum response ID
- WHEN the next poll tick fires
- THEN the system MUST NOT dispatch any notification

#### Scenario: Notification auto-dismisses

- GIVEN a notification was dispatched for new responses
- WHEN the configured display window elapses
- THEN the notification disappears without creator action
- AND no state on the RelationManager is required to be persisted

### Requirement: New Response Detection via Max ID

The system MUST detect new responses by comparing the maximum response
ID for the form before and after each poll refresh. The system MUST NOT
treat a count delta as evidence of new responses, because deletes can
mask arrivals. The notification title MUST show the actual number of
newly inserted responses since the baseline (computed with a row count
restricted to ids strictly greater than the baseline, not as the
arithmetic difference between the current and previous max id — that
arithmetic inflates the count when auto-increment gaps exist, e.g. after
rolled-back inserts or prior deletes).

#### Scenario: Max ID increases between polls

- GIVEN `lastSeenMaxId` = N
- WHEN the next poll tick fires
- AND `MAX(id) WHERE form_id = ownerRecord.id` returns a value greater
  than N
- THEN the system counts the rows with `id > N` and treats that count
  as the number of new responses

#### Scenario: Max ID unchanged between polls

- GIVEN `lastSeenMaxId` = N
- WHEN the next poll tick fires
- AND `MAX(id) WHERE form_id = ownerRecord.id` returns N
- THEN the system MUST NOT treat any response as new
- AND no notification is dispatched

#### Scenario: Responses deleted between polls

- GIVEN `lastSeenMaxId` = N
- AND the table currently holds M responses where the maximum ID is N
- WHEN one response with ID N is deleted
- AND the next poll tick fires
- THEN the system MUST NOT report a new response
- AND no notification is dispatched
- AND `lastSeenMaxId` remains N
