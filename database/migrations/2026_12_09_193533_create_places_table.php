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
        Schema::create('places', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name_de');
            $table->string('name_en');
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('timezone', 64);
            $table->decimal('land_lat', 9, 6);
            $table->decimal('land_lon', 9, 6);
            $table->decimal('sea_lat', 9, 6)->nullable();
            $table->decimal('sea_lon', 9, 6)->nullable();
            $table->string('viator_destination_id')->nullable();
            $table->json('viator_tags')->nullable();
            $table->unsignedSmallInteger('gyg_radius_km')->nullable();
            $table->string('wp_category_slug')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('places');
    }
};
