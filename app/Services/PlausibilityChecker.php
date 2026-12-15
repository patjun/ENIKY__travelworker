<?php

namespace App\Services;

use App\Enums\ClimateStatus;
use App\Exceptions\ClimateDataException;

/**
 * Checks computed climate data before it may be published automatically (spec A3, review R3 and R7).
 */
class PlausibilityChecker
{
    private const TEMPERATURE_METRICS = ['temp_max', 'temp_min', 'sea_temp'];

    private const MAX_REFERENCE_TEMPERATURE_DELTA = 2.0;

    private const MAX_REFERENCE_PRECIPITATION_PERCENT = 25.0;

    private const MAX_RECENT_TEMPERATURE_DELTA = 3.0;

    private const MIN_RECENT_PRECIPITATION_FACTOR = 0.2;

    private const MAX_RECENT_PRECIPITATION_FACTOR = 5.0;

    private const MAX_MISSING_YEARS = 1;

    /**
     * Physical limits per daily value: [min, max].
     */
    private const PHYSICAL_LIMITS = [
        'temp_max' => [-40.0, 55.0],
        'temp_min' => [-40.0, 55.0],
        'precip_mm' => [0.0, 500.0],
        'sea_temp' => [-2.0, 35.0],
    ];

    private const MONTH_NAMES = [
        1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
        'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
    ];

    private const METRIC_NAMES = [
        'temp_max' => 'Höchstwert',
        'temp_min' => 'Tiefstwert',
        'precip_mm' => 'Niederschlag',
        'rain_days' => 'Regentage',
        'sea_temp' => 'Wassertemperatur',
    ];

    /**
     * @param  array{"1991-2020": list<array<string, mixed>>, recent: list<array<string, mixed>>}  $normals
     * @param  list<array{month: int, metric: string, value: float}>  $references
     * @return array{status: ClimateStatus, notes: list<string>}
     */
    public function check(array $normals, array $references): array
    {
        $reference = [];

        foreach ($normals['1991-2020'] as $normal) {
            $reference[$normal['month']] = $normal;
        }

        $notes = [
            ...$this->checkReferences($reference, $references),
            ...$this->checkMissingYears($normals),
            ...$this->checkRecent($reference, $normals['recent']),
        ];

        return [
            'status' => $notes === [] ? ClimateStatus::Ok : ClimateStatus::Review,
            'notes' => $notes,
        ];
    }

    /**
     * @param  array<string, array<string, float>>  $days
     */
    public function assertPhysicalLimits(array $days): void
    {
        foreach ($days as $date => $values) {
            foreach ($values as $metric => $value) {
                [$min, $max] = self::PHYSICAL_LIMITS[$metric] ?? [-INF, INF];

                if ($value < $min || $value > $max) {
                    throw new ClimateDataException(sprintf(
                        'Tageswert außerhalb der physikalischen Grenzen: %s %s = %.1f (erlaubt %.1f bis %.1f).',
                        $date,
                        self::METRIC_NAMES[$metric] ?? $metric,
                        $value,
                        $min,
                        $max,
                    ));
                }
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $reference
     * @param  list<array{month: int, metric: string, value: float}>  $references
     * @return list<string>
     */
    private function checkReferences(array $reference, array $references): array
    {
        if ($references === []) {
            return ['Keine Referenzwerte hinterlegt.'];
        }

        $notes = [];

        foreach ($references as ['month' => $month, 'metric' => $metric, 'value' => $expected]) {
            $computed = $reference[$month][$metric] ?? null;
            $label = self::MONTH_NAMES[$month].', '.(self::METRIC_NAMES[$metric] ?? $metric);

            if ($computed === null) {
                $notes[] = "{$label}: kein berechneter Wert 1991–2020 für den Referenzwert.";

                continue;
            }

            if (in_array($metric, self::TEMPERATURE_METRICS, true)) {
                $delta = round(abs($computed - $expected), 1);

                if ($delta > self::MAX_REFERENCE_TEMPERATURE_DELTA) {
                    $notes[] = sprintf('%s: 1991–2020 berechnet %.1f °C, Referenz %.1f °C (Abweichung %.1f °C).', $label, $computed, $expected, $delta);
                }

                continue;
            }

            if ($expected > 0) {
                $percent = round(abs($computed - $expected) / $expected * 100, 1);

                if ($percent > self::MAX_REFERENCE_PRECIPITATION_PERCENT) {
                    $notes[] = sprintf('%s: 1991–2020 berechnet %.1f mm, Referenz %.1f mm (Abweichung %.0f %%).', $label, $computed, $expected, $percent);
                }
            }
        }

        return $notes;
    }

    /**
     * @param  array{"1991-2020": list<array<string, mixed>>, recent: list<array<string, mixed>>}  $normals
     * @return list<string>
     */
    private function checkMissingYears(array $normals): array
    {
        $notes = [];

        foreach ($normals as $period => $months) {
            foreach ($months as $normal) {
                foreach ($normal['missing_years'] as $metric => $missing) {
                    if ($missing > self::MAX_MISSING_YEARS) {
                        $notes[] = sprintf(
                            '%s, %s (%d–%d): %d Jahrgänge fehlen.',
                            self::MONTH_NAMES[$normal['month']],
                            self::METRIC_NAMES[$metric] ?? $metric,
                            $normal['year_from'],
                            $normal['year_to'],
                            $missing,
                        );
                    }
                }
            }
        }

        return $notes;
    }

    /**
     * @param  array<int, array<string, mixed>>  $reference
     * @param  list<array<string, mixed>>  $recent
     * @return list<string>
     */
    private function checkRecent(array $reference, array $recent): array
    {
        $notes = [];

        foreach ($recent as $normal) {
            $base = $reference[$normal['month']];
            $label = sprintf('%s %d–%d', self::MONTH_NAMES[$normal['month']], $normal['year_from'], $normal['year_to']);

            foreach (self::TEMPERATURE_METRICS as $metric) {
                if ($normal[$metric] === null || $base[$metric] === null) {
                    continue;
                }

                $delta = round(abs($normal[$metric] - $base[$metric]), 1);

                if ($delta > self::MAX_RECENT_TEMPERATURE_DELTA) {
                    $notes[] = sprintf('%s, %s: %.1f °C statt %.1f °C 1991–2020.', $label, self::METRIC_NAMES[$metric], $normal[$metric], $base[$metric]);
                }
            }

            if ($normal['precip_mm'] !== null && $base['precip_mm'] !== null && $base['precip_mm'] > 0) {
                $factor = $normal['precip_mm'] / $base['precip_mm'];

                if ($factor < self::MIN_RECENT_PRECIPITATION_FACTOR || $factor > self::MAX_RECENT_PRECIPITATION_FACTOR) {
                    $notes[] = sprintf('%s, Niederschlag: %.1f mm statt %.1f mm 1991–2020.', $label, $normal['precip_mm'], $base['precip_mm']);
                }
            }
        }

        return $notes;
    }
}
