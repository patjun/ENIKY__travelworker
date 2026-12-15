<?php

namespace App\Services\Tours;

use App\Enums\TravelSeason;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Date range sent with the tour search when "nur in dieser Saison" is on (C3, D54, C1 "Folge C3").
 *
 * Seasons are meteorological: spring March–May, summer June–August, autumn September–November, winter December–February
 * across the year change. The period is the running or next occurrence, starting not before today and ending at most
 * today + MAX_DAYS, the furthest date the provider searches accept.
 */
final class SeasonPeriod
{
    public const MAX_DAYS = 365;

    private const FIRST_MONTH = [
        'spring' => 3,
        'summer' => 6,
        'autumn' => 9,
        'winter' => 12,
    ];

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null null for the overview page, which is searched without dates
     */
    public static function next(TravelSeason $season, CarbonInterface $today, int $maxDays = self::MAX_DAYS): ?array
    {
        $firstMonth = self::FIRST_MONTH[$season->value] ?? null;

        if ($firstMonth === null) {
            return null;
        }

        $today = CarbonImmutable::instance($today)->startOfDay();

        foreach ([$today->year - 1, $today->year, $today->year + 1] as $year) {
            $start = CarbonImmutable::create($year, $firstMonth, 1)->startOfDay();
            $end = $start->addMonthsNoOverflow(2)->endOfMonth()->startOfDay();

            if ($end->lt($today)) {
                continue;
            }

            return [$start->max($today), $end->min($today->addDays($maxDays))];
        }

        return null;
    }
}
