<?php

namespace App\Enums;

/**
 * Tour provider a chosen tour comes from.
 */
enum TourProvider: string
{
    case Viator = 'viator';
    case Gyg = 'gyg';

    public function label(): string
    {
        return match ($this) {
            self::Viator => 'Viator',
            self::Gyg => 'GetYourGuide',
        };
    }
}
