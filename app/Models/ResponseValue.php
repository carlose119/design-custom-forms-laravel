<?php

namespace App\Models;

use App\Enums\FormFieldType;
use Database\Factories\ResponseValueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResponseValue extends Model
{
    /** @use HasFactory<ResponseValueFactory> */
    use HasFactory;

    /**
     * The attributes that may be mass-assigned. The `value` column is handled
     * by the setValueAttribute accessor below: arrays are JSON-encoded for
     * checkbox selections, strings are stored verbatim.
     */
    protected $fillable = [
        'response_id',
        'form_field_id',
        'value',
    ];

    /**
     * The response this value belongs to.
     */
    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class);
    }

    /**
     * The form field this value answers.
     */
    public function formField(): BelongsTo
    {
        return $this->belongsTo(FormField::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * The `value` attribute is intentionally NOT cast here: checkbox
     * selections are stored as a JSON array string while other types store a
     * plain string, and the decision depends on the related FormField type.
     * The `getValue`/`setValue` accessors below handle that behavior so a
     * single text column serves every field type (response-data spec: Checkbox
     * Value Serialization).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [];
    }

    /**
     * Decode the stored value: JSON array when the related field is a
     * checkbox, otherwise the raw string.
     *
     * @return array<int|string, mixed>|string|null
     */
    public function getValueAttribute(?string $value): array|string|null
    {
        if ($value === null) {
            return null;
        }

        if ($this->formField?->type === FormFieldType::Checkbox) {
            /** @var array<int|string, mixed> $decoded */
            $decoded = json_decode($value, true);

            return $decoded;
        }

        return $value;
    }

    /**
     * Encode the incoming value: arrays are JSON-encoded (checkbox selections),
     * strings are stored verbatim, null is preserved.
     *
     * @param  array<int|string, mixed>|string|null  $value
     */
    public function setValueAttribute(array|string|null $value): void
    {
        if (is_array($value)) {
            $this->attributes['value'] = json_encode(array_values($value));

            return;
        }

        $this->attributes['value'] = $value;
    }
}
