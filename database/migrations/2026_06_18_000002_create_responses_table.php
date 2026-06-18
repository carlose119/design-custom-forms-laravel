<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Persists one row per form submission. The `form_id` foreign key cascades
     * on delete so that removing a Form removes its Responses at the database
     * level (design decision #9: DB-level cascade guarantee). `submitted_at`
     * is recorded separately from `created_at` so future scheduled/deferred
     * submissions remain queryable, and `metadata` captures IP and user agent
     * (response-data spec: Metadata Schema).
     */
    public function up(): void
    {
        Schema::create('responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['form_id', 'submitted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('responses');
    }
};
