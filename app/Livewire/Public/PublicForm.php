<?php

namespace App\Livewire\Public;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Mail\NewResponseMail;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormTranslation;
use App\Models\FormFieldTranslation;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Services\WebhookDispatcher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Public, unauthenticated Livewire page that renders a published Form and
 * collects a Response. Implements the Fase 2 / public-forms spec:
 * - 404 on missing slug (mount), "not available" on non-published status.
 * - Dynamic per-type validation, checkbox arrays validated per-value.
 * - Rate-limited submissions: 10 per minute per IP per slug.
 * - Transactional Response + ResponseValue persistence.
 * - In-component thank-you confirmation.
 */
#[Layout('layouts.public')]
class PublicForm extends Component
{
    use WithFileUploads;
    /**
     * The slug from the URL, kept for the rate-limit key.
     */
    public string $slug = '';

    /**
     * The form bound during mount; null when the slug is unknown.
     */
    public ?Form $form = null;

    /**
     * Submitted form data, keyed by `field_{id}`.
     *
     * @var array<string, mixed>
     */
    public array $data = [];

    /**
     * Toggled true after a successful submission to show the thank-you view.
     */
    public bool $submitted = false;

    /**
     * Vigencia/cupo availability reason for a published form. `null` when
     * the form is currently open; one of `not_yet_open`, `window_closed`,
     * `cupo_reached` otherwise. The non-published creator states use the
     * legacy `notAvailable` flag and are NOT routed through this property.
     */
    public ?string $availabilityState = null;

    /**
     * Per-field visibility state driven by conditional_rules. Keys are
     * field IDs (as strings), values are booleans indicating visibility.
     *
     * @var array<string, bool>
     */
    public array $fieldVisibility = [];

    /**
     * Whether the user has already submitted a response to this form (single_response).
     */
    public bool $hasSubmitted = false;

    /**
     * Brand settings for the public form view.
     */
    public ?string $brandPrimaryColor = null;
    public ?string $brandBackgroundColor = null;
    public ?string $brandLogoUrl = null;

    /**
     * Current locale for translations (V4 — multi-language).
     * Set via query param, session, or Accept-Language header.
     */
    public string $locale = 'es';

    /**
     * Bind the form by slug. Throws a ModelNotFoundException when the slug
     * does not exist; the route layer translates that to a404. For a
     * published form, compute the vigencia/cupo reason so the view can
     * branch on the distinct reason and the submit() handler can re-check.
     */
    public function mount(string $slug, ?string $locale = null): void
    {
        $this->slug = $slug;
        $this->form = Form::where('slug', $slug)->firstOrFail();
        $this->brandPrimaryColor = $this->form->brand_primary_color;
        $this->brandBackgroundColor = $this->form->brand_background_color;
        $this->brandLogoUrl = $this->form->brand_logo_url;

        // V4 — Detect locale: explicit param > browser header > default 'es'
        $this->locale = $locale
            ?? $this->detectBrowserLocale()
            ?? 'es';

        $this->refreshAvailabilityState();
        $this->initFieldVisibility();
        $this->initCheckboxDefaults();
        $this->checkSingleResponse();
    }

    /**
     * Detect the preferred locale from the browser's Accept-Language header.
     * Returns the first matching supported locale or null if none match.
     */
    private function detectBrowserLocale(): ?string
    {
        $supported = ['es', 'en', 'pt'];
        $acceptLanguage = request()->header('Accept-Language', '');

        if (empty($acceptLanguage)) {
            return null;
        }

        // Parse Accept-Language header: "en-US,en;q=0.9,es;q=0.8"
        $languages = explode(',', $acceptLanguage);
        foreach ($languages as $lang) {
            $code = strtolower(trim(explode(';', $lang)[0]));
            // Extract base language (e.g., 'en' from 'en-us')
            $base = explode('-', $code)[0];
            if (in_array($base, $supported, true)) {
                return $base;
            }
        }

        return null;
    }

    /**
     * Get the resolved translation for the current locale.
     * Returns the translated title, or falls back to the default title.
     */
    public function getTranslatedTitleAttribute(): string
    {
        if ($this->form === null) {
            return '';
        }

        if ($this->locale === 'es') {
            return $this->form->title;
        }

        $translation = $this->form->translations()
            ->where('locale', $this->locale)
            ->first();

        return $translation?->title ?? $this->form->title;
    }

