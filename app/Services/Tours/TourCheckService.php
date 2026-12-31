<?php

namespace App\Services\Tours;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Models\PlaceTour;
use Illuminate\Support\Arr;

/**
 * Checks one tour in one language and applies the result (C5, M3, V2); used by the nightly job and by Filament.
 *
 * API tours take status and content from the provider. Hand-entered GYG tours keep their stored content; only status
 * and dates change, and they turn unavailable after two "gone" results in a row.
 */
class TourCheckService
{
    public const MANUAL_CHECK_INTERVAL_DAYS = 7;

    public const MANUAL_MISSES_UNTIL_UNAVAILABLE = 2;

    public const LANGUAGES = ['de', 'en'];

    private const MAX_MISSED_CHECKS = 255;

    public function __construct(
        private readonly ViatorClient $viator,
        private readonly GetYourGuideClient $getYourGuide,
        private readonly GygLinkChecker $gygLinkChecker,
    ) {}

    /**
     * Checks the tour in the language and saves the result.
     *
     * @return bool whether status or content of that language changed, i.e. what the season page shows
     */
    public function check(PlaceTour $tour, string $language, bool $force = false): bool
    {
        if ($tour->entry === TourEntry::Manual) {
            return $this->checkManual($tour, $language, $force);
        }

        return $this->checkApi($tour, $language);
    }

    /**
     * Whether a hand-entered tour has a URL in the language and its last attempt is older than the interval.
     */
    public function isDue(PlaceTour $tour, string $language): bool
    {
        if (! $this->hasUrl($tour, $language)) {
            return false;
        }

        $attemptedAt = $tour->{"check_attempted_at_{$language}"};

        return $attemptedAt === null || $attemptedAt->lte(now()->subDays(self::MANUAL_CHECK_INTERVAL_DAYS));
    }

    /**
     * Whether a hand-entered tour can be checked in the language at all (URL stored and DataForSEO configured).
     */
    public function canCheckManual(PlaceTour $tour, string $language): bool
    {
        return $this->hasUrl($tour, $language) && $this->gygLinkChecker->isEnabled();
    }

    /**
     * Applies the editor's manual review of a hand-entered tour (D64): "noch da" makes it active, "weg" unavailable.
     *
     * Only languages with a stored URL change; a language without URL stays unknown like after M1.
     */
    public function confirmManual(PlaceTour $tour, bool $stillOffered): void
    {
        foreach (self::LANGUAGES as $language) {
            if (! $this->hasUrl($tour, $language)) {
                continue;
            }

            if ($stillOffered) {
                $this->markActive($tour, $language);
            } else {
                $this->markUnavailable($tour, $language);
            }
        }

        $tour->save();
    }

    private function checkApi(PlaceTour $tour, string $language): bool
    {
        $client = $tour->provider === TourProvider::Viator ? $this->viator : $this->getYourGuide;

        if (! $client->isEnabled()) {
            return false;
        }

        $offer = $client->fetch($tour->product_code, $language);

        if ($offer === null) {
            return false;
        }

        $before = $this->visibleState($tour, $language);

        if ($offer->isActive()) {
            $content = $tour->content ?? [];
            $content[$language] = $offer->toContent();
            $tour->content = $content;
            $this->markActive($tour, $language);
        } else {
            $this->markUnavailable($tour, $language);
        }

        $tour->save();

        return $this->hasChanged($before, $this->visibleState($tour, $language));
    }

    private function checkManual(PlaceTour $tour, string $language, bool $force): bool
    {
        if (! $this->canCheckManual($tour, $language) || (! $force && ! $this->isDue($tour, $language))) {
            return false;
        }

        $before = $this->visibleState($tour, $language);
        $offer = $this->gygLinkChecker->check($tour, $language);

        $tour->{"check_attempted_at_{$language}"} = now();

        if ($offer?->isActive()) {
            $this->markActive($tour, $language);
        } elseif ($offer !== null) {
            $misses = min($tour->{"missed_checks_{$language}"} + 1, self::MAX_MISSED_CHECKS);
            $tour->{"missed_checks_{$language}"} = $misses;
            $tour->{"last_result_at_{$language}"} = now();

            if ($misses >= self::MANUAL_MISSES_UNTIL_UNAVAILABLE) {
                $this->markUnavailable($tour, $language);
            }
        }

        $tour->save();

        return $this->hasChanged($before, $this->visibleState($tour, $language));
    }

    private function markActive(PlaceTour $tour, string $language): void
    {
        $tour->{"status_{$language}"} = TourStatus::Active;
        $tour->{"checked_at_{$language}"} = now();
        $tour->{"last_result_at_{$language}"} = now();
        $tour->{"unavailable_since_{$language}"} = null;
        $tour->{"missed_checks_{$language}"} = 0;
    }

    private function markUnavailable(PlaceTour $tour, string $language): void
    {
        $tour->{"status_{$language}"} = TourStatus::Unavailable;
        $tour->{"last_result_at_{$language}"} = now();
        $tour->{"unavailable_since_{$language}"} ??= now();
    }

    private function hasUrl(PlaceTour $tour, string $language): bool
    {
        $url = $tour->contentFor($language)['url'] ?? null;

        return is_string($url) && $url !== '';
    }

    /**
     * Content is compared without key order, because the database may store JSON keys in another order.
     *
     * @param  array{status: TourStatus, content: array<string, mixed>}  $before
     * @param  array{status: TourStatus, content: array<string, mixed>}  $after
     */
    private function hasChanged(array $before, array $after): bool
    {
        return $before['status'] !== $after['status'] || $before['content'] != $after['content'];
    }

    /**
     * What the page shows of the language; the raw provider description is not shown, so it is left out (OV-4).
     *
     * @return array{status: TourStatus, content: array<string, mixed>}
     */
    private function visibleState(PlaceTour $tour, string $language): array
    {
        return ['status' => $tour->statusFor($language), 'content' => Arr::except($tour->contentFor($language), ['description'])];
    }
}
