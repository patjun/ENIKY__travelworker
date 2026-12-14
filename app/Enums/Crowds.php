<?php

namespace App\Enums;

/**
 * How crowded a place is in a month; the values are part of the data contract with the plugin.
 */
enum Crowds: string
{
    case Quiet = 'ruhig';
    case Moderate = 'mittel';
    case Busy = 'voll';

    public function label(): string
    {
        return match ($this) {
            self::Quiet => 'Ruhig',
            self::Moderate => 'Mittel',
            self::Busy => 'Voll',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $crowds) {
            $options[$crowds->value] = $crowds->label();
        }

        return $options;
    }
}
