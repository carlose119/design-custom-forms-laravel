<?php

namespace Database\Factories;

use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResponseValue>
 */
class ResponseValueFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The default `value` is a plain string, matching text-like field types.
     * Use the `checkbox()` state for checkbox fields so the value is stored as
     * a JSON array string (response-data spec: Checkbox Value Serialization).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'response_id' => Response::factory(),
            'form_field_id' => FormField::factory(),
            'value' => fake()->sentence(),
        ];
    }

    /**
     * Configure the value as a checkbox selection stored as a JSON array.
     */
    public function checkbox(): static
    {
        return $this->state(fn (array $attributes) => [
            'value' => ['A', 'B'],
        ]);
    }
}
