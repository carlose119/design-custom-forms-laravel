<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\FormVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormVersion>
 */
class FormVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'form_id' => Form::factory(),
            'version_number' => 1,
            'snapshot' => [
                'title' => fake()->sentence(3),
                'description' => fake()->optional()->paragraph(),
                'fields' => [],
            ],
            'change_summary' => fake()->optional()->sentence(),
            'created_by' => User::factory(),
        ];
    }
}
