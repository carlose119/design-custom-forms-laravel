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
        Schema::table('forms', function (Blueprint $table) {
            $table->string('brand_primary_color')->nullable()->after('single_response');
            $table->string('brand_background_color')->nullable()->after('brand_primary_color');
            $table->string('brand_logo_url')->nullable()->after('brand_background_color');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['brand_primary_color', 'brand_background_color', 'brand_logo_url']);
        });
    }
};
