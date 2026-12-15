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

    /**
     * Alpine x-init script for a wrapper around one map whose Leaflet scrollWheelZoom is off: Ctrl or Cmd
     * plus mouse wheel zooms around the centre like the zoom buttons (a trackpad pinch sends the same), a plain wheel scrolls the
     * page and briefly shows how to zoom. Wheel deltas are summed so a trackpad does not zoom per pixel.
     */
    public static function ctrlWheelZoomScript(string $hint = 'Zum Zoomen Strg bzw. ⌘ gedrückt halten und scrollen'): string
    {
        return '{ '
            ."const box = \$el.querySelector('[x-ref=map]'); "
            ."const hint = document.createElement('div'); "
            .'hint.textContent = '.json_encode($hint, JSON_UNESCAPED_UNICODE).'; '
            ."hint.style.cssText = 'position:absolute;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;padding:1rem;text-align:center;background:rgba(17,24,39,.5);color:#fff;font-size:15px;font-weight:600;pointer-events:none;opacity:0;transition:opacity .2s'; "
            .'box.appendChild(hint); '
            .'let hideHint = null; let wheelSum = 0; '
            ."box.addEventListener('wheel', (event) => { "
            .'const map = Alpine.$data(box.parentElement).map; '
            .'if (! map) { return } '
            .'if (event.ctrlKey || event.metaKey) { '
            .'event.preventDefault(); wheelSum += event.deltaY; '
            .'if (Math.abs(wheelSum) >= 60) { wheelSum < 0 ? map.zoomIn() : map.zoomOut(); wheelSum = 0 } '
            .'return } '
            ."hint.style.opacity = '1'; clearTimeout(hideHint); hideHint = setTimeout(() => { hint.style.opacity = '0' }, 1200) "
            .'}, { passive: false }) }';
    }
}
