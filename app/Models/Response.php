<?php

namespace App\Models;

use Database\Factories\ResponseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Response extends Model
{
    /** @use HasFactory<ResponseFactory> */
    use HasFactory;

    /**
     * The attributes that may be mass-assigned (response-data spec:
     * Metadata Schema). The IP/user-agent are stored inside the `metadata`
     * JSON column by the PublicForm submit() flow.
     */
    protected $fillable = [
        'form_id',
        'submitted_at',
        'metadata',
    ];

    /**
     * The form this response was submitted to.
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * The normalized values belonging to this response, one per field.
     */
    public function values(): HasMany
    {
        return $this->hasMany(ResponseValue::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'submitted_at' => 'datetime',
        ];
    }
}
