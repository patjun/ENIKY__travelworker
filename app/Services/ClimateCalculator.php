<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns hourly ERA5 values into local daily values, monthly values and period normals.
 *
 * Rules are described in docs/superpowers/specs/2026-12-09-reisezeit-design.md (A3).
 */
class ClimateCalculator
{
    private const KELVIN = 273.15;

    private const RAIN_DAY_MM = 1.0;

    public const REFERENCE_FROM = 1991;

    public const REFERENCE_TO = 2020;

    private const RECENT_YEARS = 5;

    /**
     * Daily values per local date. A metric is only present when every hour of the local day has a value.
     *
     * @param  iterable<array{0: int, 1: string, 2: float|null}>  $hourly  UTC timestamp, variable, raw value
     * @return array<string, array{temp_max?: float, temp_min?: float, precip_mm?: float, sea_temp?: float}>
     */
    public function dailyValues(iterable $hourly, string $timezone): array
    {
        $zone = new DateTimeZone($timezone);

        /** @var array<string, array<string, array{count: int, nulls: int, sum: float, min: float, max: float}>> $buckets */
        $buckets = [];

        foreach ($hourly as [$timestamp, $variable, $value]) {
            if (! in_array($variable, ['t2m', 'tp', 'sst'], true)) {
                continue;
            }

            $hourStart = $variable === 'tp' ? $timestamp - 3600 : $timestamp;
            $date = (new DateTimeImmutable('@'.$hourStart))->setTimezone($zone)->format('Y-m-d');
            $bucket = $buckets[$date][$variable] ?? ['count' => 0, 'nulls' => 0, 'sum' => 0.0, 'min' => INF, 'max' => -INF];

            $bucket['count']++;

            if ($value === null) {
                $bucket['nulls']++;
            } else {
                $bucket['sum'] += $value;
                $bucket['min'] = min($bucket['min'], $value);
                $bucket['max'] = max($bucket['max'], $value);
            }

            $buckets[$date][$variable] = $bucket;
        }

        ksort($buckets);
        $days = [];

        foreach ($buckets as $date => $variables) {
            $hoursInDay = $this->hoursInLocalDay($date, $zone);
            $day = [];

            foreach ($variables as $variable => $bucket) {
                if ($bucket['count'] !== $hoursInDay || $bucket['nulls'] > 0) {
                    continue;
                }

                match ($variable) {
                    't2m' => $day += [
                        'temp_max' => $bucket['max'] - self::KELVIN,
                        'temp_min' => $bucket['min'] - self::KELVIN,
                    ],
                    'tp' => $day['precip_mm'] = max(0.0, $bucket['sum'] * 1000),
                    'sst' => $day['sea_temp'] = $bucket['sum'] / $bucket['count'] - self::KELVIN,
                };
            }

            if ($day !== []) {
                $days[$date] = $day;
            }
        }

        return $days;
    }

    /**
     * Monthly values per "Y-m". A metric is only present when every day of the month has it.
     *
     * @param  array<string, array<string, float>>  $days  daily values per "Y-m-d"
     * @return array<string, array{temp_max?: float, temp_min?: float, precip_mm?: float, rain_days?: int, sea_temp?: float}>
     */
    public function monthlyValues(array $days): array
    {
        /** @var array<string, array<string, list<float>>> $byMonth */
        $byMonth = [];

        foreach ($days as $date => $values) {
            foreach ($values as $metric => $value) {
                $byMonth[substr($date, 0, 7)][$metric][] = $value;
            }
        }

        ksort($byMonth);
        $monthly = [];

        foreach ($byMonth as $yearMonth => $metrics) {
            $daysInMonth = (int) (new DateTimeImmutable($yearMonth.'-01'))->format('t');
            $month = [];

            foreach ($metrics as $metric => $values) {
                if (count($values) !== $daysInMonth) {
                    continue;
                }

                if ($metric === 'precip_mm') {
                    $month['precip_mm'] = array_sum($values);
                    $month['rain_days'] = count(array_filter($values, fn (float $value): bool => $value >= self::RAIN_DAY_MM));
                } else {
                    $month[$metric] = array_sum($values) / $daysInMonth;
                }
            }

            if ($month !== []) {
                $monthly[$yearMonth] = $month;
            }
        }

        return $monthly;
    }

    /**
     * Normals for the reference period 1991–2020 (all twelve months) and the rolling recent period:
     * per month the last five years up to the latest year in which that month is complete.
     *
     * @param  array<string, array<string, float|int>>  $monthly  monthly values per "Y-m"
     * @return array{"1991-2020": list<array<string, mixed>>, recent: list<array<string, mixed>>}
     */
    public function periodNormals(array $monthly): array
    {
        $hasSeaData = false;

        foreach ($monthly as $values) {
            $hasSeaData = $hasSeaData || isset($values['sea_temp']);
        }

        $reference = [];
        $recent = [];

        foreach (range(1, 12) as $month) {
            $reference[] = $this->normal($monthly, $month, self::REFERENCE_FROM, self::REFERENCE_TO, $hasSeaData);

            $completeYears = [];

            foreach ($monthly as $yearMonth => $values) {
                if ((int) substr($yearMonth, 5, 2) === $month && isset($values['temp_max'])) {
                    $completeYears[] = (int) substr($yearMonth, 0, 4);
                }
            }

            if ($completeYears !== []) {
                $lastYear = max($completeYears);
                $recent[] = $this->normal($monthly, $month, $lastYear - self::RECENT_YEARS + 1, $lastYear, $hasSeaData);
            }
        }

        return ['1991-2020' => $reference, 'recent' => $recent];
    }

    /**
     * @param  array<string, array<string, float|int>>  $monthly
     * @return array<string, mixed>
     */
    private function normal(array $monthly, int $month, int $yearFrom, int $yearTo, bool $hasSeaData): array
    {
        $metrics = ['temp_max', 'temp_min', 'precip_mm', 'rain_days'];

        if ($hasSeaData) {
            $metrics[] = 'sea_temp';
        }

        $normal = [
            'month' => $month,
            'year_from' => $yearFrom,
            'year_to' => $yearTo,
            'temp_max' => null,
            'temp_min' => null,
            'precip_mm' => null,
            'rain_days' => null,
            'sea_temp' => null,
            'sunshine_h' => null,
            'missing_years' => [],
        ];

        foreach ($metrics as $metric) {
            $values = [];

            foreach (range($yearFrom, $yearTo) as $year) {
                $value = $monthly[sprintf('%d-%02d', $year, $month)][$metric] ?? null;

                if ($value !== null) {
                    $values[] = $value;
                }
            }

            $normal['missing_years'][$metric] = $yearTo - $yearFrom + 1 - count($values);

            if ($values !== []) {
                $mean = array_sum($values) / count($values);
                $normal[$metric] = $metric === 'rain_days' ? (int) round($mean) : round($mean, 1);
            }
        }

        return $normal;
    }

    private function hoursInLocalDay(string $date, DateTimeZone $zone): int
    {
        $start = new DateTimeImmutable($date.' 00:00:00', $zone);

        return intdiv($start->modify('+1 day')->getTimestamp() - $start->getTimestamp(), 3600);
    }
}
