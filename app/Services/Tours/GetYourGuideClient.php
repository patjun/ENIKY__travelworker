<?php

namespace App\Services\Tours;

use App\Enums\TourStatus;
use App\Exceptions\TourProviderException;
use App\Models\Place;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Client for the GetYourGuide Partner API; off until GYG_ACCESS_TOKEN is set (M5, tours are entered by hand meanwhile).
 *
 * UNVERIFIED: request parameters and the response shape (`data.tours[]` with tour_id, title, pictures, overall_rating,
 * number_of_ratings, price.values.amount, durations, tour_options, url) come from the getyourguide/partner-api-spec
 * documentation only. There are no recordings, so the mapping treats every field as optional.
 */
class GetYourGuideClient implements TourProviderClient
{
    public const IMAGE_HOST = 'cdn.getyourguide.com';

    public const PRODUCT_HOSTS = ['www.getyourguide.com', 'www.getyourguide.de'];

    /**
     * Replaces [format_id] in picture URLs; 148 is the 1200×630 format GYG uses for og:image.
     */
    private const IMAGE_FORMAT = '148';

    private const TIMEOUT_SECONDS = 10;

    private const SEARCH_TIMEOUT_SECONDS = 30;

    private const SEARCH_TRIES = 2;

    private const FETCH_TRIES = 3;

    private const PAGE_SIZE = 50;

    private const LANGUAGES = ['de', 'en'];

    private const MINUTES_PER_UNIT = ['minute' => 1, 'hour' => 60, 'day' => 1440];

    use RetriesTransientFailures;

    public function isEnabled(): bool
    {
        $token = config('services.gyg.access_token');

        return is_string($token) && $token !== '';
    }

    /**
     * @return list<TourOffer>
     */
    public function search(Place $place, string $language, ?CarbonInterface $start = null, ?CarbonInterface $end = null): array
    {
        $this->assertLanguage($language);

        if (! $this->isEnabled() || ! $place->gyg_radius_km || $place->land_lat === null || $place->land_lon === null) {
            return [];
        }

        $query = 'coordinates[]='.$place->land_lat.'&coordinates[]='.$place->land_lon.'&coordinates[]='.$place->gyg_radius_km
            .'&'.$this->baseQuery($language).'&limit='.self::PAGE_SIZE;

        if ($start !== null && $end !== null) {
            $query .= '&date[]='.$start->format('Y-m-d').'T00:00:00&date[]='.$end->format('Y-m-d').'T23:59:59';
        }

        try {
            $response = $this->withTransientRetries($this->request(self::SEARCH_TIMEOUT_SECONDS), self::SEARCH_TRIES)
                ->get('tours?'.$query);
        } catch (ConnectionException $exception) {
            throw new TourProviderException('GetYourGuide search failed: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            throw new TourProviderException('GetYourGuide search failed with HTTP '.$response->status().'.');
        }

        $offers = [];

        foreach ((array) $response->json('data.tours', []) as $tour) {
            if (is_array($tour) && is_numeric($tour['tour_id'] ?? null)) {
                $offers[] = $this->toOffer($tour, $language, $response);
            }
        }

        return $offers;
    }

    public function fetch(string $productCode, string $language): ?TourOffer
    {
        $this->assertLanguage($language);

        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $response = $this->withTransientRetries($this->request(self::TIMEOUT_SECONDS), self::FETCH_TRIES)
                ->get('tours/'.rawurlencode($productCode).'?'.$this->baseQuery($language));
        } catch (ConnectionException) {
            return null;
        }

        if ($response->notFound()) {
            return TourOffer::unavailable($productCode, $language);
        }

        if ($response->failed()) {
            return null;
        }

        $tour = $response->json('data.tours.0') ?? $response->json('tour');

        return is_array($tour) && $tour !== []
            ? $this->toOffer(['tour_id' => $productCode] + $tour, $language, $response)
            : null;
    }

