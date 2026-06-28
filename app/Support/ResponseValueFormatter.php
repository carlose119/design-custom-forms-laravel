<?php

namespace App\Support;

use App\Enums\FormFieldType;
use Illuminate\Support\Facades\Storage;

/**
 * Single source of truth for rendering a stored response value into a
 * human-readable string for the responses panel modal.
 *
 * Mapping per design decision #5 (Fase 3):
 *  - Checkbox values are stored as a JSON array; render as comma-separated.
 *  - Radio/Select values are stored as a key; render the matching option
 *    label when the key is present, otherwise the raw key.
 *  - Text-like types (text, textarea, email, number, date) are rendered
 *    as-is.
 */
final class ResponseValueFormatter
{
    /**
     * @param  array<int|string, mixed> | string | null  $value
     * @param  array<int|string, string>  $options
     */
    public static function format(FormFieldType $type, array|string|null $value, array $options = []): string
    {
        if ($value === null) {
            return '';
        }

        return match ($type) {
            FormFieldType::Checkbox => is_array($value)
                ? implode(', ', array_map(static fn ($v): string => (string) $v, $value))
                : (string) $value,
            FormFieldType::Radio, FormFieldType::Select => is_string($value) && array_key_exists($value, $options)
                ? (string) $options[$value]
                : (string) $value,
            FormFieldType::File => is_string($value) ? Storage::url($value) : 'File uploaded',
            default => is_array($value)
                ? implode(', ', array_map(static fn ($v): string => (string) $v, $value))
                : (string) $value,
        };
    }
}
