<?php

namespace Tests\Unit;

use App\Enums\TourStatus;
use App\Services\Tours\TourOffer;
use Tests\TestCase;

class TourOfferTest extends TestCase
{
    public function test_to_content_contains_every_field_except_status_and_language(): void
    {
        $offer = new TourOffer(
            productCode: '245539P11',
            language: 'de',
            status: TourStatus::Active,
            title: 'Korfu-Stadt: Dunkle Mythen und Legenden-Tour',
            imageUrl: 'https://hare-media-cdn.tripadvisor.com/media/a.jpg',
            rating: 5.0,
            reviewCount: 36,
            priceFrom: 40.0,
            currency: 'EUR',
            durationFromMinutes: 120,
            durationToMinutes: null,
            url: 'https://www.viator.com/de-DE/tours/x/d4279-245539P11',
            translationSource: 'MACHINE',
            description: "Erster Absatz\n\nZweiter Absatz",
        );

        $this->assertSame([
            'product_code' => '245539P11',
            'title' => 'Korfu-Stadt: Dunkle Mythen und Legenden-Tour',
            'image_url' => 'https://hare-media-cdn.tripadvisor.com/media/a.jpg',
            'rating' => 5.0,
            'review_count' => 36,
            'price_from' => 40.0,
            'currency' => 'EUR',
            'duration_from_minutes' => 120,
            'duration_to_minutes' => null,
            'url' => 'https://www.viator.com/de-DE/tours/x/d4279-245539P11',
            'translation_source' => 'MACHINE',
            'description' => "Erster Absatz\n\nZweiter Absatz",
        ], $offer->toContent());
    }

    public function test_unavailable_offer_has_only_code_language_and_status(): void
    {
        $offer = TourOffer::unavailable('245539P11', 'en');

        $this->assertSame('245539P11', $offer->productCode);
        $this->assertSame('en', $offer->language);
        $this->assertSame(TourStatus::Unavailable, $offer->status);
        $this->assertFalse($offer->isActive());
        $this->assertNull($offer->title);
        $this->assertNull($offer->url);
    }
}
