<?php

namespace App\Enums;

/**
 * State of the computed climate data of a place. Every computation sets ok or review; released is the editor's approval.
 */
enum ClimateStatus: string
{
    case None = 'none';
    case Ok = 'ok';
    case Review = 'review';
    case Released = 'released';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Keine Daten',
            self::Ok => 'OK',
            self::Review => 'Prüfen',
            self::Released => 'Freigegeben',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::None => 'gray',
            self::Ok, self::Released => 'success',
            self::Review => 'warning',
        };
    }

    /**
     * Whether the climate block may be sent to WordPress.
     */
    public function isPublishable(): bool
    {
        return $this === self::Ok || $this === self::Released;
    }
}
