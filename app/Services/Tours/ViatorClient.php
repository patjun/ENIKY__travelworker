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
 * Client for the Viator Partner API v2 (Basic affiliate access).
 *
 * Endpoints, status values and mapping were verified against the sandbox, see "C1 Ergebnis Testabruf" (V1–V8) in
 * docs/superpowers/specs/2026-12-11-reisezeit-touren-design.md and the recordings in tests/fixtures/tours/.
 */
class ViatorClient implements TourProviderClient
{
    public const IMAGE_HOST = 'hare-media-cdn.tripadvisor.com';

    public const PRODUCT_HOST = 'www.viator.com';

    public const SANDBOX_PRODUCT_HOST = 'shop.live.rc.viator.com';

    public const SANDBOX_API_HOST = 'api.sandbox.viator.com';

    /**
     * Passed as campaign-value; Viator writes it URL-encoded into productUrl, the renderer turns it back (D62).
     */
    public const CAMPAIGN_PLACEHOLDER = '{et_campaign}';

    private const SEARCH_TRIES = 2;

    private const FETCH_TRIES = 3;

    private const PAGE_SIZE = 50;

    private const LANGUAGES = ['de' => 'de-DE', 'en' => 'en-US'];

    use RetriesTransientFailures;

    /**
     * Schedule price per product code, so DE and EN fetch request it once.
     *
     * @var array<string, array{price: ?float}>
     */
    private array $schedulePrices = [];

    public function isEnabled(): bool
    {
        $key = config('services.viator.key');

        return is_string($key) && $key !== '';
    }

