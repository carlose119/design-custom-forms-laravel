# FormFlow

Dynamic form builder SaaS built with Laravel. Create, publish, and collect responses from custom forms with a powerful admin panel, public form renderer, embed support, REST API, webhooks, multi-language, versioning, and analytics.

---

## Table of Contents

- [Features](#features)
- [Tech Stack](#tech-stack)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment Configuration](#environment-configuration)
- [Database Setup](#database-setup)
- [Running the Application](#running-the-application)
- [Admin Panel](#admin-panel)
- [Form Lifecycle](#form-lifecycle)
- [Field Types](#field-types)
- [Public Form](#public-form)
- [Embedding Forms](#embedding-forms)
- [REST API (v1)](#rest-api-v1)
- [Webhooks](#webhooks)
- [Multi-Language Support](#multi-language-support)
- [Versioning](#versioning)
- [Analytics](#analytics)
- [Branding](#branding)
- [Testing](#testing)
- [Project Structure](#project-structure)

---

## Features

- **Dynamic Form Builder** — 9 field types with drag-and-drop ordering via Filament admin panel
- **Form Lifecycle** — Draft → Published → Paused → Closed state machine with reversible transitions
- **Public Form Renderer** — Responsive Livewire-based form with real-time validation and conditional logic
- **Embed Support** — iframe embed code for external websites with visual parity to public forms
- **Preview Mode** — Authenticated preview before publishing
- **REST API v1** — Token-authenticated API for listing forms, reading responses, and submitting responses programmatically
- **Webhooks** — HTTP POST notifications on `response.submitted` events for external integrations
- **Multi-Language** — Form and field translations (Spanish, English, Portuguese) with browser locale detection
- **Version History** — Automatic version snapshots on every form create/update with full rollback data
- **Analytics Dashboard** — Daily response timeline, per-field breakdowns, hourly distribution, and summary cards
- **File Uploads** — Configurable MIME type restrictions and file size limits per field
- **Conditional Logic** — Show/hide fields based on other field values (equals, not_equals, contains operators)
- **Validation Rules** — Per-field min/max length, regex patterns, numeric ranges
- **Form Availability** — Open/close dates and response count limits with automatic closure
- **Single Response** — Cookie-based one-submission-per-user restriction
- **Email Notifications** — Optional email to the form creator on each new response
- **Response Export** — Excel (.xlsx) and CSV export with date range filtering
- **QR Code** — Auto-generated QR code for mobile-friendly form sharing
- **Social Login** — Google and Microsoft OAuth via Laravel Socialite
- **Custom Branding** — Per-form primary color, background color, and logo URL
- **Closure Message** — Custom message shown when a form is closed or unavailable

---

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel 13.16 |
| Admin Panel | Filament v5.6.7 |
| Frontend | Livewire v4.3.1, Alpine.js, Tailwind CSS |
| Database | MySQL 8.0 |
| Authentication | Laravel Sanctum (API tokens), session (admin) |
| Social Auth | Laravel Socialite (Google, Microsoft) |
| Testing | Pest v4.7 |
| Exports | Laravel Excel (Maatwebsite) |
| QR Codes | Custom `QrCodeGenerator` service |
| Charts | Chart.js (analytics dashboard) |

---

## Requirements

- PHP 8.2+
- MySQL 8.0+
- Composer
- Node.js & npm (for Vite asset compilation)
- Storage link (`php artisan storage:link` for file uploads)

---

## Installation

```bash
# 1. Clone the repository
git clone <repository-url>
cd design-custom-forms-laravel

# 2. Install PHP dependencies
composer install

# 3. Install JavaScript dependencies
npm install

# 4. Copy environment file
cp .env.example .env

# 5. Generate application key
php artisan key:generate

# 6. Configure database in .env (see Environment Configuration)

# 7. Run migrations
php artisan migrate

# 8. Create storage symlink (required for file uploads)
php artisan storage:link

# 9. Build frontend assets
npm run build

# 10. Create an admin user
php artisan make:filament-user
```

---

## Environment Configuration

Key variables in `.env`:

```env
# Application
APP_NAME=FormFlow
APP_URL=http://localhost

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=formflow
DB_USERNAME=root
DB_PASSWORD=

# Mail (for response notifications)
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=2525

# Google OAuth (optional)
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"

# Microsoft OAuth (optional)
MICROSOFT_CLIENT_ID=
MICROSOFT_CLIENT_SECRET=
MICROSOFT_REDIRECT_URI="${APP_URL}/auth/microsoft/callback"
```

---

## Database Setup

Run all migrations to create the required tables:

```bash
php artisan migrate
```

### Tables Created

| Table | Purpose |
|-------|---------|
| `users` | Admin users (creators) |
| `forms` | Form definitions with status, settings, and branding |
| `form_fields` | Individual fields belonging to each form |
| `responses` | Submitted form responses with metadata (IP, user agent) |
| `response_values` | Individual field values for each response |
| `form_translations` | Form-level translations (title, description per locale) |
| `form_field_translations` | Field-level translations (label, help text per locale) |
| `form_versions` | Automatic version snapshots of form state |
| `webhooks` | Webhook configurations per form |
| `socialite_providers` | OAuth provider links for social login |
| `personal_access_tokens` | Sanctum API tokens |
| `cache`, `jobs` | Laravel infrastructure tables |

---

## Running the Application

```bash
# Start the development server
php artisan serve

# In a separate terminal, watch for asset changes
npm run dev
```

Access the application at `http://localhost:8000`.

---

## Admin Panel

Access the admin panel at `/admin`. Login with the credentials created during installation.

### Admin Features

- **Dashboard** — Overview of forms and response counts
- **Create Form** — Build forms with the field builder repeater
- **Edit Form** — Modify fields, settings, and configure options
- **Responses** — View and manage submitted responses per form
- **Webhooks** — Configure HTTP POST endpoints for form events
- **Version History** — Browse automatic version snapshots
- **Analytics** — Response timeline, field breakdowns, hourly distribution

### Header Actions (Edit Form)

| Action | Description |
|--------|-------------|
| **Preview** | Opens the form preview in a new tab |
| **Publish** | Makes the form live and accepting responses |
| **Pause** | Temporarily stops response collection |
| **Close** | Closes the form (re-openable) |
| **More** (dropdown): | |
| → Share via Email | Send form link via email |
| → Get Embed Code | Copy iframe embed code |
| → QR Code | Download scannable QR code |
| → API Token | Generate a Sanctum personal access token |
| → Export to Excel | Download responses as .xlsx |
| → Export to CSV | Download responses as .csv |

---

## Form Lifecycle

Forms follow a state machine:

```
Draft ──→ Published ──→ Paused
              ↑    ↓
              └──→ Closed
```

- **Draft** — Form is being built, not accessible publicly
- **Published** — Form is live at `/f/{slug}` and accepting responses
- **Paused** — Form is visible but not accepting responses
- **Closed** — Form is closed (can be re-published)

### Availability Rules

A published form accepts responses only when ALL conditions are met:

1. Status is `published`
2. Current date is within the `opens_at` / `closes_at` window (if set)
3. Response count hasn't reached `max_responses` (if set)

When the response limit is reached, the form auto-closes in the same transaction.

---

## Field Types

| Type | Options | Validation Overlays |
|------|---------|-------------------|
| **Text** | — | `min_length`, `max_length`, `pattern` (regex) |
| **Textarea** | — | `min_length`, `max_length`, `pattern` (regex) |
| **Email** | — | `min_length`, `max_length`, `pattern` (regex) |
| **Number** | — | `min_value`, `max_value` |
| **Radio** | Key-value pairs | — |
| **Checkbox** | Key-value pairs | — |
| **Select** | Key-value pairs | — |
| **Date** | — | — |
| **File** | — | `allowed_mimes` (MIME types), `max_file_size` (KB) |

### Conditional Logic

Fields can have conditional visibility rules:

- **Action**: Show or Hide the field
- **Source field**: Which field to evaluate
- **Operator**: `equals`, `not_equals`, or `contains`
- **Value**: Expected value to match

All rules within a field are AND-combined. Rules across fields are evaluated independently.

---

## Public Form

Forms are accessible at `/f/{slug}` where `{slug}` is the auto-generated 20-character identifier.

### Features

- Responsive design with Tailwind CSS
- Real-time Livewire validation
- File upload support
- Conditional field visibility
- Locale detection (browser `Accept-Language` header)
- Rate limiting (10 submissions per minute per IP)
- Single-response cookie restriction
- Custom branding (colors, logo)
- Closure message when form is unavailable

### Locale Switching

Users can switch language via the query parameter:

```
/f/{slug}?locale=en
/f/{slug}?locale=pt
```

Supported locales: Spanish (`es`, default), English (`en`), Portuguese (`pt`).

---

## Embedding Forms

Embed forms on external websites using an iframe:

```html
<iframe src="https://your-domain.com/embed/{slug}" width="100%" height="600" frameborder="0"></iframe>
```

Or use the direct URL: `https://your-domain.com/embed/{slug}`

The embed route renders the same form with visual parity to the public form, in a standalone HTML layout suitable for iframe embedding.

---

## REST API v1

All API routes are under `/api/v1` and require a Sanctum personal access token.

### Authentication

Generate a token from the admin panel (Edit Form → More → API Token), then include it in requests:

```bash
curl -H "Authorization: Bearer YOUR_TOKEN" \
     https://your-domain.com/api/v1/forms
```

### Endpoints

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/api/v1/forms` | List all forms owned by the authenticated user |
| `GET` | `/api/v1/forms/{id}/responses` | Paginated list of responses (50 per page) |
| `GET` | `/api/v1/forms/{id}/responses/{responseId}` | Single response with all field values |
| `POST` | `/api/v1/forms/{id}/responses` | Submit a new response |

### Submit Response Example

```bash
curl -X POST https://your-domain.com/api/v1/forms/1/responses \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "field_1": "John Doe",
    "field_2": "john@example.com",
    "field_3": ["option_a", "option_c"]
  }'
```

Field keys use the format `field_{id}` where `{id}` is the numeric field ID.

### API Response Format

```json
{
  "data": {
    "id": 1,
    "form_id": 1,
    "submitted_at": "2026-06-28T12:00:00.000000Z",
    "metadata": {
      "ip": "127.0.0.1",
      "source": "api"
    },
    "values": [
      {
        "field_id": 1,
        "field_key": "full-name",
        "field_label": "Full Name",
        "value": "John Doe"
      }
    ]
  }
}
```

---

## Webhooks

Configure webhooks per form from the admin panel (Edit Form → Webhooks tab).

### Webhook Payload

When a response is submitted, active webhooks receive an HTTP POST:

```json
{
  "event": "response.submitted",
  "form": {
    "id": 1,
    "title": "Customer Feedback",
    "slug": "abc123..."
  },
  "response": {
    "id": 42,
    "submitted_at": "2026-06-28T12:00:00.000000Z",
    "data": [
      {
        "field_id": 1,
        "field_key": "full-name",
        "field_label": "Full Name",
        "value": "John Doe"
      }
    ]
  }
}
```

### Webhook Configuration

| Field | Description |
|-------|-------------|
| **URL** | HTTP endpoint to receive the POST |
| **Secret** | Shared secret for HMAC signature verification |
| **Events** | Array of events (currently: `response.submitted`) |
| **Active** | Toggle to enable/disable the webhook |

Webhook failures are logged but never prevent the response from being saved.

---

## Multi-Language Support

Forms support translations for field labels, help text, titles, and descriptions.

### Supported Locales

- `es` — Spanish (default)
- `en` — English
- `pt` — Portuguese

### How It Works

1. **Admin**: Add translations in the "Translations" section of the form editor
2. **Public form**: Locale is detected from the browser's `Accept-Language` header, or overridden via `?locale=en`
3. **Field translations**: Each field can have per-locale label and help text overrides
4. **Fallback**: If no translation exists for a locale, the default (Spanish) content is shown

---

## Versioning

Every form create and update automatically creates a version snapshot.

### Version Snapshot Contents

- Form title, description, status
- All field definitions (type, label, options, validation rules, conditional rules, etc.)
- Form settings (notify, single_response, closure_message, availability dates, branding)
- Version number (auto-incremented)
- Change summary (optional)
- Created by (user ID)

### Accessing Versions

Versions are visible in the admin panel under the "Version History" tab on the Edit Form page.

---

## Analytics

The analytics dashboard (accessible from the Edit Form page) provides:

### Summary Cards

- Total responses
- Average responses per day
- Peak response hour
- Unique field values

### Charts

- **Daily Response Timeline** — Bar chart of responses over the last 30 days
- **Per-Field Breakdown** — Choice fields (radio, checkbox, select) show value distribution
- **Hourly Distribution** — Responses grouped by hour of day

All analytics data is computed by `FormAnalyticsService` and is read-only.

---

## Branding

Customize the appearance of individual forms:

| Setting | Description |
|---------|-------------|
| **Primary Color** | Accent color for buttons and links (hex value) |
| **Background Color** | Page background color (hex value) |
| **Logo URL** | URL of the logo displayed at the top of the form |

Branding settings are applied to both the public form and the embed view.

---

## Testing

```bash
# Run the full test suite
php artisan test

# Run with coverage
php artisan test --coverage

# Run a specific test file
php artisan test --filter=FormTest

# Run with Pest directly
./vendor/bin/pest
```

### Test Structure

Tests are organized under `tests/Feature/`:

- **Filament/** — Admin panel, form builder, responses, webhooks, embed, file upload, analytics
- **Public/** — Public form rendering, submission, validation, conditional logic
- **API/** — REST API endpoints, authentication, authorization
- **Unit/** — Model tests, enum tests, helper functions

---

## Project Structure

```
app/
├── Enums/                    # FormFieldType, FormStatus
├── Filament/
│   ├── Pages/                # Dashboard, Custom Login
│   └── Resources/
│       └── FormResource.php  # Main admin CRUD resource
│           ├── Pages/        # Create, Edit, List, Analytics
│           └── RelationManagers/  # Responses, Webhooks, VersionHistory
├── Http/
│   ├── Controllers/
│   │   ├── Api/V1/           # REST API controllers
│   │   ├── EmbedController.php
│   │   ├── PreviewController.php
│   │   └── SocialiteController.php
│   └── Resources/            # API resource transformers
├── Livewire/
│   └── Public/
│       ├── PublicForm.php    # Public form component
│       └── EmbedForm.php     # Embed form component
├── Mail/                     # NewResponseMail notification
├── Models/                   # Form, FormField, Response, ResponseValue, etc.
├── Policies/                 # FormPolicy (per-creator isolation)
├── Providers/                # Filament admin panel provider
├── Services/
│   ├── FormAnalyticsService.php
│   ├── QrCodeGenerator.php
│   └── WebhookDispatcher.php
└── Support/
    └── ResponseValueFormatter.php

database/migrations/          # 20 migration files
resources/views/
├── filament/                 # Admin panel custom views (analytics, QR code)
├── layouts/                  # public.blade.php
├── livewire/                 # public-form.blade.php, embed-show.blade.php
├── preview/                  # show.blade.php (standalone preview)
└── public/                   # home.blade.php (landing page)

routes/
├── web.php                   # Public routes (/, /f/{slug}, /embed/{slug}, /admin/forms/{id}/preview)
└── api.php                   # REST API routes (/api/v1/*)

tests/                        # 51 test files, Pest syntax
```

---

## License

This project is proprietary software. All rights reserved.
