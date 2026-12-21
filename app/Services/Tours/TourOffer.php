<?php

namespace App\Services\Tours;

use App\Enums\TourStatus;

/**
 * One tour as a provider describes it in one language, see C1 in docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md.
 *
 * Prices are only set in EUR; durationToMinutes is null for a fixed duration. The description is the provider's raw
 * plain text (D3); the page shows the edited description of the tour instead.
 */
final readonly class TourOffer
{
    public function __construct(
        public string $productCode,
        public string $language,
        public TourStatus $status,
        public ?string $title = null,
        public ?string $imageUrl = null,
        public ?float $rating = null,
        public ?int $reviewCount = null,
        public ?float $priceFrom = null,
        public ?string $currency = null,
        public ?int $durationFromMinutes = null,
        public ?int $durationToMinutes = null,
        public ?string $url = null,
        public ?string $translationSource = null,
        public ?string $description = null,
    ) {}

    /**
     * The provider no longer offers the tour in this language.
     */
    public static function unavailable(string $productCode, string $language): self
    {
        return new self($productCode, $language, TourStatus::Unavailable);
    }

    public function isActive(): bool
    {
        return $this->status === TourStatus::Active;
    }

    /**
     * Content stored in PlaceTour::content[language].
     *
     * @return array{product_code: string, title: ?string, image_url: ?string, rating: ?float, review_count: ?int, price_from: ?float, currency: ?string, duration_from_minutes: ?int, duration_to_minutes: ?int, url: ?string, translation_source: ?string, description: ?string}
     */
    public function toContent(): array
    {
        return [
            'product_code' => $this->productCode,
            'title' => $this->title,
            'image_url' => $this->imageUrl,
            'rating' => $this->rating,
            'review_count' => $this->reviewCount,
            'price_from' => $this->priceFrom,
            'currency' => $this->currency,
            'duration_from_minutes' => $this->durationFromMinutes,
            'duration_to_minutes' => $this->durationToMinutes,
            'url' => $this->url,
            'translation_source' => $this->translationSource,
            'description' => $this->description,
        ];
    }
}
