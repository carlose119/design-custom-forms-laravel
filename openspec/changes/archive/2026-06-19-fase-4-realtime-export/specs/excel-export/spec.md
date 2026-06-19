# Excel Export Specification

## Purpose

One-click `.xlsx` download of every response for a form, with one column
per form field plus submission metadata. Maps PRD US-50, RF-60..62,
RNF-03/RNF-21/RNF-61.

## Requirements

### Requirement: Export Action Surface

The system MUST provide an export action in the responses table header
on the Form Edit page AND in the Form Edit page header. The action MUST
be authorized by the same ability that gates viewing the form.

#### Scenario: Owner exports from responses header

- GIVEN a creator who owns form F
- WHEN the creator clicks the export action in the responses table header
- THEN a `.xlsx` download of form F's responses starts

#### Scenario: Owner exports from Form Edit header

- GIVEN a creator who owns form F
- WHEN the creator clicks the export action in the Form Edit page header
- THEN a `.xlsx` download of form F's responses starts

#### Scenario: Non-owner cannot export

- GIVEN creator A does not own form F
- WHEN creator A views either surface
- THEN the action is denied or hidden
- AND no download is produced

### Requirement: Export Structure

The `.xlsx` MUST contain, in order: sequential row number, submission
timestamp, IP, user agent, then one column per form field in field
display order. Each field column header MUST equal the field label. Cell
values MUST be formatted per field type (multi-value selections as a
comma-separated list; single-value types as plain text).

#### Scenario: Headers match form fields in display order

- GIVEN a form with fields F1, F2, F3 in display order
- WHEN the export is generated
- THEN the header row is `#`, `Submitted at`, `IP`, `User agent`, then
  F1's label, F2's label, F3's label — in that order

#### Scenario: Values match stored response data

- GIVEN a response with stored values across the form's fields
- WHEN the export is generated
- THEN each row's cell values match the stored values in column order

#### Scenario: Multi-value cell is comma-separated

- GIVEN a multi-value field with two options selected
- WHEN the export is generated
- THEN that cell contains one comma-separated string of the two labels

#### Scenario: Metadata columns present

- GIVEN a response with submission timestamp, IP, and user agent
- WHEN the export is generated
- THEN those values appear in the second, third, and fourth columns

### Requirement: Export Scope Covers All Responses

The export MUST include every response of the form. No date filter is
applied in this phase.

#### Scenario: All responses included

- GIVEN a form with N responses across multiple dates
- WHEN the export is generated
- THEN the file contains exactly N data rows plus the header row

### Requirement: Download Filename Convention

The downloaded file MUST be named using the form's slug and the current
date in `Y-m-d` format, with `.xlsx` extension.

#### Scenario: Filename follows convention

- GIVEN a form with slug `customer-feedback`
- WHEN the export is triggered on 2026-06-19
- THEN the browser receives
  `form-customer-feedback-responses-2026-06-19.xlsx`

### Requirement: Synchronous Download

The export MUST be a synchronous download. The system MUST NOT enqueue a
background job for the export in this phase.

#### Scenario: Click triggers immediate download

- GIVEN the creator clicks the export action
- WHEN the action runs
- THEN the response is a file download
- AND no queue worker is required
- AND the browser shows the download without further user action
