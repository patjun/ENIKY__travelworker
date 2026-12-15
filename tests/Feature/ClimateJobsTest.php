<?php

namespace Tests\Feature;

use App\Enums\ClimateStatus;
use App\Jobs\ComputeClimateNormals;
use App\Jobs\ProcessEra5Result;
use App\Jobs\SubmitEra5Request;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Models\User;
use App\Services\CdsClient;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ClimateJobsTest extends TestCase
{
    use RefreshDatabase;

    private const CDS = 'https://cds.example.test/api';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.cds.url' => self::CDS, 'services.cds.key' => 'secret-token']);
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function korfu(bool $withSea = true): Place
    {
        return Place::factory()->create([
            'key' => 'korfu',
            'name_de' => 'Korfu',
            'timezone' => 'Europe/Athens',
            'land_lat' => 39.62,
            'land_lon' => 19.92,
            'sea_lat' => $withSea ? 39.60 : null,
            'sea_lon' => $withSea ? 19.95 : null,
        ]);
    }

    /**
     * ZIP with one complete local day (2025-01-15, Athens) of hourly land values.
     */
    private function landZip(): string
    {
        $start = CarbonImmutable::parse('2025-01-14 22:00:00', 'UTC');
        $csv = "valid_time,t2m,tp,latitude,longitude\n";

        for ($i = 0; $i < 25; $i++) {
            $csv .= $start->addHours($i)->format('Y-m-d H:i:s').','.(283.15 + $i % 3).",0.0001,39.6,19.9\n";
        }

        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('land.csv', $csv);
        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return $content;
    }

    private function submittedImport(Place $place, string $target = ClimateImport::TARGET_LAND, ?string $jobId = 'job-1', string $batchId = 'batch-1'): ClimateImport
    {
        return ClimateImport::create([
            'place_id' => $place->id,
            'batch_id' => $batchId,
            'target' => $target,
            'dataset' => $target === ClimateImport::TARGET_LAND ? CdsClient::DATASET_LAND : CdsClient::DATASET_SEA,
            'variables' => $target === ClimateImport::TARGET_LAND ? ['2m_temperature', 'total_precipitation'] : ['sea_surface_temperature'],
            'date_from' => '2025-01-14',
            'date_to' => '2025-01-16',
            'cds_job_id' => $jobId,
            'status' => ClimateImport::STATUS_SUBMITTED,
        ]);
    }

    public function test_full_fetch_creates_land_and_sea_imports_up_to_the_last_complete_month(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-10 12:00:00');
        $place = $this->korfu();
        $user = User::factory()->create();

        $batchId = app(ClimateFetchService::class)->startFullFetch($place, $user);

        $imports = ClimateImport::where('batch_id', $batchId)->orderBy('target')->get();
        $this->assertSame([ClimateImport::TARGET_LAND, ClimateImport::TARGET_SEA], $imports->pluck('target')->all());
        $this->assertSame('1990-12-31', $imports[0]->date_from->toDateString());
        $this->assertSame('2026-12-01', $imports[0]->date_to->toDateString());
        $this->assertSame($user->id, $imports[0]->triggered_by);
        Queue::assertPushed(SubmitEra5Request::class, 2);
    }

    public function test_before_the_tenth_the_previous_month_is_not_yet_complete(): void
    {
        Queue::fake();
        $this->travelTo('2026-12-09 12:00:00');

        $batchId = app(ClimateFetchService::class)->startFullFetch($this->korfu(withSea: false));

        $import = ClimateImport::where('batch_id', $batchId)->sole();
        $this->assertSame(ClimateImport::TARGET_LAND, $import->target);
        $this->assertSame('2026-11-01', $import->date_to->toDateString());
    }

    public function test_submit_stores_the_cds_job_id(): void
    {
        $import = $this->submittedImport($this->korfu(), jobId: null);
        Http::fake([self::CDS.'/retrieve/v1/processes/*' => Http::response(['jobID' => 'job-42', 'status' => 'accepted'], 201)]);

        SubmitEra5Request::dispatchSync($import->id);

        $this->assertSame('job-42', $import->refresh()->cds_job_id);
        Http::assertSent(fn ($request): bool => $request['inputs']['location'] === ['longitude' => 19.92, 'latitude' => 39.62]);
    }

    public function test_sea_requests_use_the_sea_coordinate(): void
    {
        $import = $this->submittedImport($this->korfu(), ClimateImport::TARGET_SEA, jobId: null);
        Http::fake([self::CDS.'/retrieve/v1/processes/reanalysis-era5-single-levels-timeseries/execution' => Http::response(['jobID' => 'job-7'], 201)]);

        SubmitEra5Request::dispatchSync($import->id);

        Http::assertSent(fn ($request): bool => $request['inputs']['location'] === ['longitude' => 19.95, 'latitude' => 39.6]);
    }

    public function test_a_rejected_submit_fails_the_import_and_reports_it(): void
    {
        $editor = $this->createUserWithRole('editor');
        $import = $this->submittedImport($this->korfu(), jobId: null);
        Http::fake([self::CDS.'/retrieve/v1/processes/*' => Http::response(['detail' => 'Licence not accepted'], 403)]);

        SubmitEra5Request::dispatchSync($import->id);

        $import->refresh();
        $this->assertSame(ClimateImport::STATUS_FAILED, $import->status);
        $this->assertStringContainsString('Licence not accepted', $import->error);
        $this->assertStringContainsString('Licence not accepted', $editor->notifications()->sole()->data['body']);
    }

    public function test_process_downloads_imports_and_starts_the_computation(): void
    {
        Queue::fake([ComputeClimateNormals::class]);
        $place = $this->korfu(withSea: false);
        $import = $this->submittedImport($place);
        $zip = $this->landZip();
        Http::fake([
            self::CDS.'/retrieve/v1/jobs/job-1/results' => Http::response(['asset' => ['value' => [
                'href' => 'https://objects.example.test/r.zip', 'file:size' => strlen($zip), 'file:checksum' => md5($zip),
            ]]]),
            'https://objects.example.test/r.zip' => Http::response($zip),
        ]);

        ProcessEra5Result::dispatchSync($import->id);
        ProcessEra5Result::dispatchSync($import->id);

        $import->refresh();
        $this->assertSame(ClimateImport::STATUS_IMPORTED, $import->status);
        $this->assertSame('climate/korfu/land/job-1.zip', $import->file_path);
        Storage::disk('local')->assertExists('climate/korfu/land/job-1.zip');
        $this->assertSame(1, $place->climateDays()->count());
        Http::assertSentCount(2);
        Queue::assertPushed(ComputeClimateNormals::class, 1);
    }

    public function test_an_unexpected_error_while_processing_fails_the_import_and_finishes_the_batch(): void
    {
        Queue::fake([ComputeClimateNormals::class]);
        $place = $this->korfu(withSea: false);
        $import = $this->submittedImport($place);
        $zip = $this->landZip();
        Http::fake([
            self::CDS.'/retrieve/v1/jobs/job-1/results' => Http::response(['asset' => ['value' => [
                'href' => 'https://objects.example.test/r.zip', 'file:size' => strlen($zip), 'file:checksum' => md5($zip),
            ]]]),
            'https://objects.example.test/r.zip' => Http::response($zip),
        ]);
        $this->mock(ClimateDataService::class)->shouldReceive('importDays')->andThrow(new RuntimeException('Speicher voll'));

        try {
            ProcessEra5Result::dispatchSync($import->id);
            $this->fail('The unexpected error should fail the job.');
        } catch (RuntimeException) {
        }

        $import->refresh();
        $this->assertSame(ClimateImport::STATUS_FAILED, $import->status);
        $this->assertStringContainsString('Speicher voll', (string) $import->error);
        $this->assertStringContainsString('abgebrochen', (string) $import->error);
        Queue::assertPushed(ComputeClimateNormals::class, 1);
    }

    public function test_a_failed_process_job_keeps_an_import_that_is_already_final(): void
    {
        Queue::fake([ComputeClimateNormals::class]);
        $place = $this->korfu(withSea: false);
        $import = $this->submittedImport($place);
        $import->update(['status' => ClimateImport::STATUS_IMPORTED]);

        (new ProcessEra5Result($import->id))->failed(new RuntimeException('worker timeout'));
        (new ProcessEra5Result(999999))->failed(new RuntimeException('worker timeout'));

        $import->refresh();
        $this->assertSame(ClimateImport::STATUS_IMPORTED, $import->status);
        $this->assertNull($import->error);
        Queue::assertNotPushed(ComputeClimateNormals::class);
    }

    public function test_computation_waits_until_every_import_of_the_batch_is_done(): void
    {
        Queue::fake([ComputeClimateNormals::class]);
        $place = $this->korfu();
        $land = $this->submittedImport($place);
        $this->submittedImport($place, ClimateImport::TARGET_SEA, 'job-2');
        $land->update(['status' => ClimateImport::STATUS_IMPORTED]);

        app(ClimateFetchService::class)->finishBatchIfComplete('batch-1');
        Queue::assertNothingPushed();

        ClimateImport::where('cds_job_id', 'job-2')->update(['status' => ClimateImport::STATUS_FAILED]);
        app(ClimateFetchService::class)->finishBatchIfComplete('batch-1');
        app(ClimateFetchService::class)->finishBatchIfComplete('batch-1');
        Queue::assertPushed(ComputeClimateNormals::class, 1);
    }

    public function test_computation_notifies_everyone_who_edits_places_and_notes_a_failed_sea_import(): void
    {
        $editor = $this->createUserWithRole('editor');
        $author = $this->createUserWithRole('author');
        $trigger = User::factory()->create();
        $place = $this->korfu();
        $this->submittedImport($place)->update(['status' => ClimateImport::STATUS_IMPORTED, 'triggered_by' => $trigger->id]);
        $this->submittedImport($place, ClimateImport::TARGET_SEA, 'job-2')->update(['status' => ClimateImport::STATUS_FAILED, 'error' => 'Zeitüberschreitung']);
        $place->climateDays()->create(['date' => '2025-01-15', 'temp_max' => 12.0, 'temp_min' => 10.0, 'precip_mm' => 2.4]);

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $place->refresh();
        $this->assertSame(ClimateStatus::Review, $place->climate_status);
        $this->assertContains('Wassertemperatur konnte nicht geladen werden: Zeitüberschreitung', $place->climate_notes);
        $this->assertSame(1, $editor->notifications()->count());
        $this->assertSame(1, $trigger->notifications()->count());
        $this->assertSame(0, $author->notifications()->count());
        $this->assertStringContainsString('Korfu', $editor->notifications()->sole()->data['title']);
    }

    public function test_a_sea_fetch_without_any_water_value_names_the_land_grid_cell(): void
    {
        $editor = $this->createUserWithRole('editor');
        $place = $this->korfu();
        $place->update(['sea_lat' => 39.6258, 'sea_lon' => 19.9278]);
        $this->submittedImport($place)->update(['status' => ClimateImport::STATUS_IMPORTED]);
        $this->submittedImport($place, ClimateImport::TARGET_SEA, 'job-2')->update(['status' => ClimateImport::STATUS_IMPORTED]);
        $place->climateDays()->create(['date' => '2025-01-15', 'temp_max' => 12.0, 'temp_min' => 10.0, 'precip_mm' => 2.4]);

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $note = 'Keine Wassertemperatur: Copernicus liefert am Rasterpunkt 39,75° N / 20,00° O keine Meereswerte, die Rasterzelle gilt als Land. Meerpunkt weiter ins offene Wasser schieben, speichern und neu abrufen.';
        $this->assertContains($note, $place->refresh()->climate_notes);
        $this->assertStringContainsString('Rasterpunkt 39,75° N / 20,00° O', $editor->notifications()->sole()->data['body']);
    }

    public function test_a_sea_fetch_with_water_values_adds_no_grid_note(): void
    {
        $place = $this->korfu();
        $this->submittedImport($place)->update(['status' => ClimateImport::STATUS_IMPORTED]);
        $this->submittedImport($place, ClimateImport::TARGET_SEA, 'job-2')->update(['status' => ClimateImport::STATUS_IMPORTED]);
        $place->climateDays()->create(['date' => '2025-01-15', 'temp_max' => 12.0, 'temp_min' => 10.0, 'precip_mm' => 2.4, 'sea_temp' => 16.0]);

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $this->assertEmpty(array_filter($place->refresh()->climate_notes ?? [], fn (string $note): bool => str_starts_with($note, 'Keine Wassertemperatur')));
    }

    public function test_without_any_land_data_nothing_is_computed(): void
    {
        $editor = $this->createUserWithRole('editor');
        $place = $this->korfu(withSea: false);
        $this->submittedImport($place)->update(['status' => ClimateImport::STATUS_FAILED, 'error' => 'Request too large']);

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $this->assertSame(ClimateStatus::None, $place->refresh()->climate_status);
        $this->assertStringContainsString('Request too large', $editor->notifications()->sole()->data['body']);
    }
}
