<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Tours once per place, placed on season pages per language (docs/superpowers/specs/2026-12-19-touren-seiten-beschreibung-design.md).
 *
 * The new unique index on (place_id, provider, product_code) is added before the old indexes are dropped, because
 * MySQL needs an index starting with place_id for its foreign key at all times.
 */
return new class extends Migration
{
    private const LANGUAGES = ['de', 'en'];

    public function up(): void
    {
        Schema::create('place_tour_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('place_tour_id')->constrained()->cascadeOnDelete();
            $table->string('season', 16);
            $table->string('language', 2);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['place_tour_id', 'season', 'language']);
        });

        Schema::table('place_tours', function (Blueprint $table) {
            $table->text('description_de')->nullable()->after('content');
            $table->text('description_en')->nullable()->after('description_de');
        });

        $this->mergeDuplicateTours('place_tours', 'place_tour_slots');

        Schema::table('place_tours', function (Blueprint $table) {
            $table->unique(['place_id', 'provider', 'product_code']);
        });

        Schema::table('place_tours', function (Blueprint $table) {
            $table->dropUnique(['place_id', 'season', 'provider', 'product_code']);
            $table->dropIndex(['place_id', 'season', 'position']);
            $table->dropColumn(['season', 'position']);
        });
    }

    /**
     * Back to one row per tour and season. The descriptions are lost, and so is a language-only placement. The index
     * (place_id, season, position) comes first, so the foreign key keeps an index while the new unique one is dropped.
     */
    public function down(): void
    {
        Schema::table('place_tours', function (Blueprint $table) {
            $table->string('season', 16)->nullable()->after('place_id');
            $table->unsignedInteger('position')->default(0)->after('entry');
            $table->index(['place_id', 'season', 'position']);
        });

        Schema::table('place_tours', function (Blueprint $table) {
            $table->dropUnique(['place_id', 'provider', 'product_code']);
        });

        $this->restoreSeasonRows('place_tours', 'place_tour_slots');

        Schema::table('place_tours', function (Blueprint $table) {
            $table->string('season', 16)->nullable(false)->change();
            $table->unique(['place_id', 'season', 'provider', 'product_code']);
            $table->dropColumn(['description_de', 'description_en']);
        });

        Schema::dropIfExists('place_tour_slots');
    }

    /**
     * Merges the rows of one product per place into the most recently checked one (ties: smallest id) and places it
     * on the season of every merged row in both languages, keeping the old position.
     */
    public function mergeDuplicateTours(string $toursTable, string $slotsTable): void
    {
        $groups = DB::table($toursTable)
            ->orderBy('id')
            ->get()
            ->groupBy(fn (object $tour): string => "{$tour->place_id}|{$tour->provider}|{$tour->product_code}");

        foreach ($groups as $rows) {
            DB::transaction(function () use ($rows, $toursTable, $slotsTable): void {
                $winner = $this->winner($rows);
                $losers = $rows->reject(fn (object $tour): bool => $tour->id === $winner->id);

                foreach ($rows as $row) {
                    foreach (self::LANGUAGES as $language) {
                        DB::table($slotsTable)->insert([
                            'place_tour_id' => $winner->id,
                            'season' => $row->season,
                            'language' => $language,
                            'position' => (int) $row->position,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                foreach ($losers as $loser) {
                    $this->logDiscardedManualContent($winner, $loser);
                }

                if ($losers->isNotEmpty()) {
                    DB::table($toursTable)->whereIn('id', $losers->pluck('id'))->delete();
                }
            });
        }
    }

    /**
     * Writes season and position back from the slots: one row per season of the union of both languages, position
     * from German, else English. Tours without any slot land on the overview.
     */
    public function restoreSeasonRows(string $toursTable, string $slotsTable): void
    {
        $slots = DB::table($slotsTable)->get()->groupBy('place_tour_id');

        foreach (DB::table($toursTable)->orderBy('id')->get() as $tour) {
            $seasons = ($slots[$tour->id] ?? collect())
                ->sortBy(fn (object $slot): int => $slot->language === 'de' ? 0 : 1)
                ->unique('season')
                ->sortBy('season')
                ->values();

            if ($seasons->isEmpty()) {
                DB::table($toursTable)->where('id', $tour->id)->update(['season' => 'overview', 'position' => 0]);

                continue;
            }

            DB::table($toursTable)->where('id', $tour->id)->update(['season' => $seasons[0]->season, 'position' => $seasons[0]->position]);

            foreach ($seasons->slice(1) as $slot) {
                $copy = (array) $tour;
                unset($copy['id']);

                DB::table($toursTable)->insert(['season' => $slot->season, 'position' => $slot->position] + $copy);
            }
        }
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function winner(Collection $rows): object
    {
        return $rows
            ->sort(fn (object $a, object $b): int => [$this->lastCheck($b), $a->id] <=> [$this->lastCheck($a), $b->id])
            ->first();
    }

    private function lastCheck(object $tour): string
    {
        return max((string) $tour->checked_at_de, (string) $tour->checked_at_en);
    }

    private function logDiscardedManualContent(object $winner, object $loser): void
    {
        if ($loser->entry !== 'manual') {
            return;
        }

        $kept = $this->titlesAndUrls($winner->content);
        $discarded = $this->titlesAndUrls($loser->content);

        if ($kept == $discarded) {
            return;
        }

        Log::warning("Merged manual GYG tour {$loser->product_code} of place {$loser->place_id}: discarded title or address of row {$loser->id}", [
            'kept' => $kept,
            'discarded' => $discarded,
        ]);
    }

    /**
     * @return array<string, array{title: mixed, url: mixed}>
     */
    private function titlesAndUrls(?string $content): array
    {
        $content = json_decode((string) $content, true);
        $result = [];

        foreach (self::LANGUAGES as $language) {
            $result[$language] = [
                'title' => $content[$language]['title'] ?? null,
                'url' => $content[$language]['url'] ?? null,
            ];
        }

        return $result;
    }
};
