<?php

namespace Tests\Unit;

use App\Enums\TravelSeason;
use App\Services\Tours\SeasonPeriod;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SeasonPeriodTest extends TestCase
{
    /**
     * @return array<string, array{TravelSeason, string, string, string}>
     */
    public static function upcomingSeasons(): array
    {
        return [
            'spring' => [TravelSeason::Spring, '2026-01-10', '2026-03-01', '2026-05-31'],
            'summer' => [TravelSeason::Summer, '2026-01-10', '2026-06-01', '2026-08-31'],
            'autumn' => [TravelSeason::Autumn, '2026-01-10', '2026-09-01', '2026-11-30'],
            'winter across the year change' => [TravelSeason::Winter, '2026-04-10', '2026-12-01', '2027-02-28'],
            'winter ending in a leap year' => [TravelSeason::Winter, '2027-10-01', '2027-12-01', '2028-02-29'],
            'spring already over this year' => [TravelSeason::Spring, '2026-06-01', '2027-03-01', '2027-05-31'],
        ];
    }

    #[DataProvider('upcomingSeasons')]
    public function test_next_occurrence_of_each_season(TravelSeason $season, string $today, string $start, string $end): void
    {
        [$periodStart, $periodEnd] = SeasonPeriod::next($season, CarbonImmutable::parse($today.' 15:30:00'));

        $this->assertSame($start, $periodStart->toDateString());
        $this->assertSame($end, $periodEnd->toDateString());
    }

    public function test_running_season_starts_today(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Summer, CarbonImmutable::parse('2026-07-14 09:00:00'));

        $this->assertSame('2026-07-14', $start->toDateString());
        $this->assertSame('2026-08-31', $end->toDateString());
    }

    public function test_running_winter_in_january_starts_today_and_ends_in_february(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Winter, CarbonImmutable::parse('2027-01-20'));

        $this->assertSame('2027-01-20', $start->toDateString());
        $this->assertSame('2027-02-28', $end->toDateString());
    }

    public function test_last_day_of_a_season_is_still_that_season(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Autumn, CarbonImmutable::parse('2026-11-30 23:00:00'));

        $this->assertSame('2026-11-30', $start->toDateString());
        $this->assertSame('2026-11-30', $end->toDateString());
    }

    public function test_next_occurrence_ends_within_365_days(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Spring, CarbonImmutable::parse('2026-06-15'));

        $this->assertSame('2027-03-01', $start->toDateString());
        $this->assertSame('2027-05-31', $end->toDateString());

        [$start, $end] = SeasonPeriod::next(TravelSeason::Summer, CarbonImmutable::parse('2026-09-01'));

        $this->assertSame('2027-06-01', $start->toDateString());
        $this->assertSame('2027-08-31', $end->toDateString());

        [$start, $end] = SeasonPeriod::next(TravelSeason::Winter, CarbonImmutable::parse('2026-03-15'));

        $this->assertSame('2026-12-01', $start->toDateString());
        $this->assertSame('2027-02-28', $end->toDateString());
    }

    public function test_cap_cuts_a_season_that_reaches_beyond_one_year(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Summer, CarbonImmutable::parse('2026-09-01'), maxDays: 300);

        $this->assertSame('2027-06-01', $start->toDateString());
        $this->assertSame('2027-06-28', $end->toDateString());
    }

    public function test_dates_are_at_start_of_day(): void
    {
        [$start, $end] = SeasonPeriod::next(TravelSeason::Summer, CarbonImmutable::parse('2026-07-14 09:00:00'));

        $this->assertSame('00:00:00', $start->format('H:i:s'));
        $this->assertSame('00:00:00', $end->format('H:i:s'));
    }

    public function test_overview_has_no_period(): void
    {
        $this->assertNull(SeasonPeriod::next(TravelSeason::Overview, CarbonImmutable::parse('2026-07-14')));
    }
}
