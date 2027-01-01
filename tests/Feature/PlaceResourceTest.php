<?php

namespace Tests\Feature;

use App\Enums\ClimateMetric;
use App\Enums\ClimateStatus;
use App\Enums\Crowds;
use App\Enums\TrafficLight;
use App\Filament\Resources\PlaceResource;
use App\Filament\Resources\PlaceResource\Pages\CreatePlace;
use App\Filament\Resources\PlaceResource\Pages\EditPlace;
use App\Filament\Resources\PlaceResource\RelationManagers\ClimateImportsRelationManager;
use App\Filament\Resources\PlaceResource\RelationManagers\ClimateNormalsRelationManager;
use App\Filament\Resources\PlaceResource\RelationManagers\ClimateReferencesRelationManager;
use App\Filament\Resources\PlaceResource\RelationManagers\EventsRelationManager;
use App\Filament\Resources\PlaceResource\RelationManagers\MonthsRelationManager;
use App\Jobs\SubmitEra5Request;
use App\Models\ClimateNormal;
use App\Models\Country;
use App\Models\Place;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class PlaceResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validPlaceData(): array
    {
        return [
            'key' => 'korfu',
            'name_de' => 'Korfu',
            'name_en' => 'Corfu',
            'country_id' => Country::factory()->create()->id,
            'timezone' => 'Europe/Athens',
            'land_lat' => 39.62,
            'land_lon' => 19.92,
            'sea_lat' => 39.60,
            'sea_lon' => 19.95,
            'viator_destination_id' => '1234',
            'viator_tags' => ['21972'],
            'gyg_radius_km' => 20,
            'wp_category_slug' => 'korfu',
            'wp_category_slug_en' => 'corfu',
        ];
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get(PlaceResource::getUrl('index'))->assertRedirect('/admin/login');
    }

    public function test_editor_can_render_list_create_and_edit_pages(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();

        $this->get(PlaceResource::getUrl('index'))->assertSuccessful();
        $this->get(PlaceResource::getUrl('create'))->assertSuccessful();
        $this->get(PlaceResource::getUrl('edit', ['record' => $place]))->assertSuccessful();
    }

    public function test_list_shows_whether_climate_data_exists(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        Place::factory()->create(['name_de' => 'Korfu']);
        Place::factory()->create([
            'name_de' => 'Lissabon',
            'climate_status' => ClimateStatus::Review,
            'climate_computed_at' => '2026-12-10 12:00:00',
        ]);

        $this->get(PlaceResource::getUrl('index'))
            ->assertSuccessful()
            ->assertSeeInOrder(['Korfu', 'Keine Daten'])
            ->assertSeeInOrder(['Lissabon', 'Prüfen', '10.12.2026']);
    }

    public function test_edit_page_shows_climate_status_and_notes(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create([
            'climate_status' => ClimateStatus::Review,
            'climate_notes' => ['Keine Referenzwerte hinterlegt.'],
            'climate_computed_at' => '2026-12-10 12:00:00',
        ]);

        $this->get(PlaceResource::getUrl('edit', ['record' => $place]))
            ->assertSuccessful()
            ->assertSee('Prüfen')
            ->assertSee('Keine Referenzwerte hinterlegt.')
            ->assertSee('10.12.2026');
    }

    public function test_climate_normals_are_listed_per_period_and_month(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();
        $reference = $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => 7, 'year_from' => 1991, 'year_to' => 2020,
            'temp_max' => 26.3, 'temp_min' => 22.4, 'precip_mm' => 10.7, 'rain_days' => 2, 'missing_years' => [],
        ]);
        $recent = $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_RECENT, 'month' => 7, 'year_from' => 2022, 'year_to' => 2026,
            'temp_max' => 28.7, 'temp_min' => 23.8, 'precip_mm' => 4.7, 'rain_days' => 1, 'missing_years' => [],
        ]);

        Livewire::test(ClimateNormalsRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ])
            ->assertCanSeeTableRecords([$reference, $recent])
            ->assertSee('Juli')
            ->assertSee('2022–2026')
            ->assertSee('28.7');
    }

    public function test_editor_can_release_climate_data_in_review(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['climate_status' => ClimateStatus::Review]);
        $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => 8, 'year_from' => 1991, 'year_to' => 2020,
            'temp_max' => 27.1, 'temp_min' => 23.2, 'precip_mm' => 18.5, 'rain_days' => 2, 'missing_years' => [],
        ]);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->assertActionVisible('releaseClimate')
            ->callAction('releaseClimate');

        $this->assertSame(ClimateStatus::Released, $place->refresh()->climate_status);
        $this->assertSame(3, $place->climateReferences()->count());
    }

    public function test_release_is_hidden_unless_status_is_review(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['climate_status' => ClimateStatus::Ok]);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->assertActionHidden('releaseClimate');
    }

    /**
     * Place with computed 1991–2020 values incl. water, but references only from before the sea point existed.
     */
    private function placeWithoutSeaReferences(ClimateStatus $status): Place
    {
        $place = Place::factory()->create(['climate_status' => $status]);
        $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => 8, 'year_from' => 1991, 'year_to' => 2020,
            'temp_max' => 27.1, 'temp_min' => 23.2, 'precip_mm' => 18.5, 'rain_days' => 2, 'sea_temp' => 25.9, 'missing_years' => [],
        ]);
        foreach ([ClimateMetric::TempMax, ClimateMetric::TempMin, ClimateMetric::PrecipMm] as $metric) {
            $place->climateReferences()->create(['month' => 8, 'metric' => $metric, 'value' => 20, 'source' => 'Freigabe']);
        }

        return $place;
    }

    public function test_editor_can_complete_missing_references_while_status_is_ok(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = $this->placeWithoutSeaReferences(ClimateStatus::Ok);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->assertActionVisible('completeReferences')
            ->callAction('completeReferences')
            ->assertNotified('Referenzwerte ergänzt: Wassertemperatur (°C)');

        $this->assertSame(4, $place->climateReferences()->count());
        $this->assertSame(ClimateStatus::Ok, $place->refresh()->climate_status);
    }

    public function test_complete_references_is_hidden_without_gaps_or_in_review(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $complete = $this->placeWithoutSeaReferences(ClimateStatus::Released);
        $complete->climateReferences()->create(['month' => 8, 'metric' => ClimateMetric::SeaTemp, 'value' => 25, 'source' => 'Freigabe']);

        Livewire::test(EditPlace::class, ['record' => $complete->getRouteKey()])
            ->assertActionHidden('completeReferences');

        Livewire::test(EditPlace::class, ['record' => $this->placeWithoutSeaReferences(ClimateStatus::Review)->getRouteKey()])
            ->assertActionHidden('completeReferences')
            ->assertActionVisible('releaseClimate');
    }

    public function test_reference_tab_is_called_check_values_and_explains_itself(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();

        Livewire::test(ClimateReferencesRelationManager::class, ['ownerRecord' => $place, 'pageClass' => EditPlace::class])
            ->assertSee('Prüfwerte 1991–2020')
            ->assertSee('Jede neue Berechnung des Mittels 1991–2020 wird mit diesen Werten verglichen');
    }

    public function test_editor_can_start_a_climate_fetch_once(): void
    {
        Queue::fake();
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->callAction('fetchClimate');

        $this->assertSame(1, $place->climateImports()->count());
        Queue::assertPushed(SubmitEra5Request::class, 1);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->assertActionDisabled('fetchClimate');
    }

    public function test_recompute_is_offered_once_daily_values_exist(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->assertActionHidden('recomputeClimate');

        $place->climateDays()->create(['date' => '2025-01-15', 'temp_max' => 12.0, 'temp_min' => 10.0, 'precip_mm' => 0.0]);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->callAction('recomputeClimate');

        $this->assertSame(ClimateStatus::Review, $place->refresh()->climate_status);
        $this->assertNotNull($place->climate_computed_at);
    }

    public function test_climate_imports_are_listed_with_status_and_error(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create();
        $import = $place->climateImports()->create([
            'batch_id' => 'batch-1', 'target' => 'sea', 'dataset' => 'reanalysis-era5-single-levels-timeseries',
            'variables' => ['sea_surface_temperature'], 'date_from' => '1990-12-31', 'date_to' => '2026-12-01',
            'status' => 'failed', 'error' => 'Zeitüberschreitung',
        ]);

        Livewire::test(ClimateImportsRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ])
            ->assertCanSeeTableRecords([$import])
            ->assertSee('Meer')
            ->assertSee('Zeitüberschreitung')
            ->assertSee('31.12.1990');
    }

    public function test_author_cannot_see_places(): void
    {
        $this->actingAs($this->createUserWithRole('author'));

        $this->get(PlaceResource::getUrl('index'))->assertForbidden();
    }

    public function test_editor_cannot_delete_but_admin_can(): void
    {
        $place = Place::factory()->create();

        $this->actingAs($this->createUserWithRole('editor'));
        $this->assertFalse(PlaceResource::canDelete($place));

        $this->actingAs($this->createUserWithRole('admin'));
        $this->assertTrue(PlaceResource::canDelete($place));
    }

    public function test_admin_can_create_a_place_with_all_fields(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $data = $this->validPlaceData();

        Livewire::test(CreatePlace::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $place = Place::where('key', 'korfu')->firstOrFail();
        $this->assertSame('Europe/Athens', $place->timezone);
        $this->assertSame(['21972'], $place->viator_tags);
        $this->assertEqualsWithDelta(39.60, $place->sea_lat, 0.0001);
        $this->assertSame(20, $place->gyg_radius_km);
        $this->assertSame('corfu', $place->wp_category_slug_en);
    }

    public function test_place_without_sea_coordinate_is_valid(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $data = array_merge($this->validPlaceData(), ['sea_lat' => null, 'sea_lon' => null]);

        Livewire::test(CreatePlace::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(Place::where('key', 'korfu')->firstOrFail()->sea_lat);
    }

    public function test_sea_coordinate_needs_both_latitude_and_longitude(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $data = array_merge($this->validPlaceData(), ['sea_lon' => null]);

        Livewire::test(CreatePlace::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasFormErrors(['sea_lon']);
    }

    /**
     * @return array<string, mixed>
     */
    private function placeNameData(): array
    {
        return [
            'name_de' => 'Korfu',
            'name_en' => 'Corfu',
            'country_id' => Country::factory()->create(['name_en' => 'Greece'])->id,
        ];
    }

    public function test_coordinate_search_uses_english_name_and_country_and_fills_the_land_point(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '39.6242987', 'lon' => '19.9216712']])]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm($this->placeNameData())
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertSet('data.land_lat', 39.6243)
            ->assertSet('data.land_lon', 19.9217)
            ->assertSet('data.land_map', ['lat' => 39.6243, 'lng' => 19.9217])
            ->assertSet('data.sea_map', ['lat' => 39.6243, 'lng' => 19.9217])
            ->assertSet('data.sea_lat', null)
            ->assertDispatched('refreshMap')
            ->assertNotified('Koordinaten gefunden');

        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Corfu, Greece');
    }

    public function test_coordinate_search_keeps_an_existing_sea_point(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([['lat' => '39.6243', 'lon' => '19.9217']])]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(array_merge($this->placeNameData(), ['sea_lat' => 39.6, 'sea_lon' => 19.95]))
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertSet('data.sea_lat', 39.6)
            ->assertSet('data.sea_map', ['lat' => 39.6, 'lng' => 19.95]);
    }

    public function test_coordinate_search_without_english_name_sends_nothing(): void
    {
        Http::fake();
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertNotified('Name (EN) fehlt');

        Http::assertNothingSent();
    }

    public function test_coordinate_search_reports_no_result(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm($this->placeNameData())
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertSet('data.land_lat', null)
            ->assertNotified('Nichts gefunden');
    }

    public function test_coordinate_search_reports_http_and_connection_failures(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 500)]);
        Livewire::test(CreatePlace::class)
            ->fillForm($this->placeNameData())
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertNotified('Suche fehlgeschlagen');

        Http::fake(fn () => throw new ConnectionException('timeout'));
        Livewire::test(CreatePlace::class)
            ->fillForm($this->placeNameData())
            ->callFormComponentAction('find_coordinatesAction', 'find_coordinates')
            ->assertNotified('Suche fehlgeschlagen');
    }

    public function test_maps_appear_once_the_land_point_is_set(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->assertFormFieldIsHidden('land_map')
            ->assertFormFieldIsHidden('sea_map')
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->assertFormFieldIsVisible('land_map')
            ->assertFormFieldIsVisible('sea_map');
    }

    public function test_moving_a_map_writes_its_rounded_point_into_the_fields(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->set('data.sea_map', ['lat' => 39.612345678, 'lng' => 19.987654321])
            ->assertSet('data.sea_lat', 39.6123)
            ->assertSet('data.sea_lon', 19.9877)
            ->set('data.land_map', ['lat' => 39.700001, 'lng' => 19.800009])
            ->assertSet('data.land_lat', 39.7)
            ->assertSet('data.land_lon', 19.8)
            ->assertSet('data.sea_lat', 39.6123);
    }

    public function test_sea_map_reporting_its_start_at_the_land_point_does_not_set_a_sea_point(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->set('data.sea_map', ['lat' => 39.6200000001, 'lng' => 19.92])
            ->assertSet('data.sea_lat', null)
            ->assertSet('data.sea_lon', null);
    }

    public function test_moving_the_land_map_moves_the_sea_map_along_while_there_is_no_sea_point(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->set('data.land_map', ['lat' => 39.7, 'lng' => 19.8])
            ->assertSet('data.sea_map', ['lat' => 39.7, 'lng' => 19.8])
            ->set('data.sea_map', ['lat' => 39.7, 'lng' => 19.8])
            ->assertSet('data.sea_lat', null);
    }

    public function test_maps_zoom_with_ctrl_and_wheel_and_explain_it_on_plain_scrolling(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create(['land_lat' => 39.62, 'land_lon' => 19.92]);

        $this->get(PlaceResource::getUrl('edit', ['record' => $place]))
            ->assertSuccessful()
            ->assertSee('event.ctrlKey || event.metaKey', false)
            ->assertSee('Zum Zoomen Strg bzw. ⌘ gedrückt halten und scrollen', false);
    }

    public function test_maps_zoom_only_with_buttons_and_stay_below_overlays(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $component = Livewire::test(CreatePlace::class)->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92]);

        foreach (['land_map', 'sea_map'] as $map) {
            $component->assertFormFieldExists($map, function ($field): bool {
                $controls = json_decode($field->getMapConfig(), true)['controls'];

                return $controls['scrollWheelZoom'] === false
                    && $controls['zoomControl'] === true
                    && str_contains($field->getExtraStyle(), 'isolation: isolate');
            });
        }
    }

    public function test_sea_map_names_the_copernicus_grid_point_with_a_map_link(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92, 'sea_lat' => 39.6258, 'sea_lon' => 19.9278])
            ->assertFormFieldExists('sea_map', fn ($field): bool => str_contains((string) $field->getHelperText(), 'Rasterpunkt 39,75° N / 20,00° O')
                && str_contains((string) $field->getHelperText(), 'https://www.openstreetmap.org/?mlat=39.75&amp;mlon=20&amp;zoom=10'));
    }

    public function test_sea_map_without_sea_point_names_no_grid_point(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->assertFormFieldExists('sea_map', fn ($field): bool => ! str_contains((string) $field->getHelperText(), 'Rasterpunkt'));
    }

    public function test_typing_coordinates_moves_the_maps(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->fillForm(['land_lat' => 39.62, 'land_lon' => 19.92])
            ->assertNotDispatched('refreshMap')
            ->set('data.land_lat', 39.7)
            ->assertSet('data.land_map', ['lat' => 39.7, 'lng' => 19.92])
            ->assertSet('data.sea_map', ['lat' => 39.7, 'lng' => 19.92])
            ->assertDispatched('refreshMap')
            ->set('data.sea_lat', 39.6)
            ->set('data.sea_lon', 19.95)
            ->assertSet('data.sea_map', ['lat' => 39.6, 'lng' => 19.95]);
    }

    public function test_edit_page_opens_the_maps_at_the_saved_points(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $withSea = Place::factory()->create(['land_lat' => 39.62, 'land_lon' => 19.92, 'sea_lat' => 39.6, 'sea_lon' => 19.95]);
        $withoutSea = Place::factory()->create(['land_lat' => 48.2, 'land_lon' => 16.37, 'sea_lat' => null, 'sea_lon' => null]);

        Livewire::test(EditPlace::class, ['record' => $withSea->getRouteKey()])
            ->assertSet('data.land_map', ['lat' => 39.62, 'lng' => 19.92])
            ->assertSet('data.sea_map', ['lat' => 39.6, 'lng' => 19.95]);

        Livewire::test(EditPlace::class, ['record' => $withoutSea->getRouteKey()])
            ->assertSet('data.sea_map', ['lat' => 48.2, 'lng' => 16.37])
            ->assertSet('data.sea_lat', null);
    }

    public function test_create_validates_key_timezone_and_coordinates(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $data = array_merge($this->validPlaceData(), [
            'key' => 'Korfu Insel',
            'timezone' => 'Mars/Olympus',
            'land_lat' => 91,
            'land_lon' => -181,
        ]);

        Livewire::test(CreatePlace::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasFormErrors(['key', 'timezone', 'land_lat', 'land_lon']);
    }

    public function test_category_slugs_must_be_lowercase_letters_digits_and_hyphens(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $data = array_merge($this->validPlaceData(), ['wp_category_slug' => 'Korfu Stadt', 'wp_category_slug_en' => 'corfu/town']);

        Livewire::test(CreatePlace::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasFormErrors(['wp_category_slug', 'wp_category_slug_en']);
    }

    public function test_category_slug_help_explains_the_slug_is_not_the_category_path(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreatePlace::class)
            ->assertFormFieldExists('wp_category_slug', fn ($field): bool => str_contains((string) $field->getHelperText(), 'nicht griechenland/korfu'))
            ->assertFormFieldExists('wp_category_slug_en', fn ($field): bool => str_contains((string) $field->getHelperText(), 'nicht greece/corfu'))
            ->fillForm(array_merge($this->validPlaceData(), ['wp_category_slug' => 'griechenland/korfu']))
            ->call('create')
            ->assertHasFormErrors(['wp_category_slug']);
    }

    public function test_key_must_be_unique(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        Place::factory()->create(['key' => 'korfu']);

        Livewire::test(CreatePlace::class)
            ->fillForm($this->validPlaceData())
            ->call('create')
            ->assertHasFormErrors(['key' => 'unique']);
    }

    public function test_editing_keeps_the_own_key_valid(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create(['key' => 'korfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->fillForm(['name_de' => 'Kerkyra'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Kerkyra', $place->refresh()->name_de);
    }

    public function test_new_place_gets_all_twelve_months_unrated(): void
    {
        $place = Place::factory()->create();

        $this->assertSame(range(1, 12), $place->months()->pluck('month')->all());
        $this->assertSame(0, $place->months()->whereNotNull('rating_weather')->orWhereNotNull('rating_swim')->orWhereNotNull('crowds')->count());
    }

    public function test_backfill_migration_adds_only_the_missing_months(): void
    {
        $place = Place::factory()->create();
        $place->months()->where('month', '>', 1)->delete();
        $place->months()->where('month', 1)->update(['rating_weather' => 'green', 'rating_swim' => 'red', 'crowds' => 'ruhig']);

        (require database_path('migrations/2026_12_15_120001_add_missing_place_months.php'))->up();

        $this->assertSame(range(1, 12), $place->months()->pluck('month')->all());
        $january = $place->months()->where('month', 1)->sole();
        $this->assertSame(TrafficLight::Green, $january->rating_weather);
        $this->assertSame(Crowds::Quiet, $january->crowds);
        $this->assertNull($place->months()->where('month', 2)->sole()->rating_weather);
    }

    public function test_month_list_shows_all_twelve_months_without_create_edit_or_delete(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create();

        Livewire::test(MonthsRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ])
            ->assertCanSeeTableRecords($place->months)
            ->assertSee('Januar')
            ->assertSee('Dezember')
            ->assertTableActionDoesNotExist('create')
            ->assertTableActionDoesNotExist('edit')
            ->assertTableActionDoesNotExist('delete');
    }

    public function test_month_ratings_are_saved_straight_from_the_list(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create();
        $october = $place->months()->where('month', 10)->sole();

        $component = Livewire::test(MonthsRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ]);

        $component->call('updateTableColumnState', 'rating_weather', (string) $october->getKey(), TrafficLight::Yellow->value);
        $component->call('updateTableColumnState', 'rating_swim', (string) $october->getKey(), TrafficLight::Green->value);
        $component->call('updateTableColumnState', 'crowds', (string) $october->getKey(), Crowds::Quiet->value);

        $october->refresh();
        $this->assertSame(TrafficLight::Yellow, $october->rating_weather);
        $this->assertSame(TrafficLight::Green, $october->rating_swim);
        $this->assertSame(Crowds::Quiet, $october->crowds);

        $component->call('updateTableColumnState', 'rating_weather', (string) $october->getKey(), null);
        $this->assertNull($october->refresh()->rating_weather);

        $component->call('updateTableColumnState', 'crowds', (string) $october->getKey(), 'busy');
        $this->assertSame(Crowds::Quiet, $october->refresh()->crowds);
    }

    public function test_event_end_must_not_be_before_start(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create();

        Livewire::test(EventsRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ])->callTableAction('create', data: [
            'date_start' => '2027-05-02',
            'date_end' => '2027-05-01',
            'title_de' => 'Orthodoxes Ostern',
            'title_en' => 'Orthodox Easter',
        ])->assertHasTableActionErrors(['date_end']);

        $this->assertSame(0, $place->events()->count());
    }

    public function test_event_month_follows_the_start_date(): void
    {
        $place = Place::factory()->create();

        $event = $place->events()->create([
            'date_start' => '2027-05-02',
            'date_end' => '2027-05-02',
            'title_de' => 'Orthodoxes Ostern',
            'title_en' => 'Orthodox Easter',
        ]);

        $this->assertSame(5, $event->month());
    }

    public function test_climate_reference_can_be_added(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $place = Place::factory()->create();

        Livewire::test(ClimateReferencesRelationManager::class, [
            'ownerRecord' => $place,
            'pageClass' => EditPlace::class,
        ])->callTableAction('create', data: [
            'month' => 8,
            'metric' => ClimateMetric::TempMax->value,
            'value' => 32.6,
            'source' => 'Prompt, Korfu 1991–2020',
        ])->assertHasNoTableActionErrors();

        $reference = $place->climateReferences()->sole();
        $this->assertSame(ClimateMetric::TempMax, $reference->metric);
        $this->assertEqualsWithDelta(32.6, $reference->value, 0.001);
    }

    public function test_editor_gets_the_research_prompt_for_the_chosen_language_and_pages(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['name_de' => 'Korfu', 'name_en' => 'Corfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->mountAction('researchPrompt')
            ->assertSee('- Ort: Korfu')
            ->assertSee('- Seiten: Übersicht, Frühling, Sommer, Herbst, Winter')
            ->assertSee('- Reisejahr: '.(now()->year + 1))
            ->setActionData(['language' => 'en', 'year' => 2028])
            ->set('mountedActionsData.0.seasons', ['autumn'])
            ->assertSee('- Ort: Corfu')
            ->assertSee('- Seiten: Herbst')
            ->assertSee('- Reisejahr: 2028')
            ->assertSee('Kopieren');
    }

    public function test_research_prompt_copy_button_uses_the_filament_button(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['name_de' => 'Korfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->mountAction('researchPrompt')
            ->assertSeeHtml('fi-btn')
            ->assertSeeHtml('navigator.clipboard.writeText($refs.prompt.innerText)')
            ->assertDontSeeHtml('bg-primary-600');
    }

    public function test_research_prompt_survives_an_empty_page_selection_and_year(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['name_de' => 'Korfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->mountAction('researchPrompt')
            ->set('mountedActionsData.0.seasons', [])
            ->setActionData(['year' => ''])
            ->assertHasNoActionErrors()
            ->assertSee('- Ort: Korfu')
            ->assertSee('- Reisejahr: '.(now()->year + 1));
    }

    public function test_research_prompt_asks_for_part_a_in_german_and_not_in_english_by_default(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu', 'name_en' => 'Corfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->mountAction('researchPrompt')
            ->assertActionDataSet(['with_ratings' => true])
            ->assertSee('"target": "travelworker"')
            ->set('mountedActionsData.0.language', 'en')
            ->assertActionDataSet(['with_ratings' => false])
            ->assertSee('Teil A entfällt')
            ->assertDontSee('"target": "travelworker"')
            ->set('mountedActionsData.0.with_ratings', true)
            ->assertSee('"target": "travelworker"');
    }

    public function test_editor_imports_part_a_of_the_research_answer(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['key' => 'korfu']);
        $section = "### E. Import\n\n```json\n".json_encode([
            'target' => 'travelworker', 'place' => 'korfu', 'year' => 2027,
            'months' => [['month' => 5, 'weather' => 'green', 'swim' => 'yellow', 'crowds' => 'mittel']],
            'events' => [['title_de' => 'Ostern', 'title_en' => 'Easter', 'start' => '2027-05-01', 'end' => '2027-05-02']],
        ])."\n```";

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->callAction('importResearch', ['text' => $section])
            ->assertHasNoActionErrors()
            ->assertNotified('Recherche importiert')
            ->assertDispatched('research-imported');

        $this->assertTrue($place->months()->where('month', 5)->sole()->isRated());
        $this->assertSame(1, $place->events()->count());
    }

    public function test_a_failed_research_import_shows_the_reason_and_saves_nothing(): void
    {
        $this->actingAs($this->createUserWithRole('editor'));
        $place = Place::factory()->create(['key' => 'korfu']);

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->callAction('importResearch', ['text' => '{"target": "travelworker", "place": "kreta", "months": [{"month": 1, "weather": "red"}]}'])
            ->assertNotified('Import fehlgeschlagen');

        $this->assertNull($place->months()->where('month', 1)->sole()->rating_weather);
    }
}
