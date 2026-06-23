<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds a nullable JSON column to `form_fields` for per-field validation
     * rules (length / numeric range / pattern). Additive: no data migration
     * needed. The dormant `forms.validation_rules` column is intentionally
     * left untouched — its deprecation is a follow-up.
     */
    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->json('validation_rules')->nullable()->after('options');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->dropColumn('validation_rules');
        });
    }
};
