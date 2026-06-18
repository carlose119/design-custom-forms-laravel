<?php

namespace App\Models;

use App\Enums\FormFieldType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['form_id', 'type', 'label', 'key', 'help_text', 'is_required', 'options', 'sort_order'])]
class FormField extends Model
{
    /** @use HasFactory<\Database\Factories\FormFieldFactory> */
    use HasFactory;

    /**
     * Auto-generate a key from the label when none is provided, and guarantee
     * uniqueness within the parent form by appending a random suffix on
     * collision.
     */
    protected static function booted(): void
    {
        static::creating(function (FormField $field) {
            if (empty($field->key)) {
                $field->key = Str::slug($field->label);
            }

            $field->key = $field->resolveUniqueKey($field->key);
        });
    }

    /**
     * Guarantee the key is unique within the parent form, appending a random
     * suffix on collision.
     */
    private function resolveUniqueKey(string $base): string
    {
        $key = $base;
        while (static::where('form_id', $this->form_id)->where('key', $key)->exists()) {
            $key = $base.'-'.Str::random(6);
        }

        return $key;
    }

    /**
     * The form this field belongs to.
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FormFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
        ];
    }
}
