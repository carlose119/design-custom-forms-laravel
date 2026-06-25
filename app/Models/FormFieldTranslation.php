<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormFieldTranslation extends Model
{
    protected $fillable = ['form_field_id', 'locale', 'label', 'help_text'];

    /**
     * The form field this translation belongs to.
     */
    public function formField(): BelongsTo
    {
        return $this->belongsTo(FormField::class);
    }
}
