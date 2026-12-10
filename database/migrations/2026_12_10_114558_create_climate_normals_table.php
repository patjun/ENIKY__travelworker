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
        Schema::create('climate_normals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('period', 16);
            $table->unsignedTinyInteger('month');
            $table->unsignedSmallInteger('year_from');
            $table->unsignedSmallInteger('year_to');
            $table->decimal('temp_max', 4, 1)->nullable();
            $table->decimal('temp_min', 4, 1)->nullable();
            $table->decimal('precip_mm', 6, 1)->nullable();
            $table->unsignedTinyInteger('rain_days')->nullable();
            $table->decimal('sea_temp', 4, 1)->nullable();
            $table->decimal('sunshine_h', 5, 1)->nullable();
            $table->json('missing_years');
            $table->timestamps();

            $table->unique(['place_id', 'period', 'month']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('climate_normals');
    }
};
