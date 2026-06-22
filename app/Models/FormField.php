<?php

namespace App\Models;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use Database\Factories\FormFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable(['form_id', 'type', 'label', 'key', 'help_text', 'is_required', 'options', 'sort_order'])]
class FormField extends Model
{
    /** @use HasFactory<FormFieldFactory> */
    use HasFactory;

    /**
     * Auto-generate a key from the label when none is provided, and guarantee
     * uniqueness within the parent form by appending a random suffix on
     * collision.
     *
     * The `deleting` event implements the Fase 2 guard rail (design decision
     * #4): when the last field of a published form is removed, the form auto-
     * transitions to `paused` so a published form can never be empty.
     */
    protected static function booted(): void
    {
        static::creating(function (FormField $field) {
            if (empty($field->key)) {
                $field->key = Str::slug($field->label);
            }

            $field->key = $field->resolveUniqueKey($field->key);
        });

        static::deleting(function (FormField $field) {
            $form = $field->form()->first();

            if ($form === null) {
                return;
            }

            if ($form->status !== FormStatus::Published) {
                return;
            }

            // The deleting event fires before the row is removed, so the count
            // still includes this field: a count of 1 means it is the last one.
            if ($form->fields()->count() === 1) {
                $form->pause();
            }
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
