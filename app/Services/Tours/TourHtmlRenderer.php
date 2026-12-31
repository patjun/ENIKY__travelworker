<?php

namespace App\Services\Tours;

use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Models\Place;
use App\Models\PlaceTour;
use Illuminate\Support\Collection;

/**
 * Renders the tour cards of one season page in one language (C4, M2), from the tours placed there (D84, D85). Only the card articles: eniky-travel wraps them in its own
 * section, heading and card grid and prints the affiliate notice itself.
 *
 * German texts are fixed here, English comes from lang/en/tours.php. Partner links are built only here (D62).
 */
class TourHtmlRenderer
{
    public const SHOWN_TOURS = 3;

    private const GYG_PRODUCT_HOSTS = GetYourGuideClient::PRODUCT_HOSTS;

    private const ENCODED_CAMPAIGN_PLACEHOLDER = '%7Bet_campaign%7D';

    private const IMAGE_WIDTH = 720;

    private const IMAGE_HEIGHT = 480;

    private const GERMAN = [
        'duration' => 'Dauer',
        'rating' => 'Bewertung',
        'rating_value' => ':rating von 5',
        'rating_with_one_review' => ':rating von 5 (:reviews Bewertung)',
        'rating_with_reviews' => ':rating von 5 (:reviews Bewertungen)',
        'minutes' => ':minutes Min.',
        'hours' => ':hours Std.',
        'hours_minutes' => ':hours Std. :minutes Min.',
        'hour_range' => ':from–:to Std.',
        'duration_range' => ':from – :to',
        'price' => 'ab :price € pro Person',
        'view' => 'Tour ansehen*',
    ];

    /**
     * Cards of the shown tours, one line per card, or null when no card remains.
     */
    public function render(Place $place, TravelSeason $season, string $language): ?string
    {
        $place->loadMissing('tours.slots');

        $cards = $this->shownTours($place->tours, $season, $language)
            ->map(fn (PlaceTour $tour): string => $this->card($tour, $language));

        return $cards->isEmpty() ? null : $cards->implode("\n");
    }

    /**
     * The tours a page shows in the language: the first three of the renderable tours, by their position there.
     *
     * @param  Collection<int, PlaceTour>  $tours
     * @return Collection<int, PlaceTour>
     */
    public function shownTours(Collection $tours, TravelSeason $season, string $language): Collection
    {
        return $this->renderableTours($tours, $season, $language)->take(self::SHOWN_TOURS)->values();
    }

