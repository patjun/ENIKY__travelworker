<?php

namespace Tests\Unit;

use App\Services\ClimateCalculator;
use Tests\TestCase;

class ClimateNormalsTest extends TestCase
{
    /**
     * @return array<string, array<string, float>>
     */
    private function januaryDays(int $year): array
    {
        $days = [];

        foreach (range(1, 31) as $day) {
            $days[sprintf('%d-01-%02d', $year, $day)] = [
                'temp_max' => 10.0 + ($day % 2),
                'temp_min' => 4.0,
                'precip_mm' => match ($day) {
                    1 => 1.0,
                    2 => 0.99,
                    3 => 20.0,
                    default => 0.0,
                },
            ];
        }

        return $days;
    }

    public function test_monthly_values_with_rain_day_threshold(): void
    {
        $monthly = (new ClimateCalculator)->monthlyValues($this->januaryDays(2025));

        $january = $monthly['2025-01'];
        $this->assertEqualsWithDelta(10.516, $january['temp_max'], 0.001);
        $this->assertEqualsWithDelta(4.0, $january['temp_min'], 0.001);
        $this->assertEqualsWithDelta(21.99, $january['precip_mm'], 0.001);
        $this->assertSame(2, $january['rain_days']);
        $this->assertArrayNotHasKey('sea_temp', $january);
    }

    public function test_a_month_counts_per_metric_only_with_every_day(): void
    {
        $days = $this->januaryDays(2025);
        unset($days['2025-01-17']['temp_max'], $days['2025-01-17']['temp_min']);

        $january = (new ClimateCalculator)->monthlyValues($days)['2025-01'];

        $this->assertArrayNotHasKey('temp_max', $january);
        $this->assertArrayNotHasKey('temp_min', $january);
        $this->assertEqualsWithDelta(21.99, $january['precip_mm'], 0.001);
    }

    public function test_reference_period_averages_the_years_and_counts_missing_years(): void
    {
        $monthly = [];

        foreach (range(1991, 2020) as $year) {
            if ($year === 1995) {
                continue;
            }

            $monthly["{$year}-01"] = [
                'temp_max' => $year < 2006 ? 10.0 : 11.0,
                'temp_min' => 4.04,
                'precip_mm' => 100.0,
                'rain_days' => $year % 2 === 0 ? 8 : 9,
            ];
        }

        $normals = (new ClimateCalculator)->periodNormals($monthly);
        $january = $normals['1991-2020'][0];

        $this->assertSame(1, $january['month']);
        $this->assertSame(1991, $january['year_from']);
        $this->assertSame(2020, $january['year_to']);
        $this->assertSame(10.5, $january['temp_max']);
        $this->assertSame(4.0, $january['temp_min']);
        $this->assertSame(100.0, $january['precip_mm']);
        $this->assertSame(8, $january['rain_days']);
        $this->assertNull($january['sea_temp']);
        $this->assertNull($january['sunshine_h']);
        $this->assertSame(['temp_max' => 1, 'temp_min' => 1, 'precip_mm' => 1, 'rain_days' => 1], $january['missing_years']);
        $this->assertCount(12, $normals['1991-2020']);
        $this->assertSame(30, $normals['1991-2020'][5]['missing_years']['temp_max']);
    }

    public function test_recent_period_uses_the_last_five_complete_years_per_month(): void
    {
        $monthly = [];

        foreach (range(2019, 2026) as $year) {
            foreach ([1, 9] as $month) {
                if ($year === 2026 && $month === 1) {
                    continue;
                }

                $monthly[sprintf('%d-%02d', $year, $month)] = [
                    'temp_max' => (float) $year - 2000,
                    'temp_min' => 1.0,
                    'precip_mm' => 10.0,
                    'rain_days' => 1,
                    'sea_temp' => 20.0,
                ];
            }
        }

        $recent = collect((new ClimateCalculator)->periodNormals($monthly)['recent'])->keyBy('month');

        $this->assertSame([1, 9], $recent->keys()->all());
        $this->assertSame([2021, 2025], [$recent[1]['year_from'], $recent[1]['year_to']]);
        $this->assertSame(23.0, $recent[1]['temp_max']);
        $this->assertSame([2022, 2026], [$recent[9]['year_from'], $recent[9]['year_to']]);
        $this->assertSame(24.0, $recent[9]['temp_max']);
        $this->assertSame(20.0, $recent[9]['sea_temp']);
        $this->assertSame(0, $recent[9]['missing_years']['sea_temp']);
    }
}
