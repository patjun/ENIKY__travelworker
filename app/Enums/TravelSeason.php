<?php

namespace App\Enums;

/**
 * The five travel season pages of a place; the values are the season keys of the data contract with WordPress.
 */
enum TravelSeason: string
{
    case Overview = 'overview';
    case Spring = 'spring';
    case Summer = 'summer';
    case Autumn = 'autumn';
    case Winter = 'winter';

    public function label(): string
    {
        return match ($this) {
            self::Overview => 'Übersicht',
            self::Spring => 'Frühling',
            self::Summer => 'Sommer',
            self::Autumn => 'Herbst',
            self::Winter => 'Winter',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $season): string => $season->value, self::cases());
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $season) {
            $options[$season->value] = $season->label();
        }

        return $options;
    }
}
