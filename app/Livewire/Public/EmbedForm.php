<?php

namespace App\Livewire\Public;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Mail\NewResponseMail;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Services\WebhookDispatcher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Embeddable, unauthenticated Livewire page that renders a published Form
 * in a minimal layout suitable for iframe embedding on external sites.
 * Uses the same brand colors, translations, and conditional logic as
 * PublicForm with full visual parity.
 */
class EmbedForm extends Component
{
    use WithFileUploads;

    public string $slug = '';

    public ?Form $form = null;

    /**
     * @var array<string, mixed>
     */
    public array $data = [];

    public bool $submitted = false;

    public ?string $availabilityState = null;

    /**
     * @var array<string, bool>
     */
    public array $fieldVisibility = [];

    public ?string $brandPrimaryColor = null;
    public ?string $brandBackgroundColor = null;
    public ?string $brandLogoUrl = null;

    /**
     * Not-available state for non-published forms.
     */
    public bool $notAvailable = false;

    /**
     * Whether the user has already submitted a response (single_response).
     */
    public bool $hasSubmitted = false;

    /**
     * Current locale for translations (V4 — multi-language).
     */
    public string $locale = 'es';

    public function mount(string $slug, ?string $locale = null): void
    {
        $this->slug = $slug;
        $this->form = Form::where('slug', $slug)->firstOrFail();
        $this->notAvailable = $this->form->status !== FormStatus::Published;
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
     */
    private function detectBrowserLocale(): ?string
    {
        $supported = ['es', 'en', 'pt'];
        $acceptLanguage = request()->header('Accept-Language', '');

        if (empty($acceptLanguage)) {
            return null;
        }

        $languages = explode(',', $acceptLanguage);
        foreach ($languages as $lang) {
            $code = strtolower(trim(explode(';', $lang)[0]));
            $base = explode('-', $code)[0];
            if (in_array($base, $supported, true)) {
                return $base;
            }
        }

        return null;
    }

    /**
     * Get the list of available locales for this form.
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
     */
    public function switchLocale(string $locale): void
    {
        $available = array_keys($this->getAvailableLocales());
        if (in_array($locale, $available, true)) {
            $this->locale = $locale;
        }
    }

    /**
     * Check if the user has already submitted a response for this form.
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

            if ($action === 'hide') {
                $this->fieldVisibility[(string) $field->id] = ! $allMatch;
            } else {
                $this->fieldVisibility[(string) $field->id] = $allMatch;
            }
        }
    }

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
     * Build the rules for a single field, matching PublicForm behaviour.
     *
     * @return array<int, mixed>
     */
    private function rulesFor($field): array
    {
        $prefix = $field->is_required ? 'required' : 'nullable';

        $rules = [$prefix, ...$field->getValidationRules()];

        if ($field->type === FormFieldType::Checkbox) {
            $optionKeys = array_keys($field->options ?? []);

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

    public function submit(): void
    {
        if ($this->form === null || $this->form->status !== FormStatus::Published) {
            throw ValidationException::withMessages([
                'form' => __('This form is not currently accepting responses.'),
            ]);
        }

        $this->validate();

        // Single response check
        if ($this->form->single_response) {
            $cookieName = "form_response_{$this->form->id}";
            if (request()->cookies->has($cookieName)) {
                throw ValidationException::withMessages([
                    'form' => __('Ya has enviado una respuesta para este formulario'),
                ]);
            }
        }

        $key = "embed-form:{$this->slug}:".request()->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages([
                'rate_limit' => __('Too many submissions. Please wait a minute before trying again.'),
            ]);
        }

        RateLimiter::hit($key, 60);

        DB::transaction(function (): void {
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

                if ($field->type === FormFieldType::File && $value !== null) {
                    $file = $value;
                    $path = $file->store("uploads/forms/{$form->id}/{$field->id}", 'local');
                    $value = $path;
                }

                ResponseValue::create([
                    'response_id' => $response->id,
                    'form_field_id' => $field->id,
                    'value' => $value,
                ]);
            }

            $form->refresh();
            if ($form->max_responses !== null
                && $form->responses()->count() >= $form->max_responses) {
                $form->close();
            }
        });

        if ($this->form->single_response) {
            Cookie::queue("form_response_{$this->form->id}", '1', 60 * 24 * 30);
        }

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
            'notAvailable' => $this->notAvailable,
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
