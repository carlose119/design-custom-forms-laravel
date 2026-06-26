<?php

namespace App\Models;

use App\Enums\FormStatus;
use Database\Factories\FormFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

#[Fillable(['user_id', 'title', 'description', 'status', 'validation_rules', 'opens_at', 'closes_at', 'max_responses', 'notify_on_response', 'closure_message', 'single_response', 'brand_primary_color', 'brand_background_color', 'brand_logo_url'])]
class Form extends Model
{
    /** @use HasFactory<FormFactory> */
    use HasFactory;

    /**
     * Auto-generate a unique 20-char slug on create (RNF-14) and retry on
     * collision until the unique constraint is satisfied.
     *
     * V4: Auto-create version snapshots on create and update.
     */
    protected static function booted(): void
    {
        static::creating(function (Form $form) {
            if (empty($form->slug)) {
                $form->slug = $form->generateUniqueSlug();
            }
        });

        static::created(function (Form $form) {
            $form->createVersion();
        });

        static::updated(function (Form $form) {
            $form->createVersion();
        });
    }

    /**
     * Create a version snapshot of the current form state.
     * Silently skips if the form_versions table does not exist (e.g. during migrations).
     */
    public function createVersion(?string $changeSummary = null): ?FormVersion
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('form_versions')) {
            return null;
        }

        $versionNumber = ($this->versions()->max('version_number') ?? 0) + 1;

        $snapshot = [
            'title' => $this->title,
            'description' => $this->description,
            'status' => $this->status?->value,
            'notify_on_response' => $this->notify_on_response,
            'single_response' => $this->single_response,
            'closure_message' => $this->closure_message,
            'opens_at' => $this->opens_at?->toDateTimeString(),
            'closes_at' => $this->closes_at?->toDateTimeString(),
            'max_responses' => $this->max_responses,
            'brand_primary_color' => $this->brand_primary_color,
            'brand_background_color' => $this->brand_background_color,
            'brand_logo_url' => $this->brand_logo_url,
            'fields' => $this->fields()->get()->map(fn (FormField $field) => [
                'type' => $field->type->value,
                'label' => $field->label,
                'key' => $field->key,
                'help_text' => $field->help_text,
                'is_required' => $field->is_required,
                'options' => $field->options,
                'sort_order' => $field->sort_order,
                'validation_rules' => $field->validation_rules,
                'conditional_rules' => $field->conditional_rules,
                'allowed_mimes' => $field->allowed_mimes,
                'max_file_size' => $field->max_file_size,
            ])->toArray(),
        ];

        return $this->versions()->create([
            'version_number' => $versionNumber,
            'snapshot' => $snapshot,
            'change_summary' => $changeSummary,
            'created_by' => Auth::id() ?? $this->user_id,
        ]);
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
     * The responses submitted to this form.
     */
    public function responses(): HasMany
    {
        return $this->hasMany(Response::class);
    }

    /**
     * The webhooks configured for this form (V3).
     */
    public function webhooks(): HasMany
    {
        return $this->hasMany(Webhook::class);
    }

    /**
     * The translations for this form (V4 — multi-language).
     */
    public function translations(): HasMany
    {
        return $this->hasMany(FormTranslation::class);
    }

    /**
     * The version history for this form (V4 — versioning).
     */
    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class)->orderByDesc('version_number');
    }

    /**
     * Determine the validity-window state from `opens_at` / `closes_at` and
     * the current time. Null dates remove the corresponding constraint
     * (RF-24 / V1.1). Pure — uses `now()` which honours `Carbon::setTestNow()`.
     */
    public function validityState(): string
    {
        $now = now();

        if ($this->opens_at && $now->lt($this->opens_at)) {
            return 'not_yet_open';
        }

        if ($this->closes_at && $now->gt($this->closes_at)) {
            return 'window_closed';
        }

        return 'open';
    }

    /**
     * True when `max_responses` is set and the form has reached or exceeded
     * the response limit (RF-25 / V1.1). A `null` `max_responses` means no
     * limit applies.
     */
    public function hasReachedCupo(): bool
    {
        return $this->max_responses !== null
            && $this->responses()->count() >= $this->max_responses;
    }

    /**
     * True only when ALL conditions hold: status is `published`, the
     * validity window is `open`, and the response cupo has not been reached
     * (V1.1 Open for Submission requirement).
     */
    public function isOpenForSubmission(): bool
    {
        return $this->status === FormStatus::Published
            && $this->validityState() === 'open'
            && ! $this->hasReachedCupo();
    }

    /**
     * Restrict the query to published forms.
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', FormStatus::Published->value);
    }

    /**
     * Whether this form may move to the given status following the reversible
     * lifecycle graph (design decision #2):
     * draft -> published, published <-> paused, published -> closed,
     * closed -> published. The `closed` status is NOT terminal.
     */
    public function canTransitionTo(FormStatus $target): bool
    {
        return match ([$this->status, $target]) {
            [FormStatus::Draft, FormStatus::Published],
            [FormStatus::Published, FormStatus::Paused],
            [FormStatus::Paused, FormStatus::Published],
            [FormStatus::Published, FormStatus::Closed],
            [FormStatus::Closed, FormStatus::Published] => true,
            default => false,
        };
    }

    /**
     * Publish the form. Rejected when the current status cannot move to
     * published (guards against invalid transitions and no-op republish) or
     * when the form has zero fields (guard rail, design decision #4).
     */
    public function publish(): void
    {
        $this->guardTransitionTo(FormStatus::Published, 'published');

        if ($this->fields()->count() === 0) {
            throw new RuntimeException('A form with zero fields cannot be published.');
        }

        $this->status = FormStatus::Published;
        $this->save();
    }

    /**
     * Pause a published form.
     */
    public function pause(): void
    {
        $this->guardTransitionTo(FormStatus::Paused, 'paused');

        $this->status = FormStatus::Paused;
        $this->save();
    }

    /**
     * Close a published form. `closed` is re-openable via {@see publish()}.
     */
    public function close(): void
    {
        $this->guardTransitionTo(FormStatus::Closed, 'closed');

        $this->status = FormStatus::Closed;
        $this->save();
    }

    /**
     * Throw unless this form may move to the given target status.
     */
    private function guardTransitionTo(FormStatus $target, string $verb): void
    {
        if (! $this->canTransitionTo($target)) {
            throw new RuntimeException(
                'A form cannot be '.$verb.' from its current status ('.$this->status->value.').'
            );
        }
    }

    /**
     * Duplicate this form and its fields with a fresh id, fresh slug and a
     * draft status; the original is left untouched.
     */
    public function duplicate(): self
    {
        return DB::transaction(function () {
            // `responses_count` is a virtual aggregate column added by the
            // Form list's `withCount('responses')`; it is not a real attribute
            // of the table and must be excluded from the copy.
            $copy = $this->replicate(['id', 'slug', 'created_at', 'updated_at', 'responses_count']);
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
            'notify_on_response' => 'boolean',
            'single_response' => 'boolean',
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
