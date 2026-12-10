<?php

namespace App\Services;

use App\Models\Place;

/**
 * Sends a place to the German WordPress site and remembers what was sent, so unchanged data is not sent again (review R10).
 */
class PlacePushService
{
    private const LANGUAGE = 'de';

    public function __construct(private readonly PlacePayloadBuilder $builder) {}

    /**
     * @return bool whether the place was sent
     */
    public function push(Place $place, bool $onlyIfChanged = false): bool
    {
        $payload = $this->builder->build($place);
        $hash = $this->hash($payload);

        if ($onlyIfChanged && $place->push_hash === $hash) {
            return false;
        }

        (new WordPressApiService(self::LANGUAGE))->pushPlace($place->key, $payload);

        $place->update(['pushed_at' => now(), 'push_hash' => $hash]);

        return true;
    }

    /**
     * Hash of the payload without the computation time, which changes on every run.
     *
     * @param  array<string, mixed>  $payload
     */
    private function hash(array $payload): string
    {
        unset($payload['climate']['computed_at']);

        return hash('sha256', (string) json_encode($payload));
    }
}