    /**
     * @param  array<string, mixed>  $tour
     */
    private function toOffer(array $tour, string $language, Response $response): TourOffer
    {
        $price = $this->euroPrice(Arr::get($tour, 'price.values.amount'), $response->json('_metadata.exchange.currency'));
        $durations = $this->durationsInMinutes($tour);
        $from = $durations === [] ? null : min($durations);
        $to = $durations === [] ? null : max($durations);

        return new TourOffer(
            productCode: (string) $tour['tour_id'],
            language: $language,
            status: TourStatus::Active,
            title: is_string($tour['title'] ?? null) && $tour['title'] !== '' ? $tour['title'] : null,
            imageUrl: $this->imageUrl($tour['pictures'] ?? null),
            rating: is_numeric($tour['overall_rating'] ?? null) ? (float) $tour['overall_rating'] : null,
            reviewCount: is_numeric($tour['number_of_ratings'] ?? null) ? (int) $tour['number_of_ratings'] : null,
            priceFrom: $price,
            currency: $price === null ? null : 'EUR',
            durationFromMinutes: $from,
            durationToMinutes: $to !== $from ? $to : null,
            url: $this->tourUrl($tour['url'] ?? null),
        );
    }

    /**
     * Prices are requested in EUR; a different exchange currency in the metadata drops the price.
     */
    private function euroPrice(mixed $amount, mixed $currency): ?float
    {
        if (! is_numeric($amount)) {
            return null;
        }

        return $currency === null || (is_string($currency) && strtolower($currency) === 'eur') ? (float) $amount : null;
    }

    /**
     * @param  array<string, mixed>  $tour
     * @return list<int>
     */
    private function durationsInMinutes(array $tour): array
    {
        $durations = [];

        foreach ((array) ($tour['durations'] ?? []) as $duration) {
            $durations[] = is_array($duration) ? $this->minutes($duration['duration'] ?? null, $duration['unit'] ?? null) : null;
        }

        foreach ((array) ($tour['tour_options'] ?? []) as $option) {
            $durations[] = is_array($option) ? $this->minutes($option['duration'] ?? null, $option['duration_unit'] ?? null) : null;
        }

        return array_values(array_filter($durations, fn (?int $minutes): bool => $minutes !== null));
    }

    private function minutes(mixed $duration, mixed $unit): ?int
    {
        $factor = is_string($unit) ? (self::MINUTES_PER_UNIT[rtrim(strtolower($unit), 's')] ?? null) : null;

        return is_numeric($duration) && $factor !== null ? (int) round((float) $duration * $factor) : null;
    }

    private function imageUrl(mixed $pictures): ?string
    {
        $picture = is_array($pictures) ? Arr::first($pictures) : null;
        $url = is_array($picture) ? ($picture['ssl_url'] ?? $picture['url'] ?? null) : null;

        if (! is_string($url)) {
            return null;
        }

        $url = str_replace('[format_id]', self::IMAGE_FORMAT, $url);
        $parts = parse_url($url);

        return $parts !== false && ($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? null) === self::IMAGE_HOST
            ? $url
            : null;
    }

    /**
     * Tour page without query: the partner link is added in one place by the renderer (M2).
     */
    private function tourUrl(mixed $url): ?string
    {
        $parts = is_string($url) ? parse_url($url) : false;

        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ! in_array($parts['host'] ?? null, self::PRODUCT_HOSTS, true)) {
            return null;
        }

        return 'https://'.$parts['host'].($parts['path'] ?? '/');
    }

    private function baseQuery(string $language): string
    {
        return 'cnt_language='.$language.'&currency=EUR';
    }

    private function request(int $timeoutSeconds): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.gyg.base_url'), '/').'/')
            ->withHeaders([
                'X-ACCESS-TOKEN' => (string) config('services.gyg.access_token'),
                'Accept' => 'application/json',
            ])
            ->timeout($timeoutSeconds);
    }

    private function assertLanguage(string $language): void
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException("Unsupported tour language [{$language}].");
        }
    }
}
