<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every place has all twelve months; a month without ratings is not rated yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('place_months', function (Blueprint $table) {
            $table->string('rating_weather', 16)->nullable()->change();
            $table->string('rating_swim', 16)->nullable()->change();
            $table->string('crowds', 16)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('place_months', function (Blueprint $table) {
            $table->string('rating_weather', 16)->nullable(false)->change();
            $table->string('rating_swim', 16)->nullable(false)->change();
            $table->string('crowds', 16)->nullable(false)->change();
        });
    }
};
