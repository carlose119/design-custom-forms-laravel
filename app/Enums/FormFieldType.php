<?php

namespace App\Enums;

/**
 * The eight field types supported by the form builder in Fase 1 (RF-11).
 *
 * Only radio, checkbox and select carry an `options` payload; the remaining
 * types are simple inputs and never expose an options editor.
 */
enum FormFieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Email = 'email';
    case Number = 'number';
    case Radio = 'radio';
    case Checkbox = 'checkbox';
    case Select = 'select';
    case Date = 'date';
    case File = 'file';

    /**
     * Whether this field type carries a configurable options payload.
     */
    public function hasOptions(): bool
    {
        return in_array($this, [self::Radio, self::Checkbox, self::Select], true);
    }

    /**
     * Resolve whether a given type value carries an options payload.
     *
     * Used by the Repeater's conditional-options editor visibility. The Repeater
     * state may hold either a raw selected string (e.g. 'select') or a hydrated
     * FormFieldType instance (the Select component casts via EnumStateCast), so
     * both representations are accepted. Returns false for null or unknown
     * values so the options editor never renders for invalid or unselected
     * types.
     */
    public static function hasOptionsFromValue(string|FormFieldType|null $value): bool
    {
        if ($value === null) {
            return false;
        }

        if ($value instanceof self) {
            return $value->hasOptions();
        }

        return self::tryFrom($value)?->hasOptions() ?? false;
    }
}