    /**
     * Get the resolved translation for the current locale.
     * Returns the translated description, or falls back to the default.
     */
    public function getTranslatedDescriptionAttribute(): ?string
    {
        if ($this->form === null) {
            return null;
        }

        if ($this->locale === 'es') {
            return $this->form->description;
        }

        $translation = $this->form->translations()
            ->where('locale', $this->locale)
            ->first();

        return $translation?->description ?? $this->form->description;
    }

    /**
     * Get the translated label for a specific field.
     */
    public function getTranslatedLabel(FormField $field): string
    {
        if ($this->locale === 'es') {
            return $field->label;
        }

        $translation = $field->translations()
            ->where('locale', $this->locale)
            ->first();

        return $translation?->label ?? $field->label;
    }

    /**
     * Get the translated help text for a specific field.
     */
    public function getTranslatedHelpText(FormField $field): ?string
    {
        if ($this->locale === 'es') {
            return $field->help_text;
        }

        $translation = $field->translations()
            ->where('locale', $this->locale)
            ->first();

        return $translation?->help_text ?? $field->help_text;
    }

    /**
     * Get the list of available locales for this form (default 'es' + any translations).
     *
     * @return array<string, string>
     */
    public function getAvailableLocales(): array
    {
        $locales = ['es' => 'ES'];

        $localeNames = [
            'en' => 'EN',
            'pt' => 'PT',
        ];

        if ($this->form !== null) {
            $translationLocales = $this->form->translations()
                ->pluck('locale')
                ->toArray();

            foreach ($translationLocales as $loc) {
                $locales[$loc] = $localeNames[$loc] ?? strtoupper($loc);
            }
        }

        return $locales;
    }

    /**
     * Switch the form's locale (V4 — multi-language).
     * Called from the language switcher buttons.
     */
    public function switchLocale(string $locale): void
    {
        $available = array_keys($this->getAvailableLocales());
        if (in_array($locale, $available, true)) {
            $this->locale = $locale;
        }
    }

    /**
     * Compute the vigencia/cupo reason from the bound form. `null` means
     * the form is open for submission. Re-evaluated on every render via
     * `render()` so it tracks the live state (e.g., auto-close after the
     * Nth response that arrives on a sibling request).
     */
    public function refreshAvailabilityState(): void
    {
        if ($this->form === null || $this->form->status !== FormStatus::Published) {
            $this->availabilityState = null;

            return;
        }

        $validity = $this->form->validityState();

        if ($validity === 'not_yet_open') {
            $this->availabilityState = 'not_yet_open';

            return;
        }

        if ($validity === 'window_closed') {
            $this->availabilityState = 'window_closed';

            return;
        }

        $this->availabilityState = $this->form->hasReachedCupo() ? 'cupo_reached' : null;
    }

    /**
     * Build the validation rules dynamically from the form's fields. The keys
     * use Livewire's nested-property convention (`data.field_{id}`) so the
     * component's public `$data` array is validated as a whole.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        if ($this->form === null) {
            return [];
        }

        $rules = [];

        foreach ($this->form->fields as $field) {
            $key = "data.field_{$field->id}";
            $rules[$key] = $this->rulesFor($field);
        }

        return $rules;
    }

    /**
     * Persist the response transactionally, rate-limit by IP and slug, and
     * flip the component into confirmation mode. The persistence path is
     * guarded by a row-level lock on the form so two concurrent submits
     * cannot both pass the cupo check and exceed the limit (RF-25 / V1.1).
     */
    public function submit(): void
    {
        // Defence-in-depth: never persist a response for a form that is not
        // currently published, even if a stale client reaches submit().
        if ($this->form === null || $this->form->status !== FormStatus::Published) {
            throw ValidationException::withMessages([
                'form' => __('This form is not currently accepting responses.'),
            ]);
        }

        $this->validate();

        // Single response check: if the form has single_response enabled,
        // check for a cookie indicating the user has already submitted.
        if ($this->form->single_response) {
            $cookieName = "form_response_{$this->form->id}";
            if (request()->cookies->has($cookieName)) {
                throw ValidationException::withMessages([
                    'form' => __('Ya has enviado una respuesta para este formulario'),
                ]);
            }
        }

        $key = "public-form:{$this->slug}:".request()->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages([
                'rate_limit' => __('Too many submissions. Please wait a minute before trying again.'),
            ]);
        }

        RateLimiter::hit($key, 60);

