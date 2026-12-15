<?php

namespace App\Filament\Support;

/**
 * Helpers for the dotswan map picker field.
 */
class MapPicker
{
    /**
     * Alpine x-init script for a wrapper around one map: the map picker removes its map while it is not
     * fully in view and rebuilds it only once it is, so the map would stay empty after opening its tab or
     * while scrolling towards it. This rebuilds it as soon as any part is visible.
     */
    public static function buildWhenVisibleScript(): string
    {
        return "const map = \$el.querySelector('[x-ref=map]'); "
            .'new IntersectionObserver((entries) => { '
            .'const picker = Alpine.$data(map.parentElement); '
            ."if (entries.at(-1).intersectionRatio > 0 && ! picker.map && map.classList.contains('leaflet-container')) { picker.createMap(map) } "
            .'}, { threshold: 0.01 }).observe(map)';
    }
}
