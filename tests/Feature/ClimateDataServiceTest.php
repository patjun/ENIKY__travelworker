<?php

namespace Tests\Feature;

use App\Enums\ClimateMetric;
use App\Enums\ClimateStatus;
use App\Exceptions\ClimateDataException;
use App\Models\ClimateDay;
use App\Models\ClimateImport;
use App\Models\ClimateNormal;
use App\Models\Place;
use App\Services\CdsClient;
use App\Services\ClimateDataService;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class ClimateDataServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Stores a ZIP with one CSV of hourly values for the given UTC hours and creates the import for it.
     *
     * @param  array<string, callable(int): string>  $columns  variable => value for the hour index
     */
    private function importWithFile(Place $place, string $target, string $startUtc, int $hours, array $columns): ClimateImport
    {
        $start = CarbonImmutable::parse($startUtc, 'UTC');
        $csv = 'valid_time,'.implode(',', array_keys($columns)).",latitude,longitude\n";

        for ($i = 0; $i < $hours; $i++) {
            $values = array_map(fn (callable $value): string => $value($i), $columns);
            $csv .= $start->addHours($i)->format('Y-m-d H:i:s').','.implode(',', $values).",39.6,19.9\n";
        }

        $path = "climate/{$place->key}/{$target}/".Str::random(8).'.zip';
        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($path), ZipArchive::CREATE);
        $zip->addFromString('data.csv', $csv);
        $zip->close();

        return ClimateImport::create([
            'place_id' => $place->id,
            'batch_id' => (string) Str::uuid(),
            'target' => $target,
            'dataset' => $target === ClimateImport::TARGET_LAND ? CdsClient::DATASET_LAND : CdsClient::DATASET_SEA,
            'variables' => array_keys($columns),
            'date_from' => $start->toDateString(),
            'date_to' => $start->addHours($hours)->toDateString(),
            'status' => ClimateImport::STATUS_DOWNLOADED,
            'file_path' => $path,
        ]);
    }

    private function placeWithStorage(): Place
    {
        $place = Place::factory()->create(['key' => 'korfu', 'timezone' => 'Europe/Athens']);
        Storage::disk('local')->makeDirectory('climate/korfu/land');
        Storage::disk('local')->makeDirectory('climate/korfu/sea');

        return $place;
    }

    /**
     * Fills climate_days with the same values every day from 1991 to 2025.
     */
    private function fillDays(Place $place, float $tempMax = 30.0, ?float $seaTemp = 25.0): void
    {
        $rows = [];

        foreach (CarbonPeriod::create('1991-01-01', '2025-12-31') as $date) {
            $rows[] = [
                'place_id' => $place->id,
                'date' => $date->toDateString(),
                'temp_max' => $tempMax,
                'temp_min' => 20.0,
                'precip_mm' => $date->day === 1 ? 31.0 : 0.0,
                'sea_temp' => $seaTemp,
            ];
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            ClimateDay::insert($chunk);
        }
    }

    public function test_land_and_sea_imports_only_write_their_own_columns(): void
    {
        $place = $this->placeWithStorage();
        $land = $this->importWithFile($place, ClimateImport::TARGET_LAND, '2025-01-14 22:00:00', 25, [
            't2m' => fn (int $i): string => (string) (283.15 + $i % 3),
            'tp' => fn (): string => '0.0001',
        ]);
        $sea = $this->importWithFile($place, ClimateImport::TARGET_SEA, '2025-01-14 22:00:00', 24, [
            'sst' => fn (): string => '290.15',
        ]);
        $service = app(ClimateDataService::class);

        $service->importDays($land);
        $service->importDays($sea);
        $service->importDays($land);

        $day = $place->climateDays()->sole();
        $this->assertSame('2025-01-15', $day->date->toDateString());
        $this->assertEqualsWithDelta(12.0, $day->temp_max, 0.001);
        $this->assertEqualsWithDelta(10.0, $day->temp_min, 0.001);
        $this->assertEqualsWithDelta(2.4, $day->precip_mm, 0.001);
        $this->assertEqualsWithDelta(17.0, $day->sea_temp, 0.001);
    }

    public function test_values_outside_physical_limits_fail_and_write_nothing(): void
    {
        $place = $this->placeWithStorage();
        $land = $this->importWithFile($place, ClimateImport::TARGET_LAND, '2025-01-14 22:00:00', 24, [
            't2m' => fn (): string => '400.0',
        ]);

        try {
            app(ClimateDataService::class)->importDays($land);
            $this->fail('Expected a ClimateDataException.');
        } catch (ClimateDataException) {
            $this->assertSame(0, $place->climateDays()->count());
        }
    }

    public function test_compute_stores_both_periods_and_is_ok_when_references_match(): void
    {
        $place = Place::factory()->create();
        $this->fillDays($place);
        $place->climateReferences()->create(['month' => 8, 'metric' => ClimateMetric::TempMax, 'value' => 31.5]);
        $this->travelTo('2026-12-10 12:00:00');

        app(ClimateDataService::class)->computeNormals($place);

        $place->refresh();
        $this->assertSame(ClimateStatus::Ok, $place->climate_status);
        $this->assertSame([], $place->climate_notes);
        $this->assertSame('2026-12-10', $place->climate_computed_at->toDateString());

        $august = $place->climateNormals()->where('period', ClimateNormal::PERIOD_REFERENCE)->where('month', 8)->sole();
        $this->assertSame([1991, 2020], [$august->year_from, $august->year_to]);
        $this->assertSame(30.0, $august->temp_max);
        $this->assertSame(31.0, $august->precip_mm);
        $this->assertSame(1, $august->rain_days);
        $this->assertSame(25.0, $august->sea_temp);

        $recent = $place->climateNormals()->where('period', ClimateNormal::PERIOD_RECENT)->where('month', 8)->sole();
        $this->assertSame([2021, 2025], [$recent->year_from, $recent->year_to]);
        $this->assertSame(24, $place->climateNormals()->count());
    }

    public function test_release_adopts_the_values_as_references_so_the_next_run_is_ok(): void
    {
        $place = Place::factory()->create();
        $this->fillDays($place, seaTemp: null);
        $service = app(ClimateDataService::class);

        $service->computeNormals($place);
        $this->assertSame(ClimateStatus::Review, $place->refresh()->climate_status);
        $this->assertSame(['Keine Referenzwerte hinterlegt.'], $place->climate_notes);

        $service->release($place);
        $this->assertSame(ClimateStatus::Released, $place->refresh()->climate_status);
        $this->assertSame(36, $place->climateReferences()->count());
        $this->assertEqualsWithDelta(30.0, $place->climateReferences()->where('month', 8)->where('metric', 'temp_max')->value('value'), 0.001);

        $service->computeNormals($place);
        $this->assertSame(ClimateStatus::Ok, $place->refresh()->climate_status);
    }

    public function test_release_is_only_possible_for_review(): void
    {
        $place = Place::factory()->create();

        $this->expectException(\LogicException::class);

        app(ClimateDataService::class)->release($place);
    }

    public function test_complete_references_adds_only_metrics_without_any_reference(): void
    {
        $place = Place::factory()->create(['climate_status' => ClimateStatus::Ok]);
        foreach ([1, 2] as $month) {
            $place->climateNormals()->create([
                'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => $month, 'year_from' => 1991, 'year_to' => 2020,
                'temp_max' => 12.0, 'temp_min' => 8.0, 'precip_mm' => 140.0, 'rain_days' => 13, 'sea_temp' => 15.4, 'missing_years' => [],
            ]);
        }
        $place->climateReferences()->create(['month' => 1, 'metric' => ClimateMetric::TempMax, 'value' => 11.0, 'source' => 'Station']);
        $service = app(ClimateDataService::class);

        $this->assertSame([ClimateMetric::TempMin, ClimateMetric::PrecipMm, ClimateMetric::SeaTemp], $service->missingReferenceMetrics($place));

        $this->assertSame(6, $service->completeReferences($place));

        $this->assertSame(7, $place->climateReferences()->count());
        $this->assertSame(1, $place->climateReferences()->where('metric', 'temp_max')->count());
        $this->assertEqualsWithDelta(11.0, $place->climateReferences()->where('metric', 'temp_max')->value('value'), 0.001);
        $this->assertEqualsWithDelta(15.4, $place->climateReferences()->where('month', 2)->where('metric', 'sea_temp')->value('value'), 0.001);
        $this->assertStringStartsWith('Berechnet 1991–2020, ergänzt am ', $place->climateReferences()->where('metric', 'sea_temp')->value('source'));
        $this->assertSame(ClimateStatus::Ok, $place->refresh()->climate_status);
        $this->assertSame([], $service->missingReferenceMetrics($place));
    }

    public function test_metrics_without_computed_values_are_not_missing(): void
    {
        $place = Place::factory()->create();
        $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => 1, 'year_from' => 1991, 'year_to' => 2020,
            'temp_max' => 12.0, 'temp_min' => 8.0, 'precip_mm' => 140.0, 'rain_days' => 13, 'sea_temp' => null, 'missing_years' => [],
        ]);

        $this->assertNotContains(ClimateMetric::SeaTemp, app(ClimateDataService::class)->missingReferenceMetrics($place));
    }
}
