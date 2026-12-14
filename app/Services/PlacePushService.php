<?php

namespace App\Services;

use App\Models\Place;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Sends a place to the WordPress sites of all configured languages and remembers per language what was sent,
 * so unchanged data is not sent again (review Teil A R10, Teil B D30).
 */
class PlacePushService
{
    public const LANGUAGES = ['de', 'en'];

    public function __construct(private readonly PlacePayloadBuilder $builder) {}

    /**
     * Pushes every configured language; a failing language does not stop the others, its error is thrown afterwards.
     *
     * @return bool whether at least one language was sent
     */
    public function push(Place $place, bool $onlyIfChanged = false): bool
    {
        $languages = array_values(array_filter(self::LANGUAGES, $this->isConfigured(...)));

        if ($languages === []) {
            throw new InvalidArgumentException('No WordPress site is configured.');
        }

        $sent = false;
        $firstError = null;

        foreach ($languages as $language) {
            try {
                $sent = $this->send($place, $language, $onlyIfChanged) || $sent;
            } catch (Throwable $exception) {
                $firstError ??= $exception;
            }
        }

        if ($firstError !== null) {
            throw $firstError;
        }

        return $sent;
    }

    /**
     * Pushes one language; a language without configured WordPress site is skipped (O7, PushPlaceToWordPress).
     *
     * @return bool whether the language was sent
     */
    public function pushLanguage(Place $place, string $language, bool $onlyIfChanged = false): bool
    {
        if (! $this->isConfigured($language)) {
            return false;
        }

        return $this->send($place, $language, $onlyIfChanged);
    }

    private function send(Place $place, string $language, bool $onlyIfChanged): bool
    {
        $payload = $this->builder->build($place, $language);
        $hash = $this->hash($payload);

        if ($onlyIfChanged && $place->{"push_hash_{$language}"} === $hash) {
            return false;
        }

        (new WordPressApiService($language))->pushPlace($place->key, $payload);

        $place->update(["pushed_at_{$language}" => now(), "push_hash_{$language}" => $hash]);

        return true;
    }

    private function isConfigured(string $language): bool
    {
        $config = config("wordpress.{$language}");
        $configured = is_array($config) && filled($config['api_url'] ?? null) && filled($config['username'] ?? null) && filled($config['password'] ?? null);

        if (! $configured) {
            Log::info("Place push skipped: WordPress site '{$language}' is not configured.");
        }

        return $configured;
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
