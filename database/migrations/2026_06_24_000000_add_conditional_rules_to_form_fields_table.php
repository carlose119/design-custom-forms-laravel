<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds a nullable JSON column to `form_fields` for conditional logic rules
     * (US-17). When enabled, controls field visibility on the public form based
     * on values of other fields.
     */
    public function up(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->json('conditional_rules')->nullable()->after('validation_rules');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('form_fields', function (Blueprint $table) {
            $table->dropColumn('conditional_rules');
        });
    }
};
