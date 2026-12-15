<?php

namespace Tests\Unit;

use App\Services\ClimateCalculator;
use App\Services\Era5CsvReader;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;
use ZipArchive;

class ClimateDailyValuesTest extends TestCase
{
    private const ATHENS = 'Europe/Athens';

    /**
     * Hourly values for one variable, starting at the given UTC time.
     *
     * @param  callable(int): (float|null)  $value
     * @return list<array{0: int, 1: string, 2: float|null}>
     */
    private function hours(string $variable, string $startUtc, int $count, callable $value): array
    {
        $start = (new DateTimeImmutable($startUtc, new DateTimeZone('UTC')))->getTimestamp();
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $rows[] = [$start + $i * 3600, $variable, $value($i)];
        }

        return $rows;
    }

    public function test_temperatures_are_grouped_by_local_day_and_converted_to_celsius(): void
    {
        $hourly = $this->hours('t2m', '2025-01-14 22:00:00', 26, fn (int $i): float => 273.15 + $i);

        $days = (new ClimateCalculator)->dailyValues($hourly, self::ATHENS);

        $this->assertSame(['2025-01-15'], array_keys($days));
        $this->assertEqualsWithDelta(0.0, $days['2025-01-15']['temp_min'], 0.001);
        $this->assertEqualsWithDelta(23.0, $days['2025-01-15']['temp_max'], 0.001);
    }

    public function test_precipitation_at_time_t_belongs_to_the_hour_before(): void
    {
        $hourly = [
            ...$this->hours('tp', '2025-01-14 22:00:00', 1, fn (): float => 0.01),
            ...$this->hours('tp', '2025-01-14 23:00:00', 24, fn (): float => 0.0001),
        ];

        $days = (new ClimateCalculator)->dailyValues($hourly, self::ATHENS);

        $this->assertSame(['2025-01-15'], array_keys($days));
        $this->assertEqualsWithDelta(2.4, $days['2025-01-15']['precip_mm'], 0.0001);
    }

    public function test_days_with_daylight_saving_changes_need_23_or_25_hours(): void
    {
        $hourly = [
            ...$this->hours('t2m', '2025-03-29 22:00:00', 23, fn (): float => 283.15),
            ...$this->hours('t2m', '2025-10-25 21:00:00', 25, fn (): float => 288.15),
        ];

        $days = (new ClimateCalculator)->dailyValues($hourly, self::ATHENS);

        $this->assertSame(['2025-03-30', '2025-10-26'], array_keys($days));
    }

    public function test_a_day_with_a_missing_hour_is_left_out(): void
    {
        $hourly = $this->hours('t2m', '2025-01-14 22:00:00', 24, fn (): float => 283.15);
        unset($hourly[5]);

        $this->assertSame([], (new ClimateCalculator)->dailyValues($hourly, self::ATHENS));
    }

    public function test_sea_temperature_is_the_daily_mean_and_empty_values_give_none(): void
    {
        $hourly = [
            ...$this->hours('sst', '2025-01-14 22:00:00', 24, fn (int $i): float => $i < 12 ? 290.15 : 291.15),
            ...$this->hours('sst', '2025-01-15 22:00:00', 24, fn (): ?float => null),
        ];

        $days = (new ClimateCalculator)->dailyValues($hourly, self::ATHENS);

        $this->assertSame(['2025-01-15'], array_keys($days));
        $this->assertEqualsWithDelta(17.5, $days['2025-01-15']['sea_temp'], 0.001);
        $this->assertArrayNotHasKey('temp_max', $days['2025-01-15']);
    }

    public function test_reader_reads_every_csv_in_the_zip_by_column_name(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'era5').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('temperature.csv', "valid_time,t2m,latitude,longitude\n2025-01-01 00:00:00,285.5,39.6,19.9\n2025-01-01 01:00:00,284.5,39.6,19.9\n");
        $zip->addFromString('sea.csv', "valid_time,t2m,sst,tp,latitude,longitude\n2025-01-01 00:00:00,280.0,,0.0,39.5,20.0\n");
        $zip->close();

        $rows = iterator_to_array((new Era5CsvReader)->read($path), false);
        unlink($path);

        $midnight = (new DateTimeImmutable('2025-01-01 00:00:00', new DateTimeZone('UTC')))->getTimestamp();
        $this->assertEqualsCanonicalizing([
            [$midnight, 't2m', 285.5],
            [$midnight + 3600, 't2m', 284.5],
            [$midnight, 't2m', 280.0],
            [$midnight, 'sst', null],
            [$midnight, 'tp', 0.0],
        ], $rows);
    }
}
