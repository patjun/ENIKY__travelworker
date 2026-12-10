<?php

namespace Tests\Feature;

use App\Jobs\ComputeClimateNormals;
use App\Jobs\ProcessEra5Result;
use App\Jobs\SubmitEra5Request;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Services\CdsClient;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClimateCommandsTest extends TestCase
{
    use RefreshDatabase;

    private const CDS = 'https://cds.example.test/api';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.cds.url' => self::CDS, 'services.cds.key' => 'secret-token']);
        Http::preventStrayRequests();
        Queue::fake();
    }

    private function import(Place $place, string $jobId, string $status = ClimateImport::STATUS_SUBMITTED): ClimateImport
    {
        return ClimateImport::create([
            'place_id' => $place->id,
            'batch_id' => "batch-{$jobId}",
            'target' => ClimateImport::TARGET_LAND,
            'dataset' => CdsClient::DATASET_LAND,
            'variables' => ['2m_temperature'],
            'date_from' => '2025-01-01',
            'date_to' => '2025-02-01',
            'cds_job_id' => $jobId,
            'status' => $status,
        ]);
    }

    public function test_check_pending_starts_processing_for_finished_jobs(): void
    {
        $place = Place::factory()->create();
        $done = $this->import($place, 'job-done');
        $this->import($place, 'job-running');
        Http::fake([
            self::CDS.'/retrieve/v1/jobs/job-done' => Http::response(['status' => 'successful']),
            self::CDS.'/retrieve/v1/jobs/job-running' => Http::response(['status' => 'running']),
        ]);

        $this->artisan('climate:check-pending')->assertSuccessful();

        Queue::assertPushed(ProcessEra5Result::class, fn (ProcessEra5Result $job): bool => $job->importId === $done->id);
        Queue::assertPushed(ProcessEra5Result::class, 1);
    }

    public function test_check_pending_stores_the_reason_of_a_failed_job(): void
    {
        $import = $this->import(Place::factory()->create(), 'job-1');
        Http::fake([
            self::CDS.'/retrieve/v1/jobs/job-1' => Http::response(['status' => 'failed']),
            self::CDS.'/retrieve/v1/jobs/job-1/results' => Http::response(['title' => 'The job has failed', 'detail' => 'No data'], 400),
        ]);

        $this->artisan('climate:check-pending')->assertSuccessful();

        $import->refresh();
        $this->assertSame(ClimateImport::STATUS_FAILED, $import->status);
        $this->assertSame('The job has failed: No data', $import->error);
        Queue::assertPushed(ComputeClimateNormals::class);
    }

    public function test_imports_open_longer_than_48_hours_time_out(): void
    {
        $place = Place::factory()->create();
        $this->travelTo('2026-12-01 12:00:00');
        $old = $this->import($place, 'job-old', ClimateImport::STATUS_DOWNLOADING);
        $this->travelTo('2026-12-01 14:00:00');
        $young = $this->import($place, 'job-young');
        $this->travelTo('2026-12-03 13:00:00');
        Http::fake([self::CDS.'/retrieve/v1/jobs/job-young' => Http::response(['status' => 'accepted'])]);

        $this->artisan('climate:check-pending')->assertSuccessful();

        $this->assertSame(ClimateImport::STATUS_FAILED, $old->refresh()->status);
        $this->assertSame('Zeitüberschreitung', $old->error);
        $this->assertSame(ClimateImport::STATUS_SUBMITTED, $young->refresh()->status);
    }

    public function test_update_fetches_the_last_three_months_again(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $place = Place::factory()->create();
        $place->climateDays()->create(['date' => '2026-11-30', 'temp_max' => 15.0, 'temp_min' => 10.0, 'precip_mm' => 0.0]);
        $without = Place::factory()->create();

        $this->artisan('climate:update')->assertSuccessful();

        $import = $place->climateImports()->sole();
        $this->assertSame(['2026-08-31', '2026-12-01'], [$import->date_from->toDateString(), $import->date_to->toDateString()]);
        $this->assertNull($import->triggered_by);
        $this->assertSame(0, $without->climateImports()->count());
        Queue::assertPushed(SubmitEra5Request::class, 1);
    }

    public function test_update_in_march_reaches_back_over_the_turn_of_the_year(): void
    {
        $this->travelTo('2027-03-10 03:00:00');
        $place = Place::factory()->create();
        $place->climateDays()->create(['date' => '2027-02-28', 'temp_max' => 15.0, 'temp_min' => 10.0, 'precip_mm' => 0.0]);

        $this->artisan('climate:update')->assertSuccessful();

        $import = $place->climateImports()->sole();
        $this->assertSame(['2026-11-30', '2027-03-01'], [$import->date_from->toDateString(), $import->date_to->toDateString()]);
    }

    public function test_update_also_fetches_missing_months(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $place = Place::factory()->create();
        $place->climateDays()->create(['date' => '2026-05-31', 'temp_max' => 25.0, 'temp_min' => 18.0, 'precip_mm' => 0.0]);

        $this->artisan('climate:update')->assertSuccessful();

        $this->assertSame('2026-05-31', $place->climateImports()->sole()->date_from->toDateString());
    }

    public function test_update_skips_places_with_a_running_fetch(): void
    {
        $this->travelTo('2026-12-10 03:00:00');
        $place = Place::factory()->create();
        $place->climateDays()->create(['date' => '2026-11-30', 'temp_max' => 15.0, 'temp_min' => 10.0, 'precip_mm' => 0.0]);
        $this->import($place, 'job-open');

        $this->artisan('climate:update')->assertSuccessful();

        $this->assertSame(1, $place->climateImports()->count());
    }

    public function test_reimport_reads_the_stored_files_again_and_computes(): void
    {
        Storage::fake('local');
        $place = Place::factory()->create(['key' => 'korfu', 'timezone' => 'Europe/Athens']);
        $import = $this->import($place, 'job-1', ClimateImport::STATUS_IMPORTED);
        $csv = "valid_time,t2m,tp,latitude,longitude\n";
        foreach (range(0, 24) as $hour) {
            $csv .= now('UTC')->setDate(2025, 1, 14)->setTime(22, 0)->addHours($hour)->format('Y-m-d H:i:s').",283.15,0.0,39.6,19.9\n";
        }
        Storage::disk('local')->makeDirectory('climate/korfu/land');
        $zip = new \ZipArchive;
        $zip->open(Storage::disk('local')->path('climate/korfu/land/job-1.zip'), \ZipArchive::CREATE);
        $zip->addFromString('land.csv', $csv);
        $zip->close();
        $import->update(['file_path' => 'climate/korfu/land/job-1.zip']);

        $this->artisan('climate:reimport', ['place' => 'korfu'])->assertSuccessful();

        $this->assertSame(1, $place->climateDays()->count());
        $this->assertNotNull($place->refresh()->climate_computed_at);
    }

    public function test_commands_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());

        $checkPending = $events->first(fn ($event): bool => str_contains($event->command, 'climate:check-pending'));
        $update = $events->first(fn ($event): bool => str_contains($event->command, 'climate:update'));

        $this->assertSame('*/5 * * * *', $checkPending->expression);
        $this->assertTrue($checkPending->withoutOverlapping);
        $this->assertSame('0 3 10 * *', $update->expression);
    }
}
