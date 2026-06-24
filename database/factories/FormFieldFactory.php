<?php

namespace Database\Factories;

use App\Enums\FormFieldType;
use App\Models\Form;
use App\Models\FormField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormField>
 */
class FormFieldFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The key is intentionally null: it is auto-generated from the label by
     * the FormField `creating` event, with a random suffix on form-scoped
     * collision.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'type' => fake()->randomElement(FormFieldType::cases()),
            'label' => fake()->words(2, true),
            'key' => null,
            'help_text' => fake()->optional()->sentence(),
            'is_required' => fake()->boolean(),
            'options' => null,
            'validation_rules' => null,
            'conditional_rules' => null,
            'sort_order' => 0,
        ];
    }

    /**
     * Mark the field as required.
     */
    public function required(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_required' => true,
        ]);
    }

    /**
     * Configure the field as a choice type with a populated options payload.
     */
    public function choice(): static
    {
        return $this->state(function (array $attributes) {
            $type = fake()->randomElement([
                FormFieldType::Radio,
                FormFieldType::Checkbox,
                FormFieldType::Select,
            ]);

            return [
                'type' => $type,
                'options' => ['yes' => 'Yes', 'no' => 'No'],
            ];
        });
    }

    /**
     * Configure the field with a populated validation_rules payload
     * suitable for text/textarea/email length + pattern overlays.
     */
    public function withValidationRules(): static
    {
        return $this->state(fn (): array => [
            'validation_rules' => [
                'min_length' => 3,
                'max_length' => 100,
            ],
        ]);
    }
}
