<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the missing months of existing places as unrated rows; existing ratings stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('places')->orderBy('id')->pluck('id')->each(function (int $placeId) use ($now): void {
            $existing = DB::table('place_months')->where('place_id', $placeId)->pluck('month')->map(fn ($month): int => (int) $month)->all();

            $missing = array_values(array_diff(range(1, 12), $existing));

            DB::table('place_months')->insert(array_map(fn (int $month): array => [
                'place_id' => $placeId,
                'month' => $month,
                'created_at' => $now,
                'updated_at' => $now,
            ], $missing));
        });
    }

    public function down(): void
    {
        DB::table('place_months')
            ->whereNull('rating_weather')
            ->whereNull('rating_swim')
            ->whereNull('crowds')
            ->delete();
    }
};
