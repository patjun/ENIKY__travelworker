<?php

namespace App\Services\Tours;

use App\Exceptions\TourProviderException;
use App\Models\Place;
use Carbon\CarbonInterface;

/**
 * A tour provider API (D62): search for the selection dialog and fetch for the daily check.
 */
interface TourProviderClient
{
    /**
     * Whether the credentials are set; without them the provider is off in search and check.
     */
    public function isEnabled(): bool;

    /**
     * Active tours for the place in the given language (de or en), optionally only those available in the period.
     *
     * @return list<TourOffer>
     *
     * @throws TourProviderException when the provider fails or times out
     */
    public function search(Place $place, string $language, ?CarbonInterface $start = null, ?CarbonInterface $end = null): array;

    /**
     * Current state of one tour: an active offer, an unavailable one, or null when the answer is unknown (change nothing).
     */
    public function fetch(string $productCode, string $language): ?TourOffer;
}
