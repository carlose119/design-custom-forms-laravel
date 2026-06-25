<?php

namespace App\Http\Resources;

use App\Models\Response;
use App\Support\ResponseValueFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource for a Response — the public-facing JSON shape returned
 * by the v1 API endpoints.
 *
 * The `values` map is keyed by the field's label (not its key/id) so
 * the response is self-describing: API consumers see "Full Name" and
 * "Email" instead of opaque field ids. Each value is rendered through
 * {@see ResponseValueFormatter} so checkboxes render as comma-joined
 * strings, radio/select values resolve to the option label, and so on.
 *
 * @property-read Response $resource
 */
class ResponseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $values = [];

        // Load values + formField with one query pair so the resource
        // doesn't trigger an N+1 when the response has many fields.
        $this->resource->loadMissing('values.formField');

        foreach ($this->resource->values as $value) {
            $field = $value->formField;

            if ($field === null) {
                continue;
            }

            $values[$field->label] = ResponseValueFormatter::format(
                $field->type,
                $value->value,
                $field->options ?? [],
            );
        }

        return [
            'id' => $this->resource->id,
            'submitted_at' => $this->resource->submitted_at?->toIso8601String(),
            'values' => $values,
        ];
    }
}
