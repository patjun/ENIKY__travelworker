<?php

namespace App\Enums;

/**
 * Availability of a tour in one language; unknown means it was never checked successfully.
 */
enum TourStatus: string
{
    case Active = 'active';
    case Unavailable = 'unavailable';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktiv',
            self::Unavailable => 'Nicht mehr angeboten',
            self::Unknown => 'Ungeprüft',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Unavailable => 'danger',
            self::Unknown => 'gray',
        };
    }
}
