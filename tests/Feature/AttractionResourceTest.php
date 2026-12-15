<?php

namespace Tests\Feature;

use App\Filament\Resources\AttractionResource;
use App\Filament\Resources\AttractionResource\Pages\CreateAttraction;
use App\Filament\Resources\AttractionResource\Pages\EditAttraction;
use App\Filament\Resources\AttractionResource\Pages\ListAttractions;
use App\Jobs\ProcessDataForSeoOrchestrator;
use App\Models\AccessibilityAttribute;
use App\Models\Attraction;
use App\Models\City;
use App\Models\Country;
use App\Models\Currency;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Tabs\Tab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttractionResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Set the current panel for Filament testing
        Filament::setCurrentPanel(
            Filament::getPanel('admin')
        );
    }

    // ===== Authentication Tests =====

    public function test_unauthenticated_users_cannot_access_attraction_list_page(): void
    {
        $response = $this->get(AttractionResource::getUrl('index'));

        $response->assertRedirect('/admin/login');
    }

    public function test_unauthenticated_users_cannot_access_attraction_create_page(): void
    {
        $response = $this->get(AttractionResource::getUrl('create'));

        $response->assertRedirect('/admin/login');
    }

    public function test_unauthenticated_users_cannot_access_attraction_edit_page(): void
    {
        $attraction = Attraction::factory()->create();

        $response = $this->get(AttractionResource::getUrl('edit', ['record' => $attraction]));

        $response->assertRedirect('/admin/login');
    }

    // ===== Authenticated User Tests =====

    public function test_authenticated_users_can_render_attraction_list_page(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $response = $this->get(AttractionResource::getUrl('index'));

        $response->assertSuccessful();
    }

    public function test_authenticated_users_can_render_attraction_create_page(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $response = $this->get(AttractionResource::getUrl('create'));

        $response->assertSuccessful();
    }

    public function test_authenticated_users_can_render_attraction_edit_page(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $response = $this->get(AttractionResource::getUrl('edit', ['record' => $attraction]));

        $response->assertSuccessful();
    }

    // ===== List Page Functionality Tests =====

    public function test_can_list_attractions(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attractions = Attraction::factory()->count(5)->create();

        Livewire::test(ListAttractions::class)
            ->assertCanSeeTableRecords($attractions);
    }

    public function test_last_modified_column_is_visible_by_default(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();
        $attraction->forceFill(['updated_at' => '2026-11-03 14:25:00'])->saveQuietly();

        Livewire::test(ListAttractions::class)
            ->assertTableColumnVisible('updated_at')
            ->assertTableColumnStateSet('updated_at', '2026-11-03 14:25:00', $attraction)
            ->assertSee('Last modified')
            ->assertSee('03.11.2026 15:25');
    }

    public function test_attractions_can_be_sorted_by_last_modified(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $older = Attraction::factory()->create(['en_name' => 'A Older']);
        $newer = Attraction::factory()->create(['en_name' => 'B Newer']);
        $oldest = Attraction::factory()->create(['en_name' => 'C Oldest']);
        $older->forceFill(['updated_at' => '2026-11-02 10:00:00'])->saveQuietly();
        $newer->forceFill(['updated_at' => '2026-11-05 10:00:00'])->saveQuietly();
        $oldest->forceFill(['updated_at' => '2026-10-01 10:00:00'])->saveQuietly();

        Livewire::test(ListAttractions::class)
            ->sortTable('updated_at', 'desc')
            ->assertCanSeeTableRecords([$newer, $older, $oldest], inOrder: true)
            ->sortTable('updated_at', 'asc')
            ->assertCanSeeTableRecords([$oldest, $older, $newer], inOrder: true);
    }

    public function test_can_search_attractions_by_name(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction1 = Attraction::factory()->create(['en_name' => 'Brandenburg Gate']);
        $attraction2 = Attraction::factory()->create(['en_name' => 'Eiffel Tower']);
        $attraction3 = Attraction::factory()->create(['en_name' => 'Colosseum']);

        Livewire::test(ListAttractions::class)
            ->searchTable('Brandenburg')
            ->assertCanSeeTableRecords([$attraction1])
            ->assertCanNotSeeTableRecords([$attraction2, $attraction3]);
    }

    public function test_can_filter_attractions_by_city(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $berlin = City::factory()->create(['name_de' => 'Berlin']);
        $paris = City::factory()->create(['name_de' => 'Paris']);

        $berlinAttractions = Attraction::factory()->count(2)->create(['city_id' => $berlin->id]);
        $parisAttractions = Attraction::factory()->count(2)->create(['city_id' => $paris->id]);

        Livewire::test(ListAttractions::class)
            ->filterTable('city_id', $berlin->id)
            ->assertCanSeeTableRecords($berlinAttractions)
            ->assertCanNotSeeTableRecords($parisAttractions);
    }

    public function test_can_filter_attractions_by_country(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $germany = Country::factory()->create(['name_de' => 'Deutschland', 'code' => 'DE']);
        $france = Country::factory()->create(['name_de' => 'Frankreich', 'code' => 'FR']);

        $germanCity = City::factory()->create(['country_id' => $germany->id]);
        $frenchCity = City::factory()->create(['country_id' => $france->id]);

        $germanAttractions = Attraction::factory()->count(2)->create(['city_id' => $germanCity->id]);
        $frenchAttractions = Attraction::factory()->count(2)->create(['city_id' => $frenchCity->id]);

        Livewire::test(ListAttractions::class)
            ->filterTable('country', $germany->id)
            ->assertCanSeeTableRecords($germanAttractions)
            ->assertCanNotSeeTableRecords($frenchAttractions);
    }

    // ===== Create Page Functionality Tests =====

    public function test_can_create_attraction(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        $newAttractionData = [
            'name' => 'Test Attraction DE',
            'en_name' => 'Test Attraction EN',
            'city_id' => $city->id,
            'street' => 'Test Street 123',
            'zip' => '12345',
            'website' => 'https://example.com',
            'en_website' => 'https://example.com',
            'rating_value' => 4.5,
            'rating_votes_count' => 100,
            'latitude' => 52.520008,
            'longitude' => 13.404954,
            'place_id' => 'test_place_id_123',
        ];

        Livewire::test(CreateAttraction::class)
            ->fillForm($newAttractionData)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Attraction::class, [
            'name' => 'Test Attraction DE',
            'en_name' => 'Test Attraction EN',
            'city_id' => $city->id,
            'place_id' => 'test_place_id_123',
        ]);
    }

    public function test_create_form_defaults_rating_fields_to_zero(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->assertFormSet([
                'rating_value' => '0.0',
                'rating_votes_count' => 0,
            ]);
    }

    public function test_can_create_attraction_with_default_rating(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Attraction With Default Rating',
                'en_name' => 'Attraction With Default Rating EN',
                'city_id' => $city->id,
                'street' => 'Test Street 123',
                'zip' => '12345',
                'website' => 'https://example.com',
                'en_website' => 'https://example.com',
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id_default_rating',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $attraction = Attraction::query()->where('place_id', 'test_place_id_default_rating')->firstOrFail();

        $this->assertEquals(0, $attraction->rating_value);
        $this->assertSame(0, (int) $attraction->rating_votes_count);
        $this->assertEmpty($attraction->rating_html);
        $this->assertStringNotContainsString('aggregateRating', (string) json_encode($attraction->structured_data));
    }

    public function test_create_attraction_validates_required_fields(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => '',
                'en_name' => '',
                'city_id' => null,
                'street' => '',
                'zip' => '',
                'website' => '',
                'en_website' => '',
                'rating_value' => null,
                'rating_votes_count' => null,
                'latitude' => null,
                'longitude' => null,
                'place_id' => '',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'name' => 'required',
                'en_name' => 'required',
                'city_id' => 'required',
                'street' => 'required',
                'zip' => 'required',
                'rating_value' => 'required',
                'rating_votes_count' => 'required',
                'latitude' => 'required',
                'longitude' => 'required',
                'place_id' => 'required',
            ])
            ->assertHasNoFormErrors(['website', 'en_website']);
    }

    public function test_can_create_attraction_without_website(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Attraction Without Website',
                'en_name' => 'Attraction Without Website EN',
                'city_id' => $city->id,
                'street' => 'Test Street 123',
                'zip' => '12345',
                'website' => '',
                'en_website' => '',
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id_without_website',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $attraction = Attraction::query()->where('place_id', 'test_place_id_without_website')->firstOrFail();

        $this->assertNull($attraction->website);
        $this->assertNull($attraction->en_website);
    }

    public function test_create_attraction_validates_email_format(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Test Attraction',
                'en_name' => 'Test Attraction EN',
                'city_id' => $city->id,
                'email' => 'invalid-email',
                'street' => 'Test Street',
                'zip' => '12345',
                'website' => 'https://example.com',
                'en_website' => 'https://example.com',
                'rating_value' => 4.5,
                'rating_votes_count' => 100,
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'email' => 'email',
            ]);
    }

    public function test_create_attraction_validates_url_format(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Test Attraction',
                'en_name' => 'Test Attraction EN',
                'city_id' => $city->id,
                'website' => 'invalid-url',
                'en_website' => 'another-invalid-url',
                'street' => 'Test Street',
                'zip' => '12345',
                'rating_value' => 4.5,
                'rating_votes_count' => 100,
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'website' => 'url',
                'en_website' => 'url',
            ]);
    }

    public function test_create_attraction_validates_rating_range(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Test Attraction',
                'en_name' => 'Test Attraction EN',
                'city_id' => $city->id,
                'street' => 'Test Street',
                'zip' => '12345',
                'website' => 'https://example.com',
                'en_website' => 'https://example.com',
                'rating_value' => 6.0, // Above maximum
                'rating_votes_count' => -1, // Below minimum
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id',
            ])
            ->call('create')
            ->assertHasFormErrors([
                'rating_value' => 'max',
                'rating_votes_count' => 'min',
            ]);
    }

    // ===== Edit Page Functionality Tests =====

    public function test_can_retrieve_attraction_data_for_editing(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, [
            'record' => $attraction->getRouteKey(),
        ])
            ->assertFormSet([
                'name' => $attraction->name,
                'en_name' => $attraction->en_name,
                'city_id' => $attraction->city_id,
                'street' => $attraction->street,
                'place_id' => $attraction->place_id,
            ]);
    }

    public function test_can_save_attraction_changes(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();
        $newCity = City::factory()->create();

        $updatedData = [
            'name' => 'Updated Attraction DE',
            'en_name' => 'Updated Attraction EN',
            'city_id' => $newCity->id,
            'street' => 'Updated Street 456',
            'zip' => '54321',
            'website' => 'https://updated-example.com',
            'en_website' => 'https://updated-example.com',
            'rating_value' => 3.8,
            'rating_votes_count' => 250,
            'latitude' => 51.5074,
            'longitude' => -0.1278,
            'place_id' => 'updated_place_id',
        ];

        Livewire::test(EditAttraction::class, [
            'record' => $attraction->getRouteKey(),
        ])
            ->fillForm($updatedData)
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction->refresh();
        $this->assertEquals($updatedData['name'], $attraction->name);
        $this->assertEquals($updatedData['en_name'], $attraction->en_name);
        $this->assertEquals($updatedData['city_id'], $attraction->city_id);
        $this->assertEquals($updatedData['place_id'], $attraction->place_id);
    }

    public function test_can_delete_attraction(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, [
            'record' => $attraction->getRouteKey(),
        ])
            ->callAction('delete');

        // Since Attraction uses SoftDeletes, check that it's soft deleted
        $this->assertSoftDeleted($attraction);
    }

    // ===== Relationship Tests =====

    public function test_can_create_city_from_attraction_form(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $country = Country::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Test Attraction',
                'en_name' => 'Test Attraction EN',
                'street' => 'Test Street',
                'zip' => '12345',
                'website' => 'https://example.com',
                'en_website' => 'https://example.com',
                'rating_value' => 4.5,
                'rating_votes_count' => 100,
                'latitude' => 52.520008,
                'longitude' => 13.404954,
                'place_id' => 'test_place_id',
            ])
            ->callFormComponentAction('city_id', 'createOption', [
                'country_id' => $country->id,
                'name_de' => 'Neue Stadt',
                'name_en' => 'New City',
            ]);

        $this->assertDatabaseHas(City::class, [
            'country_id' => $country->id,
            'name_de' => 'Neue Stadt',
            'name_en' => 'New City',
        ]);
    }

    public function test_can_associate_accessibility_attributes(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();
        $accessibilityAttributes = AccessibilityAttribute::factory()->count(3)->create();

        $attractionData = [
            'name' => 'Accessible Attraction',
            'en_name' => 'Accessible Attraction EN',
            'city_id' => $city->id,
            'street' => 'Test Street',
            'zip' => '12345',
            'website' => 'https://example.com',
            'en_website' => 'https://example.com',
            'rating_value' => 4.5,
            'rating_votes_count' => 100,
            'latitude' => 52.520008,
            'longitude' => 13.404954,
            'place_id' => 'test_place_id',
            'accessibilityAttributes' => $accessibilityAttributes->pluck('id')->toArray(),
        ];

        Livewire::test(CreateAttraction::class)
            ->fillForm($attractionData)
            ->call('create')
            ->assertHasNoFormErrors();

        $attraction = Attraction::where('name', 'Accessible Attraction')->first();
        $this->assertCount(3, $attraction->accessibilityAttributes);
    }

    // ===== Table Action Tests =====

    public function test_can_trigger_dataforseo_update_action(): void
    {
        Queue::fake();
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create(['place_id' => 'test_place_id_123']);

        Livewire::test(ListAttractions::class)
            ->callTableBulkAction('bulk_load_dataforseo', [$attraction]);

        Queue::assertPushed(ProcessDataForSeoOrchestrator::class, function ($job) use ($attraction) {
            return $job->location->id === $attraction->id;
        });
    }

    public function test_dataforseo_update_action_fails_without_place_id(): void
    {
        Queue::fake();
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create(['place_id' => null]);

        Livewire::test(ListAttractions::class)
            ->callTableBulkAction('bulk_load_dataforseo', [$attraction]);

        Queue::assertNotPushed(ProcessDataForSeoOrchestrator::class);
    }

    public function test_can_bulk_update_dataforseo(): void
    {
        Queue::fake();
        $this->actingAs($this->createUserWithRole('admin'));
        $withPlaceId = Attraction::factory()->count(2)->create(['place_id' => 'some_place_id']);
        $withoutPlaceId = Attraction::factory()->create(['place_id' => null]);

        Livewire::test(ListAttractions::class)
            ->callTableBulkAction('bulk_load_dataforseo', [...$withPlaceId->all(), $withoutPlaceId]);

        Queue::assertPushed(ProcessDataForSeoOrchestrator::class, 2);
    }

    // ===== Address Search Action Tests =====

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fakeNominatimResult(): array
    {
        return [[
            'lat' => '52.5163',
            'lon' => '13.3777',
            'address' => ['road' => 'Pariser Platz', 'house_number' => '1', 'postcode' => '10117'],
        ]];
    }

    public function test_map_zooms_with_ctrl_and_wheel_and_stays_below_overlays(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->assertSee('event.ctrlKey || event.metaKey', false)
            ->assertSee('Zum Zoomen Strg bzw. ⌘ gedrückt halten und scrollen', false)
            ->assertFormFieldExists('map', fn ($field): bool => str_contains($field->getExtraStyle(), 'isolation: isolate')
                && json_decode($field->getMapConfig(), true)['controls']['scrollWheelZoom'] === false);
    }

    public function test_address_search_uses_english_name_and_fills_address_fields(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->fakeNominatimResult())]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => 'Brandenburg Gate', 'name' => 'Brandenburger Tor'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertSet('data.latitude', 52.5163)
            ->assertSet('data.longitude', 13.3777)
            ->assertSet('data.street', 'Pariser Platz 1')
            ->assertSet('data.zip', '10117')
            ->assertNotified('Address Found');

        Http::assertSent(fn (Request $request) => $request['q'] === 'Brandenburg Gate');
    }

    public function test_address_search_falls_back_to_german_name_when_english_name_is_empty(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($this->fakeNominatimResult())]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => '', 'name' => 'Brandenburger Tor'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertSet('data.zip', '10117')
            ->assertNotified('Address Found');

        Http::assertSent(fn (Request $request) => $request['q'] === 'Brandenburger Tor');
    }

    public function test_address_search_warns_when_only_default_german_name_is_present(): void
    {
        Http::fake();
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => '', 'name' => 'Neue Attraktion'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertNotified('Error');

        Http::assertNothingSent();
    }

    public function test_address_search_reports_no_results(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([])]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => 'Nowhere Place'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertNotified('No Results');
    }

    public function test_address_search_reports_http_failure(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 500)]);
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => 'Brandenburg Gate'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertNotified('Error');
    }

    public function test_address_search_reports_connection_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->fillForm(['en_name' => 'Brandenburg Gate'])
            ->callFormComponentAction('search_addressAction', 'search_address')
            ->assertNotified('Error');
    }

    // ===== Form Component Tests =====

    public function test_city_select_is_searchable_and_preloaded(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->assertFormFieldExists('city_id', function ($field): bool {
                return $field->isSearchable() && $field->isPreloaded();
            });
    }

    public function test_accessibility_attributes_select_is_multiple(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        Livewire::test(CreateAttraction::class)
            ->assertFormFieldExists('accessibilityAttributes', function ($field): bool {
                return $field->isMultiple();
            });
    }

    public function test_opening_hours_repeater_has_correct_schema(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        $openingHoursData = [
            'name' => 'Test Attraction',
            'en_name' => 'Test Attraction EN',
            'city_id' => $city->id,
            'street' => 'Test Street',
            'zip' => '12345',
            'website' => 'https://example.com',
            'en_website' => 'https://example.com',
            'rating_value' => 4.5,
            'rating_votes_count' => 100,
            'latitude' => 52.520008,
            'longitude' => 13.404954,
            'place_id' => 'test_place_id',
            'manual_opening_hours' => [
                [
                    'name' => null,
                    'is_year_round' => true,
                    'start_date' => null,
                    'end_date' => null,
                    'time_slots' => [
                        [
                            'days' => ['monday', 'tuesday'],
                            'open_time' => '09:00',
                            'close_time' => '17:00',
                        ],
                    ],
                ],
            ],
        ];

        Livewire::test(CreateAttraction::class)
            ->fillForm($openingHoursData)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Attraction::class, [
            'name' => 'Test Attraction',
        ]);

        $attraction = Attraction::where('name', 'Test Attraction')->first();
        $this->assertNotNull($attraction->manual_opening_hours);
        $this->assertIsArray($attraction->manual_opening_hours);
        $this->assertArrayHasKey('time_slots', $attraction->manual_opening_hours[0]);
    }

    public function test_can_create_attraction_with_seasonal_opening_hours(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        $attractionData = [
            'name' => 'Seasonal Attraction',
            'en_name' => 'Seasonal Attraction EN',
            'city_id' => $city->id,
            'street' => 'Test Street',
            'zip' => '12345',
            'website' => 'https://example.com',
            'en_website' => 'https://example.com',
            'rating_value' => 4.5,
            'rating_votes_count' => 100,
            'latitude' => 52.520008,
            'longitude' => 13.404954,
            'place_id' => 'test_place_id',
            'manual_opening_hours' => [
                [
                    'name' => 'Winter Season',
                    'is_year_round' => false,
                    'start_month' => '11',
                    'start_day' => '01',
                    'end_month' => '03',
                    'end_day' => '31',
                    'start_date' => '11-01',
                    'end_date' => '03-31',
                    'time_slots' => [
                        [
                            'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                            'open_time' => '09:00',
                            'close_time' => '17:00',
                        ],
                    ],
                ],
                [
                    'name' => 'Summer Season',
                    'is_year_round' => false,
                    'start_month' => '04',
                    'start_day' => '01',
                    'end_month' => '10',
                    'end_day' => '31',
                    'start_date' => '04-01',
                    'end_date' => '10-31',
                    'time_slots' => [
                        [
                            'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                            'open_time' => '08:00',
                            'close_time' => '20:00',
                        ],
                    ],
                ],
            ],
        ];

        Livewire::test(CreateAttraction::class)
            ->fillForm($attractionData)
            ->call('create')
            ->assertHasNoFormErrors();

        $attraction = Attraction::where('name', 'Seasonal Attraction')->first();
        $this->assertNotNull($attraction);
        $hours = collect($attraction->manual_opening_hours);
        $winterSeason = $hours->firstWhere('name', 'Winter Season');
        $summerSeason = $hours->firstWhere('name', 'Summer Season');
        $this->assertNotNull($winterSeason, 'Winter Season not found in manual_opening_hours');
        $this->assertNotNull($summerSeason, 'Summer Season not found in manual_opening_hours');
        $this->assertEquals('11-01', $winterSeason['start_date']);
        $this->assertEquals('03-31', $winterSeason['end_date']);
        $this->assertEquals('04-01', $summerSeason['start_date']);
    }

    public function test_attraction_generates_opening_hours_html_with_seasons(): void
    {
        $city = City::factory()->create();
        $attraction = Attraction::factory()->create([
            'city_id' => $city->id,
            'manual_opening_hours' => [
                [
                    'name' => 'Winter',
                    'is_year_round' => false,
                    'start_date' => '11-01',
                    'end_date' => '03-31',
                    'time_slots' => [
                        [
                            'days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                            'open_time' => '09:00',
                            'close_time' => '17:00',
                        ],
                    ],
                ],
            ],
        ]);

        $attraction->generateWidgets();

        $this->assertNotNull($attraction->opening_hours_html);
        $this->assertStringContainsString('details', $attraction->opening_hours_html);
        $this->assertStringContainsString('Winter', $attraction->opening_hours_html);
    }

    public function test_attraction_generates_structured_data_with_valid_from_through(): void
    {
        $this->travelTo('2026-07-01 12:00:00');

        $city = City::factory()->create();
        $attraction = Attraction::factory()->create([
            'city_id' => $city->id,
            'name' => 'Test Attraction',
            'en_name' => 'Test Attraction EN',
            'manual_opening_hours' => [
                [
                    'name' => 'Summer',
                    'is_year_round' => false,
                    'start_date' => '04-01',
                    'end_date' => '10-31',
                    'time_slots' => [
                        [
                            'days' => ['monday', 'tuesday'],
                            'open_time' => '09:00',
                            'close_time' => '17:00',
                        ],
                    ],
                ],
            ],
        ]);

        $attraction->generateWidgets();

        $this->assertNotNull($attraction->structured_data);
        $structuredData = json_decode(strip_tags($attraction->structured_data), true);
        $this->assertArrayHasKey('openingHoursSpecification', $structuredData);

        $spec = $structuredData['openingHoursSpecification'][0];
        $this->assertArrayHasKey('validFrom', $spec);
        $this->assertArrayHasKey('validThrough', $spec);
        $this->assertEquals('2026-04-01', $spec['validFrom']);
        $this->assertEquals('2026-10-31', $spec['validThrough']);
    }

    public function test_attraction_opens_next_season_when_no_current_season(): void
    {
        $city = City::factory()->create();

        // Create seasons where none is currently active (assuming test runs when neither is active)
        // Winter: Nov 1 - Mar 31, Summer: Apr 1 - Oct 31
        $attraction = Attraction::factory()->create([
            'city_id' => $city->id,
            'manual_opening_hours' => [
                [
                    'name' => 'Winter Past',
                    'is_year_round' => false,
                    'start_date' => '01-01',
                    'end_date' => '01-15',
                    'time_slots' => [
                        [
                            'days' => ['monday'],
                            'open_time' => '09:00',
                            'close_time' => '17:00',
                        ],
                    ],
                ],
                [
                    'name' => 'Summer Future',
                    'is_year_round' => false,
                    'start_date' => '12-15',
                    'end_date' => '12-31',
                    'time_slots' => [
                        [
                            'days' => ['monday'],
                            'open_time' => '08:00',
                            'close_time' => '20:00',
                        ],
                    ],
                ],
            ],
        ]);

        $attraction->generateWidgets();

        $this->assertNotNull($attraction->opening_hours_html);
        // The HTML should contain the details element with 'open' attribute
        $this->assertStringContainsString('<details', $attraction->opening_hours_html);
        $this->assertStringContainsString('open', $attraction->opening_hours_html);
    }

    // ===== Prices Tests =====

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function pricesFormData(array $row = []): array
    {
        return [
            'price_currency' => 'EUR',
            'prices' => [
                [
                    'name_de' => 'Standard',
                    'name_en' => 'Standard',
                    'rows' => [
                        array_merge([
                            'label_de' => 'Erwachsene',
                            'label_en' => 'Adults',
                            'amount' => 3.7,
                            'is_free' => false,
                        ], $row),
                    ],
                ],
            ],
        ];
    }

    public function test_prices_can_be_saved_and_widget_is_generated(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData())
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();

        $this->assertStringContainsString('3,70 €', $attraction->prices_html);
        $this->assertStringContainsString('€3.70', $attraction->en_prices_html);
        $this->assertNotEmpty(collect($attraction->prices)->first()['rows'][0]['id']);
    }

    public function test_facts_tab_has_three_topic_selects_above_the_de_and_en_previews(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $factsTab = collect($form->getFlatComponents())
            ->whereInstanceOf(Tab::class)
            ->first(fn (Tab $tab): bool => $tab->getLabel() === '📋 Fakten');

        $this->assertNotNull($factsTab);
        $components = collect($factsTab->getChildComponentContainer()->getFlatComponents())
            ->map(fn ($component): ?string => $component instanceof Placeholder ? $component->getName() : null)
            ->filter()
            ->values()
            ->all();
        $this->assertSame(['facts_bar_preview', 'en_facts_bar_preview'], $components);
        $this->assertSame(
            ['facts_topics.0', 'facts_topics.1', 'facts_topics.2'],
            array_keys($factsTab->getChildComponentContainer()->getFlatFields())
        );
    }

    public function test_facts_previews_follow_the_selection_before_saving(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create(['email' => 'info@zoo.example']);

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSee('Zwei oder drei verschiedene Themen wählen')
            ->set('data.facts_topics.0', 'contact')
            ->assertSee('Zwei oder drei verschiedene Themen wählen')
            ->set('data.facts_topics.1', 'address')
            ->set('data.facts_topics.2', 'rating')
            ->assertSee('Fakten-Leiste (DE)')
            ->assertSee('Fakten-Leiste (EN)')
            ->assertSee('<dt>Kontakt</dt>', false)
            ->assertSee('<dt>Contact</dt>', false)
            ->assertSee('Route planen →', false)
            ->assertSee('Plan route →', false);

        $this->assertNull($attraction->fresh()->facts_topics);
    }

    public function test_facts_preview_names_the_topic_without_data(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->set('data.facts_topics.0', 'address')
            ->set('data.facts_topics.1', 'admission')
            ->set('data.facts_topics.2', 'rating')
            ->assertSee('Keine Daten für Eintritt (DE)')
            ->assertSee('Keine Daten für Eintritt (EN)');
    }

    public function test_saving_chosen_topics_generates_the_bar(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['facts_topics' => ['rating', 'address', 'contact']])
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();
        $this->assertSame(['rating', 'address', 'contact'], $attraction->facts_topics);
        $this->assertStringStartsWith('<div class="am-facts-bar">', $attraction->facts_html);
        $this->assertStringStartsWith('<div class="am-facts-bar">', $attraction->en_facts_html);
        $this->assertLessThan(strpos($attraction->facts_html, 'am-facts-address'), strpos($attraction->facts_html, 'am-facts-rating'));
    }

    public function test_saving_a_topic_without_data_is_blocked(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['facts_topics' => ['address', 'admission', 'rating']])
            ->call('save')
            ->assertHasFormErrors(['facts_topics.1'])
            ->assertSee('Eintritt hat keine Daten (DE, EN)');

        $this->assertNull($attraction->fresh()->facts_topics);
    }

    public function test_clearing_data_of_a_chosen_topic_in_another_tab_is_blocked(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create([
            'transit_lines' => 'U2',
            'en_transit_lines' => 'U2',
            'facts_topics' => ['address', 'transit', 'rating'],
        ]);

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['transit_lines' => null, 'en_transit_lines' => null])
            ->call('save')
            ->assertHasFormErrors(['facts_topics.1'])
            ->assertSee('Anfahrt hat keine Daten (DE, EN)');

        $this->assertSame('U2', $attraction->fresh()->en_transit_lines);
    }

    public function test_removing_all_accessibility_features_of_a_chosen_topic_is_blocked(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create(['facts_topics' => ['address', 'rating', 'accessibility']]);
        $attraction->accessibilityAttributes()->attach(AccessibilityAttribute::factory()->create());

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['accessibilityAttributes' => []])
            ->call('save')
            ->assertHasFormErrors(['facts_topics.2']);

        $this->assertCount(1, $attraction->fresh()->accessibilityAttributes);
    }

    /**
     * @return array<string, array{0: array<int, string|null>, 1: list<string>}>
     */
    public static function invalidTopicSelections(): array
    {
        return [
            'only one' => [[null, 'address', null], ['facts_topics.0', 'facts_topics.2']],
            'twice the same' => [['address', 'rating', 'address'], ['facts_topics.2']],
        ];
    }

    /**
     * @param  array<int, string|null>  $topics
     * @param  list<string>  $errorFields
     */
    #[DataProvider('invalidTopicSelections')]
    public function test_incomplete_or_repeated_topics_cannot_be_saved(array $topics, array $errorFields): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['facts_topics' => $topics])
            ->call('save')
            ->assertHasFormErrors($errorFields);

        $this->assertNull($attraction->fresh()->facts_topics);
    }

    public function test_two_topics_can_be_saved_with_any_dropdown_left_empty(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->set('data.facts_topics.0', 'rating')
            ->set('data.facts_topics.2', 'address')
            ->assertSee('<dt>Bewertung</dt>', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();
        $this->assertSame(['rating', 'address'], $attraction->facts_topics);
        $this->assertSame(2, substr_count($attraction->facts_html, 'class="am-facts-cell '));
    }

    public function test_clearing_all_topics_removes_the_bar(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create(['facts_topics' => ['address', 'rating', 'contact']]);
        $attraction->generateWidgets();
        $attraction->save();
        $this->assertNotSame('', $attraction->fresh()->facts_html);

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['facts_topics' => [null, null, null]])
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();
        $this->assertNull($attraction->facts_topics);
        $this->assertSame('', $attraction->facts_html);
    }

    public function test_create_page_saves_two_topics_without_the_empty_dropdown(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->assertSee('Vorschau nach dem ersten Speichern')
            ->fillForm([
                'name' => 'Zoo',
                'en_name' => 'Zoo',
                'city_id' => $city->id,
                'street' => 'Hardenbergplatz 8',
                'zip' => '10787',
                'website' => 'https://zoo.example',
                'en_website' => 'https://zoo.example',
                'latitude' => 52.5079,
                'longitude' => 13.3378,
                'place_id' => 'zoo_place_id',
                'facts_topics' => ['contact', null, 'address'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $attraction = Attraction::query()->where('name', 'Zoo')->sole();
        $this->assertSame(['contact', 'address'], $attraction->facts_topics);
        $this->assertStringStartsWith('<div class="am-facts-bar">', $attraction->facts_html);
    }

    public function test_create_page_stores_no_topics_when_all_dropdowns_are_empty(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Zoo',
                'en_name' => 'Zoo',
                'city_id' => $city->id,
                'street' => 'Hardenbergplatz 8',
                'zip' => '10787',
                'website' => 'https://zoo.example',
                'en_website' => 'https://zoo.example',
                'latitude' => 52.5079,
                'longitude' => 13.3378,
                'place_id' => 'zoo_place_id',
                'facts_topics' => [null, null, null],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(Attraction::query()->where('name', 'Zoo')->sole()->facts_topics);
    }

    public function test_create_page_blocks_a_topic_without_data(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $city = City::factory()->create();

        Livewire::test(CreateAttraction::class)
            ->fillForm([
                'name' => 'Zoo',
                'en_name' => 'Zoo',
                'city_id' => $city->id,
                'street' => 'Hardenbergplatz 8',
                'zip' => '10787',
                'website' => 'https://zoo.example',
                'en_website' => 'https://zoo.example',
                'latitude' => 52.5079,
                'longitude' => 13.3378,
                'place_id' => 'zoo_place_id',
                'facts_topics' => ['address', 'admission', 'transit'],
            ])
            ->call('create')
            ->assertHasFormErrors(['facts_topics.1', 'facts_topics.2']);

        $this->assertSame(0, Attraction::query()->where('name', 'Zoo')->count());
    }

    public function test_transit_and_parking_can_be_saved_and_appear_in_the_facts_widget(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();
        $transit = [
            'transit_lines' => 'U2, Bus 100',
            'en_transit_lines' => 'U2, bus 100',
            'transit_stop' => 'Zoologischer Garten',
            'en_transit_stop' => 'Zoologischer Garten',
            'parking' => 'Parkhaus am Zoo',
            'en_parking' => 'Car park at the zoo',
        ];

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm([...$transit, 'facts_topics' => ['address', 'transit', 'contact']])
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();

        foreach ($transit as $column => $value) {
            $this->assertSame($value, $attraction->{$column});
        }

        $this->assertStringContainsString('<div class="am-facts-bar">', $attraction->facts_html);
        $this->assertStringContainsString('<dt>Anfahrt</dt>', $attraction->facts_html);
        $this->assertStringContainsString('Parking: Car park at the zoo', $attraction->en_facts_html);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function transitCounterpartCases(): array
    {
        return [
            'lines DE without EN' => ['transit_lines', 'en_transit_lines'],
            'lines EN without DE' => ['en_transit_lines', 'transit_lines'],
            'stop DE without EN' => ['transit_stop', 'en_transit_stop'],
            'stop EN without DE' => ['en_transit_stop', 'transit_stop'],
            'parking DE without EN' => ['parking', 'en_parking'],
            'parking EN without DE' => ['en_parking', 'parking'],
        ];
    }

    #[DataProvider('transitCounterpartCases')]
    public function test_transit_field_requires_its_counterpart_language(string $filledField, string $missingField): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm([$filledField => 'Wert', $missingField => null])
            ->call('save')
            ->assertHasFormErrors([$missingField => 'required_with']);
    }

    public function test_transit_section_sits_in_the_location_tab(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSee('Anreise')
            ->instance()
            ->form;
        $locationTab = collect($form->getFlatComponents())->whereInstanceOf(Tab::class)->values()[0];
        $fields = $locationTab->getChildComponentContainer()->getFlatFields();

        foreach (['transit_lines', 'en_transit_lines', 'transit_stop', 'en_transit_stop', 'parking', 'en_parking'] as $field) {
            $this->assertArrayHasKey($field, $fields);
        }
    }

    public function test_price_sections_explain_which_row_reaches_the_facts_bar(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSee('Die erste Zeile erscheint in der Fakten-Leiste, Einzelpreis zuerst.');
    }

    public function test_preview_styles_cover_the_new_facts_markup(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSee('.am-facts .am-facts-schedule{', false)
            ->assertSee('.am-facts .am-facts-price strong,', false)
            ->assertSee('.am-facts .am-facts-grid{display:flex;flex-wrap:wrap;', false)
            ->assertSee('.am-facts .am-facts-cell{flex:1 1 200px;', false)
            ->assertSee('.am-facts .am-facts-rating strong{', false)
            ->assertSee('.am-facts .am-facts-stars .am-star-full{', false)
            ->assertSee('.am-facts .am-facts-contact a{overflow-wrap:anywhere}', false)
            ->assertSee('.am-facts .am-facts-check .am-mark{', false)
            ->assertDontSee("\u{FEFF}", false);
    }

    public function test_row_needs_amount_unless_it_is_free(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData(['amount' => null, 'is_free' => false]))
            ->call('save');

        $component->assertHasFormErrors();

        $component
            ->fillForm($this->pricesFormData(['amount' => null, 'is_free' => true]))
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertStringContainsString('gratis', $attraction->fresh()->prices_html);
    }

    public function test_row_needs_a_label_in_at_least_one_language(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData(['label_de' => '', 'label_en' => '']))
            ->call('save');

        $component->assertHasFormErrors();

        $component
            ->fillForm($this->pricesFormData(['label_de' => '', 'label_en' => 'Adults']))
            ->call('save')
            ->assertHasNoFormErrors();

        $component
            ->fillForm($this->pricesFormData(['label_de' => 'Erwachsene', 'label_en' => '']))
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_currency_outside_the_supported_list_is_rejected(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm(['price_currency' => 'USD'] + $this->pricesFormData())
            ->call('save');

        $component->assertHasFormErrors(['price_currency']);

        $component
            ->fillForm(['price_currency' => 'CZK'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CZK', $attraction->fresh()->price_currency);
    }

    public function test_currency_can_be_added_interactively_and_is_selected(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData())
            ->callFormComponentAction('price_currency', 'createOption', [
                'code' => 'nok',
                'symbol' => 'kr',
                'decimals' => 0,
            ])
            ->assertHasNoFormComponentActionErrors()
            ->assertFormSet(['price_currency' => 'NOK'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas(Currency::class, ['code' => 'NOK', 'symbol' => 'kr', 'decimals' => 0]);
        $this->assertSame('NOK', $attraction->fresh()->price_currency);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidCurrencyProvider(): array
    {
        return [
            'too short' => [['code' => 'EU', 'decimals' => 2], 'code'],
            'not only letters' => [['code' => 'E1R', 'decimals' => 2], 'code'],
            'already exists' => [['code' => 'eur', 'decimals' => 2], 'code'],
            'too many decimals' => [['code' => 'SEK', 'decimals' => 5], 'decimals'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('invalidCurrencyProvider')]
    public function test_invalid_currency_cannot_be_added(array $data, string $invalidField): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->callFormComponentAction('price_currency', 'createOption', $data)
            ->assertHasFormComponentActionErrors([$invalidField]);

        $this->assertSame(6, Currency::query()->count());
    }

    public function test_negative_amount_is_rejected(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData(['amount' => -1]))
            ->call('save')
            ->assertHasFormErrors();
    }

    public function test_ticket_url_must_be_a_url(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->fillForm($this->pricesFormData() + ['price_ticket_url' => 'not a url'])
            ->call('save');

        $component->assertHasFormErrors(['price_ticket_url']);

        $component
            ->fillForm(['price_ticket_url' => 'https://tickets.example.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('https://tickets.example.com', $attraction->fresh()->price_ticket_url);
    }

    public function test_prices_section_keeps_row_ids_when_editing(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->withPrices()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $prices = $attraction->fresh()->prices;

        $this->assertSame('row-winter-adult', $prices[0]['rows'][0]['id']);
        $this->assertSame('row-summer-adult', $prices[1]['rows'][0]['id']);
    }

    public function test_removing_season_months_clears_the_season(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create([
            'price_currency' => 'EUR',
            'prices' => [
                [
                    'name_de' => 'Winter',
                    'name_en' => 'Winter',
                    'start_date' => '11-01',
                    'end_date' => '02-28',
                    'rows' => [
                        ['label_de' => 'Erwachsene', 'label_en' => 'Adults', 'amount' => 6, 'is_free' => false],
                    ],
                ],
            ],
        ]);

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()]);
        $seasonKey = array_key_first($component->get('data.prices'));

        $component
            ->assertSet("data.prices.{$seasonKey}.start_month", '11')
            ->set("data.prices.{$seasonKey}.start_month", null)
            ->set("data.prices.{$seasonKey}.end_month", null)
            ->call('save')
            ->assertHasNoFormErrors();

        $attraction = $attraction->fresh();

        $this->assertNull($attraction->prices[0]['start_date']);
        $this->assertNull($attraction->prices[0]['end_date']);
        $this->assertStringNotContainsString('data-season-start', $attraction->prices_html);
    }

    public function test_location_and_address_are_in_their_own_tab(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $tabs = collect($form->getFlatComponents())->whereInstanceOf(Tab::class)->values();

        $this->assertSame(
            ['📍 Location & Address', '🕒 Opening Hours', '💶 Prices', '♿ Accessibility', '⭐ Rating', '📋 Fakten'],
            $tabs->map(fn (Tab $tab): string => $tab->getLabel())->all()
        );

        $this->assertArrayHasKey('city_id', $tabs[0]->getChildComponentContainer()->getFlatFields());
        $this->assertArrayHasKey('map', $tabs[0]->getChildComponentContainer()->getFlatFields());
    }

    public function test_location_tab_holds_basic_data_and_ends_with_the_contact_widget(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $tabs = collect($form->getFlatComponents())->whereInstanceOf(Tab::class)->values();
        $locationTab = $tabs[0];
        $basicDataFields = [
            'name', 'website', 'website_opening_hours', 'website_pricing', 'email',
            'en_name', 'en_website', 'en_website_opening_hours', 'en_website_pricing',
        ];
        $previewNames = fn (Tab $tab): array => collect($tab->getChildComponentContainer()->getFlatComponents())
            ->whereInstanceOf(Placeholder::class)
            ->map(fn (Placeholder $placeholder): string => $placeholder->getName())
            ->values()
            ->all();

        foreach ($basicDataFields as $field) {
            $this->assertArrayHasKey($field, $locationTab->getChildComponentContainer()->getFlatFields());
        }

        $this->assertSame(
            ['contact_info_preview', 'en_contact_info_preview'],
            $previewNames($locationTab)
        );

        $flatComponents = $locationTab->getChildComponentContainer()->getFlatComponents();
        $this->assertSame('en_contact_info_preview', end($flatComponents)->getName());

        $placeIdPosition = array_search('place_id', array_keys($locationTab->getChildComponentContainer()->getFlatFields()), true);
        $mapPosition = array_search('map', array_keys($locationTab->getChildComponentContainer()->getFlatFields()), true);
        $this->assertGreaterThan($mapPosition, $placeIdPosition);
    }

    public function test_opening_hours_and_accessibility_have_their_own_tabs_with_their_widgets(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $tabs = collect($form->getFlatComponents())->whereInstanceOf(Tab::class)->values();
        $componentNames = fn (Tab $tab): array => collect($tab->getChildComponentContainer()->getFlatComponents())
            ->map(fn ($component): ?string => method_exists($component, 'getName') ? $component->getName() : null)
            ->filter()
            ->values()
            ->all();

        $this->assertSame(
            ['manual_opening_hours', 'opening_hours_preview', 'en_opening_hours_preview'],
            array_values(array_intersect($componentNames($tabs[1]), ['manual_opening_hours', 'opening_hours_preview', 'en_opening_hours_preview', 'accessibilityAttributes', 'accessibility_preview', 'en_accessibility_preview']))
        );
        $this->assertSame(
            ['accessibilityAttributes', 'accessibility_preview', 'en_accessibility_preview'],
            array_values(array_intersect($componentNames($tabs[3]), ['manual_opening_hours', 'opening_hours_preview', 'en_opening_hours_preview', 'accessibilityAttributes', 'accessibility_preview', 'en_accessibility_preview']))
        );
    }

    public function test_contact_and_rating_tab_ends_with_both_rating_widgets(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $tabs = collect($form->getFlatComponents())->whereInstanceOf(Tab::class)->values();
        $ratingTab = $tabs[4];
        $previewNames = fn (Tab $tab): array => collect($tab->getChildComponentContainer()->getFlatComponents())
            ->whereInstanceOf(Placeholder::class)
            ->map(fn (Placeholder $placeholder): string => $placeholder->getName())
            ->values()
            ->all();

        $this->assertArrayHasKey('rating_value', $ratingTab->getChildComponentContainer()->getFlatFields());
        $this->assertArrayNotHasKey('email', $ratingTab->getChildComponentContainer()->getFlatFields());
        $this->assertSame(['rating_preview', 'en_rating_preview'], $previewNames($ratingTab));

        $flatComponents = $ratingTab->getChildComponentContainer()->getFlatComponents();
        $this->assertSame('en_rating_preview', end($flatComponents)->getName());
    }

    public function test_rating_tab_card_and_translate_buttons_use_english_labels(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSee('Translate to English')
            ->assertSee('Translate to German')
            ->assertSee('Rating details')
            ->assertDontSee('übersetzen')
            ->assertDontSee('Contact & Rating');
    }

    public function test_location_tab_builds_the_map_as_soon_as_it_becomes_visible(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->create();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSeeHtml('new IntersectionObserver')
            ->assertSeeHtml('picker.createMap(map)')
            ->assertDontSeeHtml('x-effect="if (tab === $el.id)');
    }

    /**
     * @param  array<string, string|null>  $seasonFields
     * @return array{start_date: string|null, end_date: string|null}
     */
    private function saveSeasonFields(array $seasonFields): array
    {
        $attraction = Attraction::factory()->create([
            'price_currency' => 'EUR',
            'prices' => [
                [
                    'name_de' => 'Sommer',
                    'name_en' => 'Summer',
                    'start_date' => null,
                    'end_date' => null,
                    'rows' => [['id' => 'row-a', 'label_de' => 'Erwachsene', 'label_en' => 'Adults', 'amount' => 8, 'is_free' => false]],
                ],
            ],
        ]);

        $component = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()]);
        $seasonKey = array_key_first($component->get('data.prices'));

        foreach ($seasonFields as $field => $value) {
            $component->set("data.prices.{$seasonKey}.{$field}", $value);
        }

        $component->call('save')->assertHasNoFormErrors();

        $section = $attraction->fresh()->prices[0];

        return ['start_date' => $section['start_date'], 'end_date' => $section['end_date']];
    }

    public function test_price_season_needs_only_months_and_spans_them_completely(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $this->assertSame(
            ['start_date' => '05-01', 'end_date' => '09-30'],
            $this->saveSeasonFields(['start_month' => '05', 'end_month' => '09'])
        );
    }

    public function test_price_season_ending_in_february_includes_leap_days(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $this->assertSame(
            ['start_date' => '11-01', 'end_date' => '02-29'],
            $this->saveSeasonFields(['start_month' => '11', 'end_month' => '02'])
        );
    }

    public function test_price_season_keeps_selected_days(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $this->assertSame(
            ['start_date' => '05-15', 'end_date' => '09-20'],
            $this->saveSeasonFields(['start_month' => '05', 'start_day' => '15', 'end_month' => '09', 'end_day' => '20'])
        );
    }

    public function test_price_season_day_without_month_sets_no_date(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));

        $this->assertSame(
            ['start_date' => null, 'end_date' => null],
            $this->saveSeasonFields(['start_day' => '15', 'end_day' => '20'])
        );
    }

    public function test_prices_are_in_their_own_tab_with_both_widget_previews_at_the_end(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->withPrices()->create();

        $form = Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->instance()
            ->form;
        $tabs = collect($form->getFlatComponents())->whereInstanceOf(Tab::class);
        $previewNames = fn (Tab $tab): array => collect($tab->getChildComponentContainer()->getFlatComponents())
            ->whereInstanceOf(Placeholder::class)
            ->map(fn (Placeholder $placeholder): string => $placeholder->getName())
            ->values()
            ->all();

        $priceTab = $tabs->first(fn (Tab $tab): bool => $tab->getLabel() === '💶 Prices');

        $this->assertNotNull($priceTab);
        $this->assertArrayHasKey('prices-section', $priceTab->getChildComponentContainer()->getFlatComponentsByKey());
        $this->assertArrayHasKey('price_currency', $priceTab->getChildComponentContainer()->getFlatFields());
        $this->assertArrayHasKey('prices', $priceTab->getChildComponentContainer()->getFlatFields());
        $this->assertSame(['prices_preview', 'en_prices_preview'], $previewNames($priceTab));

        $flatComponents = $priceTab->getChildComponentContainer()->getFlatComponents();
        $this->assertSame('en_prices_preview', end($flatComponents)->getName());

        $tabs->reject(fn (Tab $tab): bool => $tab === $priceTab)->each(function (Tab $tab) use ($previewNames): void {
            $this->assertNotContains('prices_preview', $previewNames($tab));
            $this->assertNotContains('en_prices_preview', $previewNames($tab));
        });
    }

    public function test_price_tab_shows_the_widget_in_german_and_english(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $attraction = Attraction::factory()->withPrices()->create();
        $attraction->generateWidgets();
        $attraction->save();

        Livewire::test(EditAttraction::class, ['record' => $attraction->getRouteKey()])
            ->assertSeeHtml($attraction->prices_html)
            ->assertSeeHtml($attraction->en_prices_html);
    }
}
