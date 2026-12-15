<?php

namespace App\Services\Tours;

use App\Enums\TourStatus;
use App\Models\PlaceTour;
use App\Services\DataForSeoService;
use Illuminate\Http\Client\ConnectionException;

/**
 * Checks a hand-entered GetYourGuide tour through DataForSEO On-Page instant_pages (M3, D65, G1).
 *
 * DataForSEO follows redirects; the page status and final URL are in tasks[0].result[0].items[0]. Pauses between
 * calls and the per-run budget belong to the calling job.
 */
class GygLinkChecker
{
    private const TIMEOUT_SECONDS = 5;

    private const DATAFORSEO_OK = 20000;

    public function __construct(private DataForSeoService $dataForSeo) {}

    /**
     * Whether DataForSEO credentials are set; without them manual tours are not checked at all.
     */
    public function isEnabled(): bool
    {
        return $this->dataForSeo->hasCredentials();
    }

    /**
     * Checks the tour's stored target URL of the given language; null means unknown (change nothing).
     */
    public function check(PlaceTour $tour, string $language): ?TourOffer
    {
        $url = $tour->contentFor($language)['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        return $this->checkUrl($tour->product_code, $url, $language);
    }

    /**
     * Active: page 200 on a URL with -t{code} and og:availability instock or missing. Unavailable: 404, 410, another
     * availability or a final URL without the code. Unknown (null): any other status, DataForSEO or network errors.
     */
    public function checkUrl(string $productCode, string $url, string $language): ?TourOffer
    {
        if (! $this->dataForSeo->hasCredentials()) {
            return null;
        }

        try {
            $response = $this->dataForSeo->request(self::TIMEOUT_SECONDS)->post('v3/on_page/instant_pages', [
                ['url' => $url, 'enable_javascript' => false],
            ]);
        } catch (ConnectionException) {
            return null;
        }

        if ($response->failed()
            || $response->json('status_code') !== self::DATAFORSEO_OK
            || $response->json('tasks.0.status_code') !== self::DATAFORSEO_OK) {
            return null;
        }

        $page = $response->json('tasks.0.result.0.items.0');

        if (! is_array($page)) {
            return null;
        }

        $status = $page['status_code'] ?? null;

        if ($status === 404 || $status === 410) {
            return TourOffer::unavailable($productCode, $language);
        }

        if ($status !== 200) {
            return null;
        }

        $finalUrl = is_string($page['url'] ?? null) ? $page['url'] : '';
        $availability = $page['meta']['social_media_tags']['og:availability'] ?? null;

        if (! $this->containsTourCode($finalUrl, $productCode)
            || ($availability !== null && strtolower((string) $availability) !== 'instock')) {
            return TourOffer::unavailable($productCode, $language);
        }

        $title = $page['meta']['title'] ?? null;

        return new TourOffer(
            productCode: $productCode,
            language: $language,
            status: TourStatus::Active,
            title: is_string($title) && $title !== '' ? $title : null,
            url: $url,
        );
    }

    /**
     * Whether the URL path has the tour code as a whole -t{digits} segment (t123 must not match t1234).
     */
    private function containsTourCode(string $url, string $productCode): bool
    {
        return preg_match('/-t'.preg_quote($productCode, '/').'(?:[\/?#]|$)/', $url) === 1;
    }
}
