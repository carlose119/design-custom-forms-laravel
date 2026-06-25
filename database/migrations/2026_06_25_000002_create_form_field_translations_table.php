<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('form_field_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_field_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('label');
            $table->text('help_text')->nullable();
            $table->timestamps();

            $table->unique(['form_field_id', 'locale']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('form_field_translations');
    }
};
