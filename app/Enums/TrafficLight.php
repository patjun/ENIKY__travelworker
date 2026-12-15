<?php

namespace App\Enums;

/**
 * Rating of a month for weather or swimming, shown as a traffic light on the travel season pages.
 */
enum TrafficLight: string
{
    case Green = 'green';
    case Yellow = 'yellow';
    case Red = 'red';

    public function label(): string
    {
        return match ($this) {
            self::Green => 'Grün',
            self::Yellow => 'Gelb',
            self::Red => 'Rot',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $light) {
            $options[$light->value] = $light->label();
        }

        return $options;
    }
}
