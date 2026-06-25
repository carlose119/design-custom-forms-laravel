<?php

namespace App\Livewire\Public;

use App\Enums\FormStatus;
use App\Models\Form;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Embeddable, unauthenticated Livewire page that renders a published Form
 * in a minimal layout suitable for iframe embedding on external sites.
 * Uses the same brand colors and conditional logic as PublicForm but
 * strips all page chrome (nav, footer, branding).
 */
#[Layout('layouts.embed')]
class EmbedForm extends Component
{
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

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->form = Form::where('slug', $slug)->firstOrFail();
        $this->notAvailable = $this->form->status !== FormStatus::Published;
        $this->brandPrimaryColor = $this->form->brand_primary_color;
        $this->brandBackgroundColor = $this->form->brand_background_color;
        $this->brandLogoUrl = $this->form->brand_logo_url;
        $this->refreshAvailabilityState();
        $this->initFieldVisibility();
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
            $prefix = $field->is_required ? 'required' : 'nullable';
            $rules[$key] = [$prefix, ...$field->getValidationRules()];
        }

        return $rules;
    }

    public function submit(): void
    {
        if ($this->form === null || $this->form->status !== FormStatus::Published) {
            return;
        }

        $this->validate();

        $response = \App\Models\Response::create([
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

            \App\Models\ResponseValue::create([
                'response_id' => $response->id,
                'form_field_id' => $field->id,
                'value' => $value,
            ]);
        }

        $this->submitted = true;
    }

    public function render(): mixed
    {
        $this->refreshAvailabilityState();
        $this->evaluateConditions();

        return view('livewire.public.embed-form', [
            'notAvailable' => $this->notAvailable,
            'availabilityState' => $this->availabilityState,
            'brandPrimaryColor' => $this->brandPrimaryColor,
            'brandBackgroundColor' => $this->brandBackgroundColor,
            'brandLogoUrl' => $this->brandLogoUrl,
        ]);
    }
}
