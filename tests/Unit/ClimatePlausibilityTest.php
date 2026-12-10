<?php

namespace Tests\Unit;

use App\Enums\ClimateStatus;
use App\Exceptions\ClimateDataException;
use App\Services\PlausibilityChecker;
use Tests\TestCase;

class ClimatePlausibilityTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function normal(int $month, int $yearFrom, int $yearTo, array $overrides = []): array
    {
        return array_merge([
            'month' => $month,
            'year_from' => $yearFrom,
            'year_to' => $yearTo,
            'temp_max' => 30.0,
            'temp_min' => 20.0,
            'precip_mm' => 100.0,
            'rain_days' => 5,
            'sea_temp' => 25.0,
            'sunshine_h' => null,
            'missing_years' => ['temp_max' => 0, 'temp_min' => 0, 'precip_mm' => 0, 'rain_days' => 0, 'sea_temp' => 0],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $august
     * @param  array<string, mixed>  $recentAugust
     * @return array{"1991-2020": list<array<string, mixed>>, recent: list<array<string, mixed>>}
     */
    private function normals(array $august = [], array $recentAugust = []): array
    {
        $reference = [];
        $recent = [];

        foreach (range(1, 12) as $month) {
            $reference[] = $this->normal($month, 1991, 2020, $month === 8 ? $august : []);
            $recent[] = $this->normal($month, 2021, 2025, $month === 8 ? $recentAugust : []);
        }

        return ['1991-2020' => $reference, 'recent' => $recent];
    }

    /**
     * @return list<array{month: int, metric: string, value: float}>
     */
    private function references(float $tempMax = 30.0, float $precip = 100.0): array
    {
        return [
            ['month' => 8, 'metric' => 'temp_max', 'value' => $tempMax],
            ['month' => 8, 'metric' => 'precip_mm', 'value' => $precip],
        ];
    }

    public function test_values_matching_the_references_are_ok(): void
    {
        $result = (new PlausibilityChecker)->check($this->normals(), $this->references());

        $this->assertSame(ClimateStatus::Ok, $result['status']);
        $this->assertSame([], $result['notes']);
    }

    public function test_without_references_the_status_is_review(): void
    {
        $result = (new PlausibilityChecker)->check($this->normals(), []);

        $this->assertSame(ClimateStatus::Review, $result['status']);
        $this->assertSame(['Keine Referenzwerte hinterlegt.'], $result['notes']);
    }

    public function test_temperature_may_differ_from_the_reference_by_two_degrees(): void
    {
        $checker = new PlausibilityChecker;

        $this->assertSame(ClimateStatus::Ok, $checker->check($this->normals(), $this->references(tempMax: 32.0))['status']);

        $result = $checker->check($this->normals(), $this->references(tempMax: 32.1));
        $this->assertSame(ClimateStatus::Review, $result['status']);
        $this->assertStringContainsString('August', $result['notes'][0]);
    }

    public function test_precipitation_may_differ_from_the_reference_by_25_percent(): void
    {
        $checker = new PlausibilityChecker;

        $this->assertSame(ClimateStatus::Ok, $checker->check($this->normals(['precip_mm' => 125.0], ['precip_mm' => 125.0]), $this->references())['status']);
        $this->assertSame(ClimateStatus::Review, $checker->check($this->normals(['precip_mm' => 126.0], ['precip_mm' => 126.0]), $this->references())['status']);
    }

    public function test_more_than_one_missing_year_needs_review(): void
    {
        $checker = new PlausibilityChecker;
        $missing = fn (int $years): array => ['missing_years' => ['temp_max' => $years, 'temp_min' => 0, 'precip_mm' => 0, 'rain_days' => 0, 'sea_temp' => 0]];

        $this->assertSame(ClimateStatus::Ok, $checker->check($this->normals($missing(1)), $this->references())['status']);
        $this->assertSame(ClimateStatus::Review, $checker->check($this->normals(recentAugust: $missing(2)), $this->references())['status']);
    }

    public function test_recent_temperature_may_differ_from_the_reference_period_by_three_degrees(): void
    {
        $checker = new PlausibilityChecker;

        $this->assertSame(ClimateStatus::Ok, $checker->check($this->normals(recentAugust: ['temp_min' => 23.0]), $this->references())['status']);
        $this->assertSame(ClimateStatus::Review, $checker->check($this->normals(recentAugust: ['temp_min' => 23.1]), $this->references())['status']);
    }

    public function test_recent_precipitation_must_stay_within_factor_point_two_to_five(): void
    {
        $checker = new PlausibilityChecker;
        $status = fn (float $recent): ClimateStatus => $checker->check($this->normals(recentAugust: ['precip_mm' => $recent]), $this->references())['status'];

        $this->assertSame(ClimateStatus::Ok, $status(20.0));
        $this->assertSame(ClimateStatus::Review, $status(19.0));
        $this->assertSame(ClimateStatus::Ok, $status(500.0));
        $this->assertSame(ClimateStatus::Review, $status(510.0));
    }

    public function test_daily_values_within_physical_limits_pass(): void
    {
        (new PlausibilityChecker)->assertPhysicalLimits([
            '2025-08-01' => ['temp_max' => 55.0, 'temp_min' => -40.0, 'precip_mm' => 500.0, 'sea_temp' => 35.0],
            '2025-08-02' => ['sea_temp' => -2.0, 'precip_mm' => 0.0],
        ]);

        $this->addToAssertionCount(1);
    }

    public function test_daily_values_outside_physical_limits_fail(): void
    {
        $this->expectException(ClimateDataException::class);
        $this->expectExceptionMessage('2025-08-02');

        (new PlausibilityChecker)->assertPhysicalLimits([
            '2025-08-01' => ['temp_max' => 40.0],
            '2025-08-02' => ['precip_mm' => 500.1],
        ]);
    }
}
