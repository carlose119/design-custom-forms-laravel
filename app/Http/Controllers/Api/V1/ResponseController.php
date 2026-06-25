<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ResponseResource;
use App\Livewire\Public\PublicForm;
use App\Models\Form;
use App\Models\FormField;
use App\Models\Response;
use App\Models\ResponseValue;
use App\Services\WebhookDispatcher;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * v1 API endpoint for submitting a response to a form.
 *
 * Mirrors the persistence path of the public {@see PublicForm}
 * component (transactional Response + ResponseValue creation, webhook
 * dispatch) but uses API-style payloads (`field_{id}` keys at the
 * top level) and skips the public surface's rate limit, cookie-based
 * single-response check, and email notification — the API caller is
 * the form owner, so these browser-flavoured defences do not apply.
 */
class ResponseController extends Controller
{
    use AuthorizesRequests;

    /**
     * POST /api/v1/forms/{form}/responses
     *
     * Persist a response for the given form. The form must be
     * published (draft/paused/closed forms reject the request with a
     * 422 + `status` validation error). The caller must own the form
     * — the `view` ability gates the per-record access.
     */
    public function store(Request $request, Form $form): JsonResponse
    {
        $this->authorize('view', $form);

        if ($form->status !== FormStatus::Published) {
            throw ValidationException::withMessages([
                'status' => 'This form is not currently accepting responses.',
            ]);
        }

        $rules = $this->buildValidationRules($form);
        $validated = $request->validate($rules);

        $response = DB::transaction(function () use ($form, $validated): Response {
            $response = Response::create([
                'form_id' => $form->id,
                'submitted_at' => now(),
                'metadata' => [
                    'ip' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'source' => 'api',
                ],
            ]);

            foreach ($form->fields as $field) {
                $key = "field_{$field->id}";
                $value = $validated[$key] ?? null;

                ResponseValue::create([
                    'response_id' => $response->id,
                    'form_field_id' => $field->id,
                    'value' => $value,
                ]);
            }

            return $response;
        });

        // Webhook dispatch (V3): fire-and-forget after persist. Failure
        // MUST NOT prevent the response from being saved, matching the
        // public-form submit() behaviour.
        try {
            app(WebhookDispatcher::class)->dispatch($form, $response);
        } catch (\Throwable $e) {
            report($e);
        }

        $response->load('values.formField');

        return (new ResponseResource($response))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Build the per-field validation rule set keyed by `field_{id}`.
     *
     * Mirrors the public form's prefix-overlay model: `required` for
     * mandatory fields and `nullable` otherwise, then the field's
     * own type base rule (delegated to {@see FormField::getValidationRules()})
     * and overlays (length, pattern, min/max). Checkbox fields get
     * an extra per-value closure that checks every selected option
     * is a known option key.
     *
     * @return array<string, array<int, mixed>>
     */
    private function buildValidationRules(Form $form): array
    {
        $rules = [];

        foreach ($form->fields as $field) {
            $key = "field_{$field->id}";
            $prefix = $field->is_required ? 'required' : 'nullable';

            $fieldRules = [$prefix, ...$field->getValidationRules()];

            if ($field->type === FormFieldType::Checkbox) {
                $optionKeys = array_keys($field->options ?? []);

                $fieldRules[] = function (string $attribute, mixed $value, \Closure $fail) use ($optionKeys): void {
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

            $rules[$key] = $fieldRules;
        }

        return $rules;
    }
}
