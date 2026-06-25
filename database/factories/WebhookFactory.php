<?php

namespace Database\Factories;

use App\Models\Form;
use App\Models\Webhook;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Webhook>
 */
class WebhookFactory extends Factory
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
            'url' => fake()->url(),
            'secret' => null,
            'events' => ['response.submitted'],
            'is_active' => true,
            'last_triggered_at' => null,
            'last_status_code' => null,
        ];
    }
}
