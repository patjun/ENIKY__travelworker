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
        Schema::table('places', function (Blueprint $table) {
            $table->string('climate_status', 16)->default('none')->after('wp_category_slug');
            $table->json('climate_notes')->nullable()->after('climate_status');
            $table->timestamp('climate_computed_at')->nullable()->after('climate_notes');
            $table->timestamp('pushed_at')->nullable()->after('climate_computed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->dropColumn(['climate_status', 'climate_notes', 'climate_computed_at', 'pushed_at']);
        });
    }
};
