# Archive Report: V2 Advanced Features

**Change**: v2-advanced-features
**Date**: 2026-06-24
**Archived**: 2026-06-26
**Mode**: openspec (retroactive — implemented directly, no SDD pipeline)

## Summary

V2 delivered five user-story-driven features that extended the forms builder beyond basic creation and response collection. All changes were implemented directly via conventional commits (no SDD proposal/spec/design cycle).

## Commits

| Commit | Description |
|--------|-------------|
| `6321578` | feat(v2): add conditional field logic (US-17) |
| `8a4c833` | feat(v2): add CSV export option (US-52) |
| `16b2ebb` | feat(v2): add single response per respondent (US-24) |
| `7782e8d` | feat(v2): add form branding (US-18) |
| `66265b0` | feat(v2): add social login with Google/Microsoft (US-05) |

## Files Changed (30 files, +2284 / -11)

### New Files
- `app/Exports/ResponseCsvExport.php` — CSV export implementation
- `app/Filament/Pages/Auth/CustomLogin.php` — Social login page
- `app/Http/Controllers/SocialiteController.php` — OAuth callback handler
- `app/Models/SocialiteProvider.php` — OAuth provider model
- `database/migrations/2026_06_24_000001_add_conditional_rules_to_form_fields_table.php`
- `database/migrations/2026_06_24_000002_add_single_response_to_forms_table.php`
- `database/migrations/2026_06_24_000003_add_branding_to_forms_table.php`
- `database/migrations/2026_06_24_212314_create_socialite_providers_table.php`
- `resources/views/filament/auth/social-login-buttons.blade.php`
- `tests/Feature/Auth/SocialLoginTest.php` (191 lines)
- `tests/Feature/Filament/ConditionalLogicTest.php` (375 lines)
- `tests/Feature/Filament/CsvExportTest.php` (201 lines)
- `tests/Feature/Filament/FormBrandingTest.php` (157 lines)
- `tests/Feature/Filament/SingleResponseTest.php` (141 lines)

### Modified Files
- `app/Exports/ResponseExport.php` — Refactored to support CSV format
- `app/Filament/Resources/FormResource.php` — Added conditional logic + branding UI
- `app/Filament/Resources/FormResource/Pages/EditForm.php`
- `app/Livewire/Public/PublicForm.php` — Conditional field rendering + single-response logic
- `app/Models/Form.php` — Added branding fields + single-response flag
- `app/Models/FormField.php` — Added conditional_rules JSON column
- `app/Models/User.php` — Socialite relationship
- `app/Providers/Filament/AdminPanelProvider.php` — Custom login provider
- `config/services.php` — Google/Microsoft OAuth config
- `database/factories/FormFieldFactory.php`
- `resources/views/livewire/public/public-form.blade.php` — Conditional field visibility
- `routes/web.php` — Socialite routes
- `.env.example` — OAuth env vars

## Features Implemented

### Conditional Field Logic (US-17)
- Fields can define show/hide rules based on other field values
- Rules stored as JSON in `form_fields.conditional_rules`
- Public form Livewire component evaluates rules on each input change

### CSV Export (US-52)
- New `ResponseCsvExport` class alongside existing Excel export
- FormResource exposes download action for CSV format

### Single Response Per Respondent (US-24)
- Toggle on Form model: `allow_multiple_responses`
- Public form checks existing response by session/fingerprint before allowing submission

### Form Branding (US-18)
- Custom logo URL + primary color on Form model
- Public form renders branding in header area

### Social Login (US-05)
- Google + Microsoft OAuth via Laravel Socialite
- `socialite_providers` table tracks linked accounts
- Custom Filament login page with social buttons
- Full test coverage for callback flows

## Test Coverage
- **1,165 new test lines** across 5 test files
- Tests cover: conditional logic evaluation, CSV export generation, single-response enforcement, branding rendering, OAuth callback + error paths

## Key Decisions
1. **Conditional rules as JSON** — Flexible schema avoids migration churn for rule types
2. **CSV as separate export class** — Keeps Excel and CSV concerns isolated
3. **Socialite for OAuth** — Standard Laravel package; avoids custom OAuth implementation

## Delta Specs (Implemented Requirements)

No SDD delta specs exist — these were implemented directly. The following requirements are now live:

- **Conditional Fields**: Form fields MAY define show/hide conditions based on other field values
- **CSV Export**: Creators SHALL be able to download responses as CSV
- **Single Response**: Forms MAY restrict to one response per respondent (identified by session)
- **Form Branding**: Forms MAY include custom logo and primary color
- **Social Login**: Users SHALL be able to authenticate via Google or Microsoft OAuth

## Verification
- 552 tests passing, 1846 assertions (project-wide as of V4 completion)
- All V2 test files pass individually
