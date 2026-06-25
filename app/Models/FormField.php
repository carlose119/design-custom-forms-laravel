<?php

namespace App\Models;

use App\Enums\FormFieldType;
use App\Enums\FormStatus;
use App\Livewire\Public\PublicForm;
use Database\Factories\FormFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[Fillable(['form_id', 'type', 'label', 'key', 'help_text', 'is_required', 'options', 'validation_rules', 'conditional_rules', 'sort_order', 'allowed_mimes', 'max_file_size'])]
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
     * The translations for this field (V4 — multi-language).
     */
    public function translations(): HasMany
    {
        return $this->hasMany(FormFieldTranslation::class);
    }

    /**
     * Convert a MIME type to its corresponding file extension.
     */
    private static function mimeTypeToExtension(string $mimeType): ?string
    {
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'text/plain' => 'txt',
        ];

        return $mimeMap[$mimeType] ?? null;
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
            'validation_rules' => 'array',
            'conditional_rules' => 'array',
            'allowed_mimes' => 'array',
        ];
    }

    /**
     * Build the per-field validation rule set: the type's base rule plus
     * every applicable overlay key from `validation_rules`.
     *
     * The required/nullable prefix is layered on top by the consumer
     * (e.g. {@see PublicForm::rulesFor()}) because
     * that is a form-level concern (whether the field is required is
     * already on the column, but the prefix must be the FIRST rule in the
     * chain, which this method does not own).
     *
     * Stale overlay keys — e.g. a stale `min_length` left over from when
     * the field was a `text` type and later changed to `number` — are
     * silently ignored, never applied, and never cause errors. Auto-clearing
     * stale keys is deferred to V1.2.
     *
     * @return array<int, mixed>
     */
    public function getValidationRules(): array
    {
        $base = match ($this->type) {
            FormFieldType::Text, FormFieldType::Textarea => ['string'],
            FormFieldType::Email => ['email'],
            FormFieldType::Number => ['numeric'],
            FormFieldType::Date => ['date'],
            FormFieldType::Radio, FormFieldType::Select => [
                Rule::in(array_keys($this->options ?? [])),
            ],
            FormFieldType::Checkbox => ['array'],
            FormFieldType::File => ['file'],
            default => ['string'],
        };

        $overlays = [];
        $rules = $this->validation_rules ?? [];

        if (in_array($this->type, [FormFieldType::Text, FormFieldType::Textarea, FormFieldType::Email], true)) {
            if (isset($rules['min_length'])) {
                $overlays[] = 'min:'.$rules['min_length'];
            }
            if (isset($rules['max_length'])) {
                $overlays[] = 'max:'.$rules['max_length'];
            }
            if (! empty($rules['pattern'])) {
                $overlays[] = 'regex:/'.$rules['pattern'].'/';
            }
        }

        if ($this->type === FormFieldType::Number) {
            if (isset($rules['min_value'])) {
                $overlays[] = 'min:'.$rules['min_value'];
            }
            if (isset($rules['max_value'])) {
                $overlays[] = 'max:'.$rules['max_value'];
            }
        }

        if ($this->type === FormFieldType::File) {
            if (! empty($this->allowed_mimes)) {
                // Convert MIME types to file extensions for Laravel's mimes rule
                $extensions = [];
                foreach ($this->allowed_mimes as $mime) {
                    $ext = self::mimeTypeToExtension($mime);
                    if ($ext) {
                        $extensions[] = $ext;
                    }
                }
                if (! empty($extensions)) {
                    $overlays[] = 'mimes:'.implode(',', $extensions);
                }
            }
            if ($this->max_file_size !== null) {
                $overlays[] = 'max:'.$this->max_file_size;
            }
        }

        return [...$base, ...$overlays];
    }
}
