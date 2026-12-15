<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pushes go to the German and the English site, each with its own category slug and change hash (review Teil B, D30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->string('wp_category_slug_en')->nullable()->after('wp_category_slug');
            $table->renameColumn('pushed_at', 'pushed_at_de');
            $table->renameColumn('push_hash', 'push_hash_de');
        });

        Schema::table('places', function (Blueprint $table) {
            $table->timestamp('pushed_at_en')->nullable()->after('push_hash_de');
            $table->string('push_hash_en', 64)->nullable()->after('pushed_at_en');
        });
    }

    public function down(): void
    {
        Schema::table('places', function (Blueprint $table) {
            $table->dropColumn(['wp_category_slug_en', 'pushed_at_en', 'push_hash_en']);
            $table->renameColumn('pushed_at_de', 'pushed_at');
            $table->renameColumn('push_hash_de', 'push_hash');
        });
    }
};
