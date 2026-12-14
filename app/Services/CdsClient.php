<?php

namespace App\Services;

use App\Exceptions\CdsRequestException;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the CDS Retrieve API: submit a time series request, poll it and download the ZIP result.
 *
 * The request and response format is documented in docs/superpowers/specs/2026-12-09-reisezeit-design.md.
 */
class CdsClient
{
    public const DATASET_LAND = 'reanalysis-era5-land-timeseries';

    public const DATASET_SEA = 'reanalysis-era5-single-levels-timeseries';

    private const TIMEOUT_SECONDS = 30;

    /**
     * @param  list<string>  $variables
     */
    public function submit(
        string $dataset,
        array $variables,
        float $latitude,
        float $longitude,
        CarbonInterface $from,
        CarbonInterface $to,
    ): string {
        $response = $this->send(fn (PendingRequest $request): Response => $request->post(
            "retrieve/v1/processes/{$dataset}/execution",
            ['inputs' => [
                'variable' => $variables,
                'location' => ['longitude' => $longitude, 'latitude' => $latitude],
                'date' => [$from->toDateString().'/'.$to->toDateString()],
                'data_format' => 'csv',
            ]],
        ));

        return $this->requireString($response->json('jobID'), 'jobID');
    }

    /**
     * Job status as reported by CDS: accepted, running, successful, failed or dismissed.
     */
    public function status(string $jobId): string
    {
        $response = $this->send(fn (PendingRequest $request): Response => $request->get("retrieve/v1/jobs/{$jobId}"));

        return $this->requireString($response->json('status'), 'status');
    }

    public function failureReason(string $jobId): string
    {
        $response = $this->call(fn (PendingRequest $request): Response => $request->get("retrieve/v1/jobs/{$jobId}/results"));

        $parts = array_filter([$response->json('title'), $response->json('detail')], 'is_string');

        return $parts === [] ? 'Unknown error (HTTP '.$response->status().')' : implode(': ', $parts);
    }

    /**
     * @return array{href: string, size: int, checksum: string}
     */
    public function result(string $jobId): array
    {
        $response = $this->send(fn (PendingRequest $request): Response => $request->get("retrieve/v1/jobs/{$jobId}/results"));

        return [
            'href' => $this->requireString($response->json('asset.value.href'), 'asset.value.href'),
            'size' => (int) $response->json('asset.value.file:size'),
            'checksum' => $this->requireString($response->json('asset.value.file:checksum'), 'asset.value.file:checksum'),
        ];
    }

    /**
     * Downloads the result file to the given path; the link is public, so the token is not sent.
     *
     * @param  array{href: string, size: int, checksum: string}  $result
     */
    public function download(array $result, string $path): void
    {
        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->sink($path)->get($result['href']);
        } catch (ConnectionException $exception) {
            $this->deleteFile($path);

            throw new CdsRequestException('CDS download failed: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            $this->deleteFile($path);

            throw new CdsRequestException('CDS download failed with HTTP '.$response->status().'.');
        }

        if (md5_file($path) !== $result['checksum']) {
            $this->deleteFile($path);

            throw new CdsRequestException('CDS download has a wrong checksum.');
        }
    }

    /**
     * @param  callable(PendingRequest): Response  $callback
     */
    private function send(callable $callback): Response
    {
        $response = $this->call($callback);

        if ($response->failed()) {
            $detail = $response->json('detail') ?? $response->json('title') ?? mb_substr($response->body(), 0, 200);

            throw new CdsRequestException('CDS request failed with HTTP '.$response->status().': '.$detail);
        }

        return $response;
    }

    /**
     * @param  callable(PendingRequest): Response  $callback
     */
    private function call(callable $callback): Response
    {
        $apiKey = config('services.cds.key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new CdsRequestException('CDSAPI_KEY is not set.');
        }

        $request = Http::baseUrl(rtrim((string) config('services.cds.url'), '/').'/')
            ->withHeaders(['PRIVATE-TOKEN' => $apiKey])
            ->acceptJson()
            ->timeout(self::TIMEOUT_SECONDS);

        try {
            return $callback($request);
        } catch (ConnectionException $exception) {
            throw new CdsRequestException('CDS is not reachable: '.$exception->getMessage(), previous: $exception);
        }
    }

    private function requireString(mixed $value, string $field): string
    {
        if (! is_string($value) || $value === '') {
            throw new CdsRequestException("CDS response is missing {$field}.");
        }

        return $value;
    }

    private function deleteFile(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