        DB::transaction(function (): void {
            // Pessimistic lock on the form row: while this transaction
            // holds the lock, concurrent submits targeting the same form
            // block at the SELECT until the lock is released, so the
            // cupo re-check below sees a consistent response count.
            $form = Form::lockForUpdate()->find($this->form->id);

            if (! $form->isOpenForSubmission()) {
                throw ValidationException::withMessages([
                    'form' => self::messageFor($form),
                ]);
            }

            $response = Response::create([
                'form_id' => $form->id,
                'submitted_at' => now(),
                'metadata' => [
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ],
            ]);

            foreach ($form->fields as $field) {
                $key = "field_{$field->id}";
                $value = $this->data[$key] ?? null;

                // Handle file uploads: store the file and save the path
                if ($field->type === FormFieldType::File && $value !== null) {
                    $file = $value;
                    $path = $file->store("uploads/forms/{$form->id}/{$field->id}", 'local');
                    $value = $path;
                }

                // The ResponseValue model mutator JSON-encodes arrays
                // (checkbox selections) and stores strings verbatim.
                ResponseValue::create([
                    'response_id' => $response->id,
                    'form_field_id' => $field->id,
                    'value' => $value,
                ]);
            }

            // If this submission filled the cupo, transition the form to
            // `closed` in the same transaction so sibling submits that
            // were blocked on the lock see a closed form.
            $form->refresh();
            if ($form->max_responses !== null
                && $form->responses()->count() >= $form->max_responses) {
                $form->close();
            }
        });

        // Set cookie for single_response forms to track submission
        if ($this->form->single_response) {
            Cookie::queue("form_response_{$this->form->id}", '1', 60 * 24 * 30); // 30 days
        }

