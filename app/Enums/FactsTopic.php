<?php

namespace App\Enums;

/**
 * Topic of one cell in the facts bar; each attraction picks two or three in the „Fakten“ tab.
 */
enum FactsTopic: string
{
    case Address = 'address';
    case OpeningHours = 'opening_hours';
    case Admission = 'admission';
    case Transit = 'transit';
    case Contact = 'contact';
    case Rating = 'rating';
    case Accessibility = 'accessibility';

    public function label(): string
    {
        return match ($this) {
            self::Address => 'Adresse',
            self::OpeningHours => 'Öffnungszeiten',
            self::Admission => 'Eintritt',
            self::Transit => 'Anfahrt',
            self::Contact => 'Kontakt',
            self::Rating => 'Bewertung',
            self::Accessibility => 'Barrierefreiheit',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $topic) {
            $options[$topic->value] = $topic->label();
        }

        return $options;
    }
}
