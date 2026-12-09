<?php

namespace App\Enums;

/**
 * Monthly climate value that can be checked against a reference value.
 */
enum ClimateMetric: string
{
    case TempMax = 'temp_max';
    case TempMin = 'temp_min';
    case PrecipMm = 'precip_mm';
    case SeaTemp = 'sea_temp';

    public function label(): string
    {
        return match ($this) {
            self::TempMax => 'Höchstwert (°C)',
            self::TempMin => 'Tiefstwert (°C)',
            self::PrecipMm => 'Niederschlag (mm)',
            self::SeaTemp => 'Wassertemperatur (°C)',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $metric) {
            $options[$metric->value] = $metric->label();
        }

        return $options;
    }
}
