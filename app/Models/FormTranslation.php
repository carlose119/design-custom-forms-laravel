<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormTranslation extends Model
{
    protected $fillable = ['form_id', 'locale', 'title', 'description'];

    /**
     * The form this translation belongs to.
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }
}
