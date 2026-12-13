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
        Schema::create('place_tours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_id')->constrained()->cascadeOnDelete();
            $table->string('season', 16);
            $table->string('provider', 16);
            $table->string('product_code', 64);
            $table->string('entry', 16)->default('api');
            $table->unsignedInteger('position')->default(0);
            $table->string('status_de', 16)->default('unknown');
            $table->string('status_en', 16)->default('unknown');
            $table->json('content')->nullable();
            $table->timestamp('checked_at_de')->nullable();
            $table->timestamp('checked_at_en')->nullable();
            $table->timestamp('check_attempted_at_de')->nullable();
            $table->timestamp('check_attempted_at_en')->nullable();
            $table->timestamp('unavailable_since_de')->nullable();
            $table->timestamp('unavailable_since_en')->nullable();
            $table->unsignedTinyInteger('missed_checks_de')->default(0);
            $table->unsignedTinyInteger('missed_checks_en')->default(0);
            $table->timestamps();

            $table->unique(['place_id', 'season', 'provider', 'product_code']);
            $table->index(['place_id', 'season', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('place_tours');
    }
};
