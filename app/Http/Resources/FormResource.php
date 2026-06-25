<?php

namespace App\Http\Resources;

use App\Models\Form;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API resource for a Form — the public-facing JSON shape returned by
 * the v1 API endpoints (list of forms).
 *
 * Exposes only the fields needed for API consumers to identify a form
 * and its response volume. Internal-only columns (validation_rules,
 * branding, settings toggles, etc.) are intentionally NOT included: the
 * public API surface is a read-only projection of the form.
 *
 * @property-read Form $resource
 */
class FormResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'title' => $this->resource->title,
            'slug' => $this->resource->slug,
            'status' => $this->resource->status?->value,
            'description' => $this->resource->description,
            'response_count' => $this->resource->responses()->count(),
            'created_at' => $this->resource->created_at?->toIso8601String(),
        ];
    }
}
