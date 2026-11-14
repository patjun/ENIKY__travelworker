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
            $table->text('facts_html')->nullable();
            $table->text('en_facts_html')->nullable();
            $table->timestamp('facts_changed_at')->nullable();
            $table->timestamp('en_facts_changed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attractions', function (Blueprint $table) {
            $table->dropColumn([
                'facts_html',
                'en_facts_html',
                'facts_changed_at',
                'en_facts_changed_at',
            ]);
        });
    }
};
