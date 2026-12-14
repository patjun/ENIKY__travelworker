<?php

namespace Tests\Unit;

use App\Exceptions\CdsRequestException;
use App\Services\CdsClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CdsClientTest extends TestCase
{
    private const BASE = 'https://cds.example.test/api';

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.cds.url' => self::BASE,
            'services.cds.key' => 'secret-token-123',
        ]);

        Http::preventStrayRequests();

        $this->tempDir = sys_get_temp_dir().'/cds-client-test-'.uniqid();
        mkdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->tempDir.'/*') ?: []);
        rmdir($this->tempDir);

        parent::tearDown();
    }

    public function test_submit_sends_the_request_and_returns_the_job_id(): void
    {
        Http::fake([
            self::BASE.'/retrieve/v1/processes/reanalysis-era5-land-timeseries/execution' => Http::response([
                'jobID' => 'job-1',
                'status' => 'accepted',
            ], 201),
        ]);

        $jobId = (new CdsClient)->submit(
            CdsClient::DATASET_LAND,
            ['2m_temperature', 'total_precipitation'],
            39.62,
            19.92,
            CarbonImmutable::parse('2025-01-01'),
            CarbonImmutable::parse('2025-12-31'),
        );

        $this->assertSame('job-1', $jobId);
        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && $request->hasHeader('PRIVATE-TOKEN', 'secret-token-123')
                && $request->data() === ['inputs' => [
                    'variable' => ['2m_temperature', 'total_precipitation'],
                    'location' => ['longitude' => 19.92, 'latitude' => 39.62],
                    'date' => ['2025-01-01/2025-12-31'],
                    'data_format' => 'csv',
                ]];
        });
    }

    public function test_status_returns_the_job_status(): void
    {
        Http::fake([
            self::BASE.'/retrieve/v1/jobs/job-1' => Http::response(['jobID' => 'job-1', 'status' => 'running']),
        ]);

        $this->assertSame('running', (new CdsClient)->status('job-1'));
    }

    public function test_failure_reason_reads_the_error_of_a_failed_job(): void
    {
        Http::fake([
            self::BASE.'/retrieve/v1/jobs/job-1/results' => Http::response([
                'title' => 'The job has failed',
                'detail' => 'Request too large',
            ], 400),
        ]);

        $this->assertSame('The job has failed: Request too large', (new CdsClient)->failureReason('job-1'));
    }

    public function test_result_returns_link_size_and_checksum(): void
    {
        Http::fake([
            self::BASE.'/retrieve/v1/jobs/job-1/results' => Http::response(['asset' => ['value' => [
                'type' => 'application/zip',
                'href' => 'https://objects.example.test/abc.zip',
                'file:size' => 11,
                'file:checksum' => md5('zip-content'),
            ]]]),
        ]);

        $this->assertSame([
            'href' => 'https://objects.example.test/abc.zip',
            'size' => 11,
            'checksum' => md5('zip-content'),
        ], (new CdsClient)->result('job-1'));
    }

    public function test_download_stores_the_file_without_sending_the_token(): void
    {
        Http::fake([
            'https://objects.example.test/abc.zip' => Http::response('zip-content'),
        ]);
        $path = $this->tempDir.'/result.zip';

        (new CdsClient)->download(
            ['href' => 'https://objects.example.test/abc.zip', 'size' => 11, 'checksum' => md5('zip-content')],
            $path,
        );

        $this->assertSame('zip-content', file_get_contents($path));
        Http::assertSent(fn (Request $request): bool => ! $request->hasHeader('PRIVATE-TOKEN'));
    }

    public function test_download_rejects_a_file_with_a_wrong_checksum(): void
    {
        Http::fake([
            'https://objects.example.test/abc.zip' => Http::response('broken'),
        ]);
        $path = $this->tempDir.'/result.zip';

        try {
            (new CdsClient)->download(
                ['href' => 'https://objects.example.test/abc.zip', 'size' => 11, 'checksum' => md5('zip-content')],
                $path,
            );
            $this->fail('Expected a CdsRequestException.');
        } catch (CdsRequestException $exception) {
            $this->assertStringContainsString('checksum', $exception->getMessage());
        }

        $this->assertFileDoesNotExist($path);
    }

    public function test_error_responses_throw_without_leaking_the_token(): void
    {
        Http::fake([
            self::BASE.'/retrieve/v1/jobs/job-1' => Http::response(['title' => 'Unauthorized', 'detail' => 'Invalid token'], 401),
        ]);

        try {
            (new CdsClient)->status('job-1');
            $this->fail('Expected a CdsRequestException.');
        } catch (CdsRequestException $exception) {
            $this->assertStringContainsString('401', $exception->getMessage());
            $this->assertStringContainsString('Invalid token', $exception->getMessage());
            $this->assertStringNotContainsString('secret-token-123', $exception->getMessage());
        }
    }

    public function test_missing_api_key_throws_before_any_request(): void
    {
        config(['services.cds.key' => null]);

        $this->expectException(CdsRequestException::class);
        $this->expectExceptionMessage('CDSAPI_KEY');

        (new CdsClient)->status('job-1');
    }
}