    /**
     * @return list<TourOffer>
     */
    public function search(Place $place, string $language, ?CarbonInterface $start = null, ?CarbonInterface $end = null): array
    {
        $acceptLanguage = $this->acceptLanguage($language);

        if (! $this->isEnabled() || blank($place->viator_destination_id)) {
            return [];
        }

        $filtering = ['destination' => (string) $place->viator_destination_id];

        $tags = array_values(array_map('intval', array_filter((array) $place->viator_tags, 'is_numeric')));

        if ($tags !== []) {
            $filtering['tags'] = $tags;
        }

        if ($start !== null) {
            $filtering['startDate'] = $start->format('Y-m-d');
        }

        if ($end !== null) {
            $filtering['endDate'] = $end->format('Y-m-d');
        }

        $filtering['includeAutomaticTranslations'] = true;

        try {
            $response = $this->withTransientRetries(
                $this->request($acceptLanguage, (int) config('services.viator.search_timeout', 45)),
                self::SEARCH_TRIES,
            )->withQueryParameters(['campaign-value' => self::CAMPAIGN_PLACEHOLDER])->post('products/search', [
                'filtering' => $filtering,
                'sorting' => ['sort' => 'TRAVELER_RATING', 'order' => 'DESCENDING'],
                'pagination' => ['start' => 1, 'count' => self::PAGE_SIZE],
                'currency' => 'EUR',
            ]);
        } catch (ConnectionException $exception) {
            throw new TourProviderException('Viator search failed: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            throw new TourProviderException('Viator search failed with HTTP '.$response->status().': '.$this->errorMessage($response));
        }

        $offers = [];

        foreach ((array) $response->json('products', []) as $product) {
            if (! is_array($product) || ! is_string($product['productCode'] ?? null)) {
                continue;
            }

            $pricing = Arr::get($product, 'pricing', []);

            $offers[] = $this->toOffer(
                $product,
                $language,
                is_array($pricing) ? $this->euroPrice(Arr::get($pricing, 'summary.fromPrice'), Arr::get($pricing, 'currency')) : null,
                Arr::get($product, 'duration'),
            );
        }

        return $offers;
    }

    public function fetch(string $productCode, string $language): ?TourOffer
    {
        $acceptLanguage = $this->acceptLanguage($language);

        if (! $this->isEnabled()) {
            return null;
        }

        try {
            $response = $this->withTransientRetries(
                $this->request($acceptLanguage, (int) config('services.viator.timeout', 10)),
                self::FETCH_TRIES,
            )->withQueryParameters(['campaign-value' => self::CAMPAIGN_PLACEHOLDER])->get('products/'.rawurlencode($productCode));
        } catch (ConnectionException) {
            return null;
        }

        if ($response->notFound()) {
            return TourOffer::unavailable($productCode, $language);
        }

        if ($response->failed()) {
            return null;
        }

        $product = $response->json();

        if (! is_array($product)) {
            return null;
        }

        return match ($product['status'] ?? null) {
            'INACTIVE' => TourOffer::unavailable($productCode, $language),
            'ACTIVE' => ($product['language'] ?? null) === $language
                ? $this->toOffer(
                    ['productCode' => $productCode] + $product,
                    $language,
                    $this->schedulePrice($productCode, $acceptLanguage),
                    Arr::get($product, 'itinerary.duration'),
                )
                : TourOffer::unavailable($productCode, $language),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function toOffer(array $product, string $language, ?float $price, mixed $duration): TourOffer
    {
        $duration = is_array($duration) ? $duration : [];
        $fixedDuration = $this->intOrNull($duration['fixedDurationInMinutes'] ?? null);

        return new TourOffer(
            productCode: (string) $product['productCode'],
            language: $language,
            status: TourStatus::Active,
            title: $this->stringOrNull($product['title'] ?? null),
            imageUrl: $this->imageUrl($product['images'] ?? null),
            rating: is_numeric(Arr::get($product, 'reviews.combinedAverageRating')) ? (float) Arr::get($product, 'reviews.combinedAverageRating') : null,
            reviewCount: $this->intOrNull(Arr::get($product, 'reviews.totalReviews')),
            priceFrom: $price,
            currency: $price === null ? null : 'EUR',
            durationFromMinutes: $fixedDuration ?? $this->intOrNull($duration['variableDurationFromMinutes'] ?? null),
            durationToMinutes: $fixedDuration === null ? $this->intOrNull($duration['variableDurationToMinutes'] ?? null) : null,
            url: $this->productUrl($product['productUrl'] ?? null),
            translationSource: $this->stringOrNull(Arr::get($product, 'translationInfo.translationSource')),
            description: $this->stringOrNull($product['description'] ?? null),
        );
    }

    private function schedulePrice(string $productCode, string $acceptLanguage): ?float
    {
        if (! array_key_exists($productCode, $this->schedulePrices)) {
            $this->schedulePrices[$productCode] = ['price' => $this->requestSchedulePrice($productCode, $acceptLanguage)];
        }

        return $this->schedulePrices[$productCode]['price'];
    }

    private function requestSchedulePrice(string $productCode, string $acceptLanguage): ?float
    {
        try {
            $response = $this->withTransientRetries(
                $this->request($acceptLanguage, (int) config('services.viator.timeout', 10)),
                self::FETCH_TRIES,
            )->get('availability/schedules/'.rawurlencode($productCode));
        } catch (ConnectionException) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        return $this->euroPrice($response->json('summary.fromPrice'), $response->json('currency'));
    }

    private function euroPrice(mixed $amount, mixed $currency): ?float
    {
        return $currency === 'EUR' && is_numeric($amount) ? (float) $amount : null;
    }

    /**
     * The 720×480 variant of the cover image (first image without a cover), else its largest variant.
     */
    private function imageUrl(mixed $images): ?string
    {
        if (! is_array($images) || $images === []) {
            return null;
        }

        $image = Arr::first($images, fn (mixed $image): bool => is_array($image) && ($image['isCover'] ?? false) === true)
            ?? Arr::first($images);

        $variants = array_filter(
            is_array($image['variants'] ?? null) ? $image['variants'] : [],
            fn (mixed $variant): bool => is_array($variant) && is_string($variant['url'] ?? null),
        );

        if ($variants === []) {
            return null;
        }

        $variant = Arr::first($variants, fn (array $variant): bool => ($variant['width'] ?? null) === 720 && ($variant['height'] ?? null) === 480)
            ?? collect($variants)->sortByDesc(fn (array $variant): int => (int) ($variant['width'] ?? 0) * (int) ($variant['height'] ?? 0))->first();

        return $this->httpsUrlOnHost($variant['url'], [self::IMAGE_HOST]);
    }

    /**
     * The product URL unchanged, if it points to Viator (sandbox shop only while the sandbox API is configured).
     */
    private function productUrl(mixed $url): ?string
    {
        $hosts = [self::PRODUCT_HOST];

        if (parse_url((string) config('services.viator.base_url'), PHP_URL_HOST) === self::SANDBOX_API_HOST) {
            $hosts[] = self::SANDBOX_PRODUCT_HOST;
        }

        return is_string($url) ? $this->httpsUrlOnHost($url, $hosts) : null;
    }

    /**
     * @param  list<string>  $hosts
     */
    private function httpsUrlOnHost(string $url, array $hosts): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || ! in_array($parts['host'] ?? null, $hosts, true)) {
            return null;
        }

        return $url;
    }

    private function request(string $acceptLanguage, int $timeoutSeconds): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.viator.base_url'), '/').'/')
            ->withHeaders([
                'exp-api-key' => (string) config('services.viator.key'),
                'Accept' => 'application/json;version=2.0',
                'Accept-Language' => $acceptLanguage,
            ])
            ->timeout($timeoutSeconds);
    }

    private function acceptLanguage(string $language): string
    {
        return self::LANGUAGES[$language] ?? throw new InvalidArgumentException("Unsupported tour language [{$language}].");
    }

    private function errorMessage(Response $response): string
    {
        $message = $response->json('message');

        return is_string($message) ? $message : mb_substr($response->body(), 0, 200);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
