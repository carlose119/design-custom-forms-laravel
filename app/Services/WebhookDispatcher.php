<?php

namespace App\Services;

use App\Models\Form;
use App\Models\Response;
use App\Models\Webhook;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WebhookDispatcher
{
    /**
     * Dispatch webhooks for a form after a response is submitted.
     * Finds all active webhooks with the 'response.submitted' event
     * and sends HTTP POST to each URL.
     */
    public function dispatch(Form $form, Response $response): void
    {
        $webhooks = $form->webhooks()
            ->where('is_active', true)
            ->get()
            ->filter(fn (Webhook $webhook) => in_array('response.submitted', $webhook->events ?? []));

        foreach ($webhooks as $webhook) {
            $this->sendWebhook($webhook, $form, $response);
        }
    }

    /**
     * Send a single webhook notification.
     */
    protected function sendWebhook(Webhook $webhook, Form $form, Response $response): void
    {
        $payload = [
            'event' => 'response.submitted',
            'form' => [
                'id' => $form->id,
                'title' => $form->title,
                'slug' => $form->slug,
            ],
            'response' => [
                'id' => $response->id,
                'submitted_at' => $response->submitted_at?->toISOString(),
                'data' => $response->values->map(fn ($value) => [
                    'field_id' => $value->form_field_id,
                    'field_key' => $value->formField?->key,
                    'field_label' => $value->formField?->label,
                    'value' => $value->value,
                ])->toArray(),
            ],
        ];

        try {
            $headers = [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ];

            if ($webhook->secret) {
                $signature = hash_hmac('sha256', json_encode($payload), $webhook->secret);
                $headers['X-Webhook-Signature'] = $signature;
            }

            $response = Http::timeout(5)
                ->withHeaders($headers)
                ->post($webhook->url, $payload);

            $webhook->update([
                'last_triggered_at' => now(),
                'last_status_code' => $response->status(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Webhook dispatch failed', [
                'webhook_id' => $webhook->id,
                'url' => $webhook->url,
                'error' => $e->getMessage(),
            ]);

            // Update status even on failure
            $webhook->update([
                'last_triggered_at' => now(),
                'last_status_code' => 0,
            ]);
        }
    }
}
