<?php

namespace App\Services\Tours;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Throwable;

/**
 * Retries a provider request only on 429 and 5xx; 4xx, timeouts and connection errors are returned or thrown at once.
 *
 * A 429 waits for Retry-After when it is at most MAX_RETRY_AFTER_SECONDS, otherwise it is not retried.
 */
trait RetriesTransientFailures
{
    private const MAX_RETRY_AFTER_SECONDS = 5;

    private const BACKOFF_MILLISECONDS = 1000;

    private function withTransientRetries(PendingRequest $request, int $tries): PendingRequest
    {
        return $request->retry(
            $tries,
            fn (int $attempt, Throwable $exception): int => $this->retryAfterSeconds($exception) !== null
                ? $this->retryAfterSeconds($exception) * 1000
                : self::BACKOFF_MILLISECONDS * $attempt,
            fn (Throwable $exception): bool => $this->isTransient($exception),
            throw: false,
        );
    }

    private function isTransient(Throwable $exception): bool
    {
        if (! $exception instanceof RequestException) {
            return false;
        }

        $response = $exception->response;

        if ($response->serverError()) {
            return true;
        }

        if ($response->status() !== 429) {
            return false;
        }

        $retryAfter = $response->header('Retry-After');

        return $retryAfter === '' || ! is_numeric($retryAfter) || (int) $retryAfter <= self::MAX_RETRY_AFTER_SECONDS;
    }

    private function retryAfterSeconds(Throwable $exception): ?int
    {
        if (! $exception instanceof RequestException || $exception->response->status() !== 429) {
            return null;
        }

        $retryAfter = $exception->response->header('Retry-After');

        return is_numeric($retryAfter) ? max(0, (int) $retryAfter) : null;
    }
}
