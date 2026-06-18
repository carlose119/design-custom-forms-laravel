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

    /**
     * Whether this field type carries a configurable options payload.
     */
    public function hasOptions(): bool
    {
        return in_array($this, [self::Radio, self::Checkbox, self::Select], true);
    }
}