    /**
     * Tours placed on the page in the language that are active there and can be linked, so they get a card; ordered
     * by their position on that page, then by id.
     *
     * @param  Collection<int, PlaceTour>  $tours
     * @return Collection<int, PlaceTour>
     */
    public function renderableTours(Collection $tours, TravelSeason $season, string $language): Collection
    {
        return $tours
            ->filter(fn (PlaceTour $tour): bool => $tour->isOn($season, $language)
                && $tour->statusFor($language) === TourStatus::Active
                && $this->titleAndLink($tour, $language) !== null)
            ->sort(fn (PlaceTour $a, PlaceTour $b): int => [$a->slotPosition($season, $language), $a->id] <=> [$b->slotPosition($season, $language), $b->id])
            ->values();
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function titleAndLink(PlaceTour $tour, string $language): ?array
    {
        $content = $tour->contentFor($language);
        $title = is_string($content['title'] ?? null) ? trim($content['title']) : '';
        $url = $this->link($tour->provider, $content['url'] ?? null);

        return $title === '' || $url === null ? null : [$title, $url];
    }

    /**
     * Card of a renderable tour.
     */
    private function card(PlaceTour $tour, string $language): string
    {
        $content = $tour->contentFor($language);
        [$title, $url] = $this->titleAndLink($tour, $language);

        $facts = '';
        $duration = $this->duration($content['duration_from_minutes'] ?? null, $content['duration_to_minutes'] ?? null, $language);
        $rating = $this->rating($content['rating'] ?? null, $content['review_count'] ?? null, $language);

        if ($duration !== null) {
            $facts .= '<dt>'.e($this->text('duration', [], $language)).'</dt><dd>'.e($duration).'</dd>';
        }

        if ($rating !== null) {
            $facts .= '<dt>'.e($this->text('rating', [], $language)).'</dt><dd>'.e($rating).'</dd>';
        }

        $price = $this->price($content['price_from'] ?? null, $content['currency'] ?? null, $language);
        $description = TourDescription::sanitize($tour->descriptionFor($language));
        $image = $this->imageUrl($content['image_url'] ?? null);

        return '<article class="et-rz-card">'
            .($image !== null
                ? '<div class="et-rz-card__media"><img class="et-rz-card__image" src="'.e($image).'" alt="'.e($title).'" loading="lazy" width="'.self::IMAGE_WIDTH.'" height="'.self::IMAGE_HEIGHT.'"></div>'
                : '')
            .'<div class="et-rz-card__body">'
            .'<p class="et-rz-card__meta"><span class="et-rz-card__badge">'.e($tour->provider->label()).'</span></p>'
            .'<h3 class="et-rz-card__title">'.e($title).'</h3>'
            .($description !== null ? '<div class="et-rz-card__description">'.$description.'</div>' : '')
            .($facts !== '' ? '<dl class="et-rz-card__facts">'.$facts.'</dl>' : '')
            .'<p class="et-rz-card__footer">'
            .($price !== null ? '<span class="et-rz-card__price">'.e($price).'</span>' : '')
            .'<a class="et-rz-button" href="'.e($url).'" rel="sponsored nofollow noopener" target="_blank">'.e($this->text('view', [], $language)).'</a>'
            .'</p></div></article>';
    }

    /**
     * Partner link with the literal {et_campaign} placeholder, or null when the stored URL may not be linked.
     */
    private function link(TourProvider $provider, mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        return match ($provider) {
            TourProvider::Viator => $this->viatorLink($url),
            TourProvider::Gyg => $this->gygLink($url),
        };
    }

    private function viatorLink(string $url): ?string
    {
        $hosts = [ViatorClient::PRODUCT_HOST];

        if (parse_url((string) config('services.viator.base_url'), PHP_URL_HOST) === ViatorClient::SANDBOX_API_HOST) {
            $hosts[] = ViatorClient::SANDBOX_PRODUCT_HOST;
        }

        if (! $this->isHttpsOnHost($url, $hosts)) {
            return null;
        }

        return str_ireplace(self::ENCODED_CAMPAIGN_PLACEHOLDER, ViatorClient::CAMPAIGN_PLACEHOLDER, $url);
    }

    private function gygLink(string $url): ?string
    {
        $partnerId = (string) config('services.gyg.partner_id');

        if ($partnerId === '' || ! $this->isHttpsOnHost($url, self::GYG_PRODUCT_HOSTS)) {
            return null;
        }

        [$withoutFragment, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $partnerQuery = 'partner_id='.rawurlencode($partnerId).'&utm_medium=online_publisher&cmp='.ViatorClient::CAMPAIGN_PLACEHOLDER;
        $separator = str_contains($withoutFragment, '?') ? '&' : '?';

        return $withoutFragment.$separator.$partnerQuery.($fragment !== null ? '#'.$fragment : '');
    }

    /**
     * Provider image only when images are allowed (O11) and it comes from the Viator image host.
     */
    private function imageUrl(mixed $url): ?string
    {
        if (! config('services.tours.show_images') || ! is_string($url) || ! $this->isHttpsOnHost($url, [ViatorClient::IMAGE_HOST])) {
            return null;
        }

        return $url;
    }

    /**
     * @param  list<string>  $hosts
     */
    private function isHttpsOnHost(string $url, array $hosts): bool
    {
        $parts = parse_url($url);

        return $parts !== false && ($parts['scheme'] ?? null) === 'https' && in_array($parts['host'] ?? null, $hosts, true);
    }

    private function duration(mixed $fromMinutes, mixed $toMinutes, string $language): ?string
    {
        if (! is_int($fromMinutes) || $fromMinutes <= 0) {
            return null;
        }

        if (! is_int($toMinutes) || $toMinutes <= $fromMinutes) {
            return $this->minutes($fromMinutes, $language);
        }

        if ($fromMinutes % 60 === 0 && $toMinutes % 60 === 0) {
            return $this->text('hour_range', ['from' => intdiv($fromMinutes, 60), 'to' => intdiv($toMinutes, 60)], $language);
        }

        return $this->text('duration_range', [
            'from' => $this->minutes($fromMinutes, $language),
            'to' => $this->minutes($toMinutes, $language),
        ], $language);
    }

    private function minutes(int $totalMinutes, string $language): string
    {
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;

        return match (true) {
            $hours === 0 => $this->text('minutes', ['minutes' => $minutes], $language),
            $minutes === 0 => $this->text('hours', ['hours' => $hours], $language),
            default => $this->text('hours_minutes', ['hours' => $hours, 'minutes' => $minutes], $language),
        };
    }

    /**
     * Average and count exactly as delivered (R10), the average with at most two decimals.
     */
    private function rating(mixed $rating, mixed $reviewCount, string $language): ?string
    {
        if (! is_int($rating) && ! is_float($rating)) {
            return null;
        }

        $decimalSeparator = $language === 'en' ? '.' : ',';
        $average = rtrim(rtrim(number_format((float) $rating, 2, $decimalSeparator, ''), '0'), $decimalSeparator);

        if (! is_int($reviewCount) || $reviewCount < 1) {
            return $this->text('rating_value', ['rating' => $average], $language);
        }

        return $this->text($reviewCount === 1 ? 'rating_with_one_review' : 'rating_with_reviews', [
            'rating' => $average,
            'reviews' => $this->wholeNumber($reviewCount, $language),
        ], $language);
    }

    /**
     * Price in whole euros, rounded half up (D53); only for EUR.
     */
    private function price(mixed $priceFrom, mixed $currency, string $language): ?string
    {
        if ((! is_int($priceFrom) && ! is_float($priceFrom)) || $currency !== 'EUR') {
            return null;
        }

        return $this->text('price', ['price' => $this->wholeNumber((int) round($priceFrom), $language)], $language);
    }

    private function wholeNumber(int $number, string $language): string
    {
        return number_format($number, 0, '', $language === 'en' ? ',' : '.');
    }

    /**
     * @param  array<string, int|string>  $replace
     */
    private function text(string $key, array $replace, string $language): string
    {
        if ($language === 'en') {
            return __('tours.'.$key, $replace, 'en');
        }

        $text = self::GERMAN[$key];

        foreach ($replace as $name => $value) {
            $text = str_replace(':'.$name, (string) $value, $text);
        }

        return $text;
    }
}
