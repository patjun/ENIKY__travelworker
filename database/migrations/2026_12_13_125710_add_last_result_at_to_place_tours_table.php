<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Time of the last definite check result (active or gone) per language, used to detect blocked GYG checks (M3).
     */
    public function up(): void
    {
        Schema::table('place_tours', function (Blueprint $table) {
            $table->timestamp('last_result_at_de')->nullable()->after('check_attempted_at_en');
            $table->timestamp('last_result_at_en')->nullable()->after('last_result_at_de');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('place_tours', function (Blueprint $table) {
            $table->dropColumn(['last_result_at_de', 'last_result_at_en']);
        });
    }
};
