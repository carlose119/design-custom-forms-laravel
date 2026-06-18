<?php

namespace App\Models;

use App\Enums\FormStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['user_id', 'title', 'description', 'status', 'validation_rules', 'opens_at', 'closes_at', 'max_responses'])]
class Form extends Model
{
    /** @use HasFactory<\Database\Factories\FormFactory> */
    use HasFactory;

    /**
     * Auto-generate a unique 20-char slug on create (RNF-14) and retry on
     * collision until the unique constraint is satisfied.
     */
    protected static function booted(): void
    {
        static::creating(function (Form $form) {
            if (empty($form->slug)) {
                $form->slug = $form->generateUniqueSlug();
            }
        });
    }

    /**
     * The creator who owns this form (RNF-13 per-creator isolation).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The fields belonging to this form, ordered by `sort_order`.
     */
    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort_order');
    }

    /**
     * Duplicate this form and its fields with a fresh id, fresh slug and a
     * draft status; the original is left untouched.
     */
    public function duplicate(): self
    {
        return DB::transaction(function () {
            $copy = $this->replicate(['id', 'slug', 'created_at', 'updated_at']);
            $copy->status = FormStatus::Draft;
            $copy->save();

            foreach ($this->fields()->orderBy('sort_order')->get() as $field) {
                $fieldCopy = $field->replicate(['id', 'created_at', 'updated_at']);
                $fieldCopy->form_id = $copy->id;
                $fieldCopy->save();
            }

            return $copy->load('fields');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => FormStatus::class,
            'validation_rules' => 'array',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
        ];
    }

    /**
     * Generate a non-enumerable 20-char slug, retrying until it is unique.
     */
    private function generateUniqueSlug(): string
    {
        do {
            $slug = Str::random(20);
        } while (static::where('slug', $slug)->exists());

        return $slug;
    }
}
