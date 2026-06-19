<?php

namespace App\Livewire\Public;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Models\Form;
use App\Models\Response;
use App\Models\ResponseValue;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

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
     * Bind the form by slug. Throws a ModelNotFoundException when the slug
     * does not exist; the route layer translates that to a 404.
     */
    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->form = Form::where('slug', $slug)->firstOrFail();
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
     * flip the component into confirmation mode.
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

        $key = "public-form:{$this->slug}:".request()->ip();

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages([
                'rate_limit' => __('Too many submissions. Please wait a minute before trying again.'),
            ]);
        }

        RateLimiter::hit($key, 60);

        DB::transaction(function (): void {
            $response = Response::create([
                'form_id' => $this->form->id,
                'submitted_at' => now(),
                'metadata' => [
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ],
            ]);

            foreach ($this->form->fields as $field) {
                $key = "field_{$field->id}";
                $value = $this->data[$key] ?? null;

                // The ResponseValue model mutator JSON-encodes arrays
                // (checkbox selections) and stores strings verbatim.
                ResponseValue::create([
                    'response_id' => $response->id,
                    'form_field_id' => $field->id,
                    'value' => $value,
                ]);
            }
        });

        $this->submitted = true;
    }

    /**
     * Build the rules for a single field, combining the type-specific base
     * rule with the required-or-nullable prefix.
     *
     * @return array<int, mixed>
     */
    private function rulesFor($field): array
    {
        $options = $field->options ?? [];
        $optionKeys = array_keys($options);

        $base = match ($field->type) {
            FormFieldType::Text, FormFieldType::Textarea => ['string'],
            FormFieldType::Email => ['email'],
            FormFieldType::Number => ['numeric'],
            FormFieldType::Date => ['date'],
            FormFieldType::Radio, FormFieldType::Select => [
                Rule::in($optionKeys),
            ],
            FormFieldType::Checkbox => [
                'array',
                // Each selected value must be a known option key.
                function (string $attribute, mixed $value, \Closure $fail) use ($optionKeys): void {
                    if (! is_array($value)) {
                        return;
                    }
                    foreach ($value as $v) {
                        if (! in_array($v, $optionKeys, true)) {
                            $fail('The selected option is invalid.');
                        }
                    }
                },
            ],
            default => ['string'],
        };

        $prefix = $field->is_required ? 'required' : 'nullable';

        // The first rule in the chain is the required/nullable modifier; the
        // rest are the type-specific rules.
        return array_merge([$prefix], $base);
    }

    /**
     * Render the form, the not-available view, or the thank-you view based
     * on the form's status and whether the user just submitted.
     */
    public function render(): mixed
    {
        return view('livewire.public.public-form', [
            'notAvailable' => $this->form !== null
                && $this->form->status !== FormStatus::Published,
        ]);
    }
}
