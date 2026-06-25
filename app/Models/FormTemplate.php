<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FormTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'category',
        'fields_schema',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'fields_schema' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to only active templates.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
