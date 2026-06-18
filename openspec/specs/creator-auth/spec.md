# Creator Auth Specification

## Purpose

Creator registration, email verification, login, and session via Filament native auth plus a public registration route; panel access requires a verified email.

## Requirements

### Requirement: Public Registration

The system MUST allow visitors to self-register as creators via a public route (name, email, password). Duplicate emails, weak passwords, and missing fields MUST be rejected with validation errors.

#### Scenario: Successful registration

- GIVEN a visitor with unique email and valid password
- WHEN they submit the form
- THEN a creator account is created

#### Scenario: Duplicate email rejected

- GIVEN a visitor using a registered email
- WHEN they submit the form
- THEN registration is rejected with an email validation error

#### Scenario: Weak password or missing fields rejected

- GIVEN a visitor with a short password or missing fields
- WHEN they submit the form
- THEN validation errors are returned

### Requirement: Email Verification

The system MUST send a verification email on registration. The creator model MUST implement `MustVerifyEmail`. Panel login SHALL be blocked until verified via the `verified` middleware.

#### Scenario: Verification email sent on registration

- GIVEN a newly registered creator
- WHEN registration completes
- THEN a verification email with a signed link is sent

#### Scenario: Verified creator can log in to panel

- GIVEN a verified creator
- WHEN they log in
- THEN they reach the panel

#### Scenario: Unverified creator redirected to verification notice

- GIVEN a logged-in unverified creator
- WHEN they hit a protected panel route
- THEN they are redirected to the notice

#### Scenario: Resend verification link

- GIVEN an unverified creator on the notice
- WHEN they request a resend
- THEN a fresh verification email is sent

### Requirement: Login

The system MUST provide a login route (Filament native auth) accepting email and password. Repeated failures MUST be rate-limited.

#### Scenario: Successful login for verified user

- GIVEN a verified creator with correct credentials
- WHEN they submit the login form
- THEN a session starts and they reach the panel

#### Scenario: Login rejected for unverified user

- GIVEN an unverified creator with correct credentials
- WHEN they submit the login form
- THEN panel access is blocked pending verification

#### Scenario: Login rejected for wrong password

- GIVEN a creator with an incorrect password
- WHEN they submit the login form
- THEN login is rejected with a credentials error

#### Scenario: Rate limiting after repeated failures

- GIVEN repeated failures
- WHEN the failure threshold is exceeded
- THEN further attempts are throttled

### Requirement: Session

The system MUST establish an authenticated session on successful login. Logout MUST invalidate it. Protected panel routes MUST redirect unauthenticated users to login.

#### Scenario: Session established on login

- GIVEN a successful verified login
- WHEN the session is created
- THEN later panel requests are authenticated

#### Scenario: Logout ends session

- GIVEN an authenticated creator
- WHEN they log out
- THEN the session ends; re-login is required

#### Scenario: Unauthenticated access redirected to login

- GIVEN an unauthenticated visitor
- WHEN they request a protected panel route
- THEN they are redirected to login

### Requirement: Password Storage

Passwords MUST be stored hashed (bcrypt or argon2id via the Laravel Hash facade). Plaintext storage is prohibited.

#### Scenario: Password is not stored in plaintext

- GIVEN a creator has registered with a password
- WHEN the stored credential is inspected
- THEN it is a hashed value, not plaintext

### Requirement: Data Isolation (Forward-Looking Scaffold)

Each creator MUST only access their own data, scoped by `user_id`. Full enforcement arrives in Fase 1; this is a placeholder now.

#### Scenario: Creator cannot access another creator's resources (placeholder)

- GIVEN authenticated creators A and B
- WHEN creator A accesses B's resource
- THEN access is denied (placeholder for Fase 1 enforcement)