        // Email notification: fire-and-forget after persist. Failure MUST
        // NOT prevent the response from being saved.
        if ($this->form->notify_on_response) {
            try {
                $emailKey = "email-notification:{$this->form->id}";
                RateLimiter::attempt($emailKey, 1, function (): void {
                    Mail::to($this->form->user->email)
                        ->send(new NewResponseMail($this->form->responses()->latest()->first()));
                }, 30);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Webhook notification: fire-and-forget after persist. Failure MUST
        // NOT prevent the response from being saved (V3).
        try {
            $dispatcher = app(WebhookDispatcher::class);
            $dispatcher->dispatch(
                $this->form,
                $this->form->responses()->latest()->first()
            );
        } catch (\Throwable $e) {
            report($e);
        }

        $this->submitted = true;
    }

    /**
     * Map a form's current state to the user-facing rejection message
     * shown for the distinct reasons. Uses the custom closure_message
     * when set, falling back to default messages.
     */
    private static function messageFor(Form $form): string
    {
        if ($form->closure_message) {
            return $form->closure_message;
        }

        if ($form->validityState() === 'not_yet_open') {
            return __('This form is not yet open.');
        }

        if ($form->validityState() === 'window_closed') {
            return __('This form is closed.');
        }

        if ($form->hasReachedCupo()) {
            return __('This form has reached its response limit.');
        }

        return __('This form is not currently accepting responses.');
    }

    /**
     * Build the rules for a single field, combining the required-or-nullable
     * prefix with the field's type base rule and every applicable overlay
     * from `validation_rules` (delegated to {@see FormField::getValidationRules()}).
     *
     * The checkbox type keeps its per-value closure: that constraint is not
     * expressible through the model method, which would otherwise need to
     * accept a closure dependency and lose its pure-function shape.
     *
     * @return array<int, mixed>
     */
    private function rulesFor($field): array
    {
        $prefix = $field->is_required ? 'required' : 'nullable';

        $rules = [$prefix, ...$field->getValidationRules()];

        if ($field->type === FormFieldType::Checkbox) {
            $optionKeys = array_keys($field->options ?? []);

            // Each selected value must be a known option key. This is added
            // AFTER the model method's base (`array`) and overlay rules so it
            // runs in the same order the original inline implementation did.
            $rules[] = function (string $attribute, mixed $value, \Closure $fail) use ($optionKeys): void {
                if (! is_array($value)) {
                    return;
                }
                foreach ($value as $v) {
                    if (! in_array($v, $optionKeys, true)) {
                        $fail('The selected option is invalid.');
                    }
                }
            };
        }

        return $rules;
    }

    /**
     * Initialize all fields as visible.
     */
    public function initFieldVisibility(): void
    {
        $this->fieldVisibility = [];

        if ($this->form === null) {
            return;
        }

        foreach ($this->form->fields as $field) {
            $this->fieldVisibility[(string) $field->id] = true;
        }
    }

    /**
     * Initialize checkbox fields as empty arrays so Livewire treats
     * wire:model bindings as array from the first render.
     */
    private function initCheckboxDefaults(): void
    {
        if ($this->form === null) {
            return;
        }

        foreach ($this->form->fields as $field) {
            $key = "field_{$field->id}";
            if ($field->type === FormFieldType::Checkbox && ! isset($this->data[$key])) {
                $this->data[$key] = [];
            }
        }
    }

    /**
     * Check if the user has already submitted a response for this form (single_response).
     */
    public function checkSingleResponse(): void
    {
        if ($this->form === null || ! $this->form->single_response) {
            $this->hasSubmitted = false;
            return;
        }

        $cookieName = "form_response_{$this->form->id}";
        $this->hasSubmitted = request()->cookies->has($cookieName);
    }

    /**
     * Evaluate conditional_rules for every field that has them enabled.
     *
     * For each field with enabled conditional_rules, the field is shown or
     * hidden based on the action ("show" / "hide") and whether ALL rules
     * match the current data. All rules within a field are AND-combined.
     *
     * Supported operators: equals, not_equals, contains.
     */
    public function evaluateConditions(): void
    {
        if ($this->form === null) {
            return;
        }

        foreach ($this->form->fields as $field) {
            $rules = $field->conditional_rules;

            if (! is_array($rules) || empty($rules['enabled'])) {
                $this->fieldVisibility[(string) $field->id] = true;

                continue;
            }

            $action = $rules['action'] ?? 'show';
            $fieldRules = $rules['rules'] ?? [];
            $allMatch = true;

            foreach ($fieldRules as $rule) {
                $sourceFieldId = $rule['field_id'] ?? null;
                $operator = $rule['operator'] ?? 'equals';
                $expectedValue = $rule['value'] ?? '';

                if ($sourceFieldId === null) {
                    $allMatch = false;
                    break;
                }

                $sourceKey = "field_{$sourceFieldId}";
                $actualValue = $this->data[$sourceKey] ?? '';

                $match = match ($operator) {
                    'equals' => (string) $actualValue === (string) $expectedValue,
                    'not_equals' => (string) $actualValue !== (string) $expectedValue,
                    'contains' => str_contains((string) $actualValue, (string) $expectedValue),
                    default => false,
                };

                if (! $match) {
                    $allMatch = false;
                    break;
                }
            }

            // "show" action: visible when all rules match.
            // "hide" action: visible when NO rules match.
            if ($action === 'hide') {
                $this->fieldVisibility[(string) $field->id] = ! $allMatch;
            } else {
                $this->fieldVisibility[(string) $field->id] = $allMatch;
            }
        }
    }

    /**
     * Render the form, the not-available view, or the thank-you view based
     * on the form's status and whether the user just submitted. The
     * availability state is refreshed on every render so it reflects
     * auto-closes triggered by sibling requests.
     */
    public function render(): mixed
    {
        $this->refreshAvailabilityState();
        $this->evaluateConditions();

        // Compute translations inline to ensure locale changes are reflected
        $translatedTitle = $this->form?->title ?? '';
        $translatedDescription = $this->form?->description;
        $translatedFieldLabels = [];
        $translatedFieldHelpTexts = [];

        if ($this->form && $this->locale !== 'es') {
            $formTranslation = $this->form->translations()
                ->where('locale', $this->locale)
                ->first();
            if ($formTranslation) {
                $translatedTitle = $formTranslation->title;
                $translatedDescription = $formTranslation->description;
            }

            foreach ($this->form->fields as $field) {
                $fieldTranslation = $field->translations()
                    ->where('locale', $this->locale)
                    ->first();
                if ($fieldTranslation) {
                    $translatedFieldLabels[$field->id] = $fieldTranslation->label;
                    $translatedFieldHelpTexts[$field->id] = $fieldTranslation->help_text;
                }
            }
        }

        return view('livewire.public.public-form', [
            'preview' => false,
            'notAvailable' => $this->form !== null
                && $this->form->status !== FormStatus::Published,
            'availabilityState' => $this->availabilityState,
            'hasSubmitted' => $this->hasSubmitted,
            'brandPrimaryColor' => $this->brandPrimaryColor,
            'brandBackgroundColor' => $this->brandBackgroundColor,
            'brandLogoUrl' => $this->brandLogoUrl,
            'locale' => $this->locale,
            'translatedTitle' => $translatedTitle,
            'translatedDescription' => $translatedDescription,
            'translatedFieldLabels' => $translatedFieldLabels,
            'translatedFieldHelpTexts' => $translatedFieldHelpTexts,
            'availableLocales' => $this->getAvailableLocales(),
        ]);
    }
}
