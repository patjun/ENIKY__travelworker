<?php

namespace App\Enums;

/**
 * How a tour was added: picked from a provider search or entered by hand (GetYourGuide without API).
 */
enum TourEntry: string
{
    case Api = 'api';
    case Manual = 'manual';
}
