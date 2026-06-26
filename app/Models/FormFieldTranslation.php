<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormFieldTranslation extends Model
{
    protected $fillable = ['form_field_id', 'form_translation_id', 'locale', 'label', 'help_text'];

    /**
     * The form field this translation belongs to.
     */
    public function formField(): BelongsTo
    {
        return $this->belongsTo(FormField::class);
    }

    /**
     * The form translation this field translation belongs to.
     */
    public function formTranslation(): BelongsTo
    {
        return $this->belongsTo(FormTranslation::class);
    }
}
