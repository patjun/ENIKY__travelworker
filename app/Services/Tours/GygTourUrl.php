<?php

namespace App\Services\Tours;

/**
 * Tour addresses of hand-entered GetYourGuide tours (M1): https on www.getyourguide.de (DE) or .com (EN), path ending in
 * -t{digits} with an optional trailing slash. The digits are the product code.
 */
final class GygTourUrl
{
    public const HOSTS = ['de' => 'www.getyourguide.de', 'en' => 'www.getyourguide.com'];

    /**
     * German validation message for an invalid address, null when the address is valid.
     */
    public static function problem(string $url, string $language): ?string
    {
        $host = self::HOSTS[$language];
        $parts = parse_url(trim($url));

        if ($parts === false || ($parts['scheme'] ?? null) !== 'https') {
            return 'Die Adresse muss mit https:// beginnen.';
        }

        if (strtolower($parts['host'] ?? '') !== $host) {
            return "Bitte eine Adresse auf {$host} angeben.";
        }

        if (preg_match('~-t\d+/?$~', $parts['path'] ?? '') !== 1) {
            return 'Die Adresse enthält keine Tour-Nummer (…-t123456/).';
        }

        return null;
    }

    /**
     * The digits after -t, or null when the address is invalid.
     */
    public static function productCode(string $url, string $language): ?string
    {
        if (self::problem($url, $language) !== null) {
            return null;
        }

        preg_match('~-t(\d+)/?$~', (string) parse_url(trim($url), PHP_URL_PATH), $matches);

        return $matches[1];
    }

    /**
     * The address without query and fragment, so partner parameters are only added by the renderer (M2).
     */
    public static function normalize(string $url): string
    {
        $parts = parse_url(trim($url));

        return 'https://'.strtolower($parts['host'] ?? '').($parts['path'] ?? '');
    }
}
