<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Persists one normalized value per (response, field) pair (PRD section 7).
     * Both `response_id` and `form_field_id` cascade on delete: deleting a
     * Response removes its values, and deleting a FormField removes values
     * bound to it (design decision #9: DB-level cascade guarantee). The
     * `value` column is a nullable text column; checkbox selections are stored
     * as a JSON array string (response-data spec: Checkbox Value Serialization).
     */
    public function up(): void
    {
        Schema::create('response_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('response_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('form_field_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->text('value')->nullable();
            $table->timestamps();

            $table->index('response_id');
            $table->index('form_field_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('response_values');
    }
};
