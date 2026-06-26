<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('form_field_translations', function (Blueprint $table) {
            $table->foreignId('form_translation_id')
                ->nullable()
                ->after('form_field_id')
                ->constrained('form_translations')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('form_field_translations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('form_translation_id');
        });
    }
};
