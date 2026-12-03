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
        Schema::table('attractions', function (Blueprint $table) {
            $table->text('transit_lines')->nullable();
            $table->text('en_transit_lines')->nullable();
            $table->text('transit_stop')->nullable();
            $table->text('en_transit_stop')->nullable();
            $table->text('parking')->nullable();
            $table->text('en_parking')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->dropColumn([
                'transit_lines',
                'en_transit_lines',
                'transit_stop',
                'en_transit_stop',
                'parking',
                'en_parking',
            ]);
        });
    }
};
