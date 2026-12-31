<?php

namespace Tests\Feature;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Filament\Resources\PlaceResource;
use App\Filament\Resources\PlaceResource\Pages\EditPlace;
use App\Filament\Resources\PlaceResource\RelationManagers\ToursRelationManager;
use App\Jobs\PushPlaceToWordPress;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Models\PlaceTourSlot;
use Database\Factories\PlaceTourFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ToursRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    private const VIATOR = 'https://api.sandbox.viator.com/partner';

    private const DATAFORSEO = 'https://api.dataforseo.test/v3/on_page/instant_pages';

    private const GYG_URL_DE = 'https://www.getyourguide.de/berlin-l17/berlin-bootstour-spreefahrt-mit-ausblicken-auf-sehenswurdigkeiten-t1284996/';

    private const GYG_URL_EN = 'https://www.getyourguide.com/berlin-l17/berlin-boat-tour-spree-river-cruise-with-sightseeing-views-t1284996/';

    private const HIT_LABEL = 'Viator · Korfu-Stadt: Dunkle Mythen und Legenden-Tour · 5,0★ (36) · ab 40 € · maschinell übersetzt';

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        config([
            'services.viator.key' => 'viator-test-key',
            'services.viator.base_url' => self::VIATOR,
            'services.gyg.access_token' => null,
            'services.gyg.partner_id' => 'partner-test',
            'services.dataforseo.api_key' => 'login@example.test:dfs-secret',
            'services.dataforseo.base_url' => 'https://api.dataforseo.test',
        ]);

        Http::preventStrayRequests();
        Sleep::fake();
        Queue::fake();
        $this->travelTo('2026-12-13 10:00:00');

        $this->actingAs($this->createUserWithRole('editor'));
        $this->place = Place::factory()->create(['viator_destination_id' => '1234', 'gyg_radius_km' => null]);
    }

    public function test_relation_manager_is_registered_and_needs_edit_permission(): void
    {
        $this->assertContains(ToursRelationManager::class, PlaceResource::getRelations());
        $this->assertTrue(ToursRelationManager::canViewForRecord($this->place, EditPlace::class));

        $this->get(PlaceResource::getUrl('edit', ['record' => $this->place]))->assertSuccessful()->assertSee('Touren');

        $this->actingAs($this->createUserWithRole('author'));
        $this->assertFalse(ToursRelationManager::canViewForRecord($this->place, EditPlace::class));
    }

    public function test_tours_are_listed_per_page_tab_with_status_and_shown_flags(): void
    {
        $shown = collect(range(1, 3))->map(fn (int $position): PlaceTour => $this->tour(['position' => $position, 'status_de' => 'active'], linkable: true));
        $spare = $this->tour([
            'position' => 4,
            'languages' => ['de'],
            'status_de' => 'active',
            'status_en' => 'unavailable',
            'unavailable_since_en' => '2026-12-01 04:30:00',
            'checked_at_de' => '2026-12-12 04:30:00',
            'content' => ['de' => ['title' => 'Bootsfahrt nach Paxos', 'translation_source' => 'MACHINE']],
        ]);
        $overview = $this->tour(['season' => 'overview']);

        $this->toursManager()
            ->assertSet('activeTab', 'all')
            ->assertCanSeeTableRecords([...$shown, $spare, $overview])
            ->set('activeTab', 'overview-de')
            ->assertCanSeeTableRecords([$overview])
            ->assertCanNotSeeTableRecords([$spare])
            ->set('activeTab', 'summer-de')
            ->assertCanSeeTableRecords([...$shown, $spare], inOrder: true)
            ->assertCanNotSeeTableRecords([$overview])
            ->assertTableColumnStateSet('shown', true, $shown[0])
            ->assertTableColumnStateSet('shown', false, $spare)
            ->assertSee('Bootsfahrt nach Paxos')
            ->assertSee('maschinell übersetzt')
            ->assertSee('Aktiv')
            ->assertSee('Nicht mehr angeboten')
            ->assertSee('DE 12.12.2026')
            ->assertSee('EN 01.12.2026')
            ->set('activeTab', 'summer-en')
            ->assertCanSeeTableRecords($shown)
            ->assertCanNotSeeTableRecords([$spare])
            ->assertTableColumnStateSet('shown', false, $shown[0]);
    }

    public function test_page_tabs_follow_the_slot_order_of_their_language(): void
    {
        $first = $this->tour(['languages' => ['de'], 'position' => 1]);
        $first->slots()->create(['season' => 'summer', 'language' => 'en', 'position' => 2]);
        $second = $this->tour(['languages' => ['de'], 'position' => 2]);
        $second->slots()->create(['season' => 'summer', 'language' => 'en', 'position' => 1]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->assertCanSeeTableRecords([$first, $second], inOrder: true)
            ->set('activeTab', 'summer-en')
            ->assertCanSeeTableRecords([$second, $first], inOrder: true);
    }

    public function test_the_all_tab_lists_the_pages_per_language_and_hides_page_only_parts(): void
    {
        $tour = $this->tour(['season' => 'overview']);
        $tour->slots()->create(['season' => 'summer', 'language' => 'de', 'position' => 1]);
        $unplaced = $this->tour(['languages' => []]);

        $this->toursManager()
            ->assertCanSeeTableRecords([$tour, $unplaced])
            ->assertTableColumnStateSet('pages', 'DE: Übersicht, Sommer · EN: Übersicht', $tour)
            ->assertTableColumnStateSet('pages', 'keine', $unplaced)
            ->assertTableColumnHidden('shown')
            ->assertTableActionHidden('searchTours')
            ->assertTableActionHidden('addGygTour')
            ->assertTableActionHidden('removeFromPage', $tour)
            ->assertSee('Touren im Reiter einer Seite suchen und hinzufügen')
            ->set('activeTab', 'summer-de')
            ->assertTableColumnHidden('pages')
            ->assertTableActionVisible('searchTours')
            ->assertTableActionVisible('removeFromPage', $tour);
    }

    public function test_tabs_count_the_slots_per_page_and_language(): void
    {
        $this->tour();
        $this->tour(['languages' => ['de']]);
        $this->tour(['season' => 'winter', 'languages' => ['en']]);
        PlaceTour::factory()->on('summer')->create();

        $tabs = $this->toursManager()->instance()->getTabs();

        $this->assertCount(11, $tabs);
        $this->assertSame('Alle Touren', $tabs['all']->getLabel());
        $this->assertSame(3, $tabs['all']->getBadge());
        $this->assertSame('Sommer DE', $tabs['summer-de']->getLabel());
        $this->assertSame(2, $tabs['summer-de']->getBadge());
        $this->assertSame(1, $tabs['summer-en']->getBadge());
        $this->assertSame(1, $tabs['winter-en']->getBadge());
        $this->assertNull($tabs['winter-de']->getBadge());
        $this->assertSame('Übersicht EN', $tabs['overview-en']->getLabel());
    }

    public function test_the_shown_column_skips_tours_without_a_link_like_the_page(): void
    {
        $tours = collect(range(1, 4))->map(fn (int $position): PlaceTour => $this->tour(['position' => $position, 'status_de' => 'active'], linkable: true));
        $tours[1]->update(['content' => ['de' => ['title' => 'Ohne Link', 'url' => null]]]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->assertTableColumnStateSet('shown', true, $tours[0])
            ->assertTableColumnStateSet('shown', false, $tours[1])
            ->assertTableColumnStateSet('shown', true, $tours[3]);
    }

    public function test_manual_tours_are_marked_in_the_provider_column(): void
    {
        $manual = $this->manualTour();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->assertTableColumnStateSet('provider_label', 'GetYourGuide (manuell)', $manual);
    }

    public function test_missing_gyg_partner_id_shows_a_hint(): void
    {
        $this->toursManager()->assertDontSee('Ohne GYG_PARTNER_ID erscheinen keine GYG-Karten');

        config(['services.gyg.partner_id' => null]);

        $this->toursManager()->assertSee('Ohne GYG_PARTNER_ID erscheinen keine GYG-Karten');
    }

    public function test_search_lists_viator_hits_for_the_next_season_period(): void
    {
        $this->fakeViatorSearch();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('searchTours')
            ->assertSee(self::HIT_LABEL)
            ->assertSee('GYG-Touren über ‚GYG-Tour hinzufügen‘ eintragen');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/products/search')
            && $request['filtering']['startDate'] === '2027-06-01'
            && $request['filtering']['endDate'] === '2027-08-31');
        Http::assertSentCount(1);
    }

    public function test_running_winter_is_searched_from_today(): void
    {
        $this->fakeViatorSearch();

        $this->toursManager()->set('activeTab', 'winter-de')->mountTableAction('searchTours');

        Http::assertSent(fn (Request $request): bool => $request['filtering']['startDate'] === '2026-12-13'
            && $request['filtering']['endDate'] === '2027-02-28');
    }

    public function test_overview_and_switched_off_season_filter_search_without_dates(): void
    {
        $this->fakeViatorSearch();

        $this->toursManager()->set('activeTab', 'overview-en')->mountTableAction('searchTours')->assertSee(self::HIT_LABEL);

        $this->toursManager()
            ->set('activeTab', 'spring-de')
            ->mountTableAction('searchTours')
            ->setTableActionData(['season_only' => false])
            ->assertSee(self::HIT_LABEL);

        $searches = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/products/search'))->values();
        $this->assertCount(3, $searches);
        $this->assertArrayNotHasKey('startDate', $searches[0][0]['filtering']);
        $this->assertSame('2027-03-01', $searches[1][0]['filtering']['startDate']);
        $this->assertArrayNotHasKey('startDate', $searches[2][0]['filtering']);
    }

    public function test_tours_already_on_the_page_in_the_language_are_marked_in_the_hits(): void
    {
        $this->fakeViatorSearch();
        $this->tour(['product_code' => '245539P11', 'languages' => ['de']]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('searchTours')
            ->assertSee(self::HIT_LABEL.' · schon gewählt');

        $this->toursManager()
            ->set('activeTab', 'summer-en')
            ->mountTableAction('searchTours')
            ->assertSee(self::HIT_LABEL)
            ->assertDontSee(self::HIT_LABEL.' · schon gewählt');
    }

    public function test_the_search_cache_holds_no_provider_description(): void
    {
        $this->fakeViatorSearch();

        $component = $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('searchTours');

        $contents = $component->get('tourSearchCache')['summer-de|1']['contents'];
        $this->assertNotEmpty($contents);
        foreach ($contents as $content) {
            $this->assertArrayNotHasKey('description', $content);
        }
    }

    public function test_failed_search_with_season_filter_offers_searching_without_it(): void
    {
        Http::fake([
            self::VIATOR.'/products/search*' => fn (Request $request) => isset($request['filtering']['startDate'])
                ? Http::response($this->fixture('viator-error-500'), 500)
                : Http::response($this->fixture('viator-search-korfu-de')),
        ]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('searchTours')
            ->assertNotified('Suche mit Saisonfilter fehlgeschlagen')
            ->assertSee('ohne Saisonfilter suchen')
            ->assertDontSee(self::HIT_LABEL)
            ->setTableActionData(['season_only' => false])
            ->assertSee(self::HIT_LABEL)
            ->assertDontSee('ohne Saisonfilter suchen');
    }

    public function test_gyg_search_without_radius_shows_a_hint_and_is_not_called(): void
    {
        config(['services.gyg.access_token' => 'gyg-test-token']);
        $this->fakeViatorSearch();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('searchTours')
            ->assertSee('Für diesen Ort ist kein GYG-Umkreis eingetragen')
            ->assertDontSee('GYG-Touren über ‚GYG-Tour hinzufügen‘ eintragen');

        Http::assertSentCount(1);
    }

    public function test_adding_appends_the_chosen_tours_to_this_page_only_checks_both_languages_and_pushes(): void
    {
        $this->fakeViatorSearch();
        $this->fakeViatorProducts();
        $existing = $this->tour(['position' => 5]);
        $this->tour(['season' => 'winter', 'position' => 9]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('searchTours', data: ['season_only' => true, 'selected' => ['viator:245539P11', 'viator:63772P239']])
            ->assertHasNoTableActionErrors()
            ->assertNotified('2 Touren hinzugefügt');

        $active = PlaceTour::query()->where('product_code', '245539P11')->sole();
        $gone = PlaceTour::query()->where('product_code', '63772P239')->sole();

        $this->assertSame(TourProvider::Viator, $active->provider);
        $this->assertSame(TourEntry::Api, $active->entry);
        $this->assertSame(6, $active->slotPosition(TravelSeason::Summer, 'de'));
        $this->assertSame(7, $gone->slotPosition(TravelSeason::Summer, 'de'));
        $this->assertSame(1, $active->slots()->count());
        $this->assertSame(1, $gone->slots()->count());
        $this->assertSame(TourStatus::Active, $active->status_de);
        $this->assertSame(TourStatus::Active, $active->status_en);
        $this->assertSame('Korfu-Stadt: Dunkle Mythen und Legenden-Tour', $active->contentFor('de')['title']);
        $this->assertSame('Corfu Town: Dark Myths and Legends Tour', $active->contentFor('en')['title']);
        $this->assertSame(TourStatus::Unavailable, $gone->status_de);
        $this->assertSame(TourStatus::Unknown, $existing->fresh()->status_de);
        $this->assertSame('gap', $this->place->fresh()->tour_alerts['summer.de'] ?? null);
        $this->assertArrayNotHasKey('summer.en', $this->place->fresh()->tour_alerts ?? []);
        $this->assertPushedForBothLanguages();
    }

    public function test_adding_fills_empty_descriptions_of_new_viator_tours_from_the_checked_text(): void
    {
        $this->fakeViatorSearch();
        $this->fakeViatorProducts();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('searchTours', data: ['season_only' => true, 'selected' => ['viator:245539P11', 'viator:63772P239']]);

        $active = PlaceTour::query()->where('product_code', '245539P11')->sole();
        $gone = PlaceTour::query()->where('product_code', '63772P239')->sole();

        $this->assertStringStartsWith('<p>Tauchen Sie ein in die alten Mythen und faszinierenden lokalen Legenden Korfus.<br>', $active->description_de);
        $this->assertStringStartsWith("<p>Immerse yourself in Corfu's ancient myths and intriguing local legends.<br>", $active->description_en);
        $this->assertNull($gone->description_de);
        $this->assertNull($gone->description_en);
    }

    public function test_adding_from_another_page_reuses_the_tour_and_keeps_its_description(): void
    {
        $this->fakeViatorSearch();
        $this->fakeViatorProducts();
        $tour = $this->tour(['season' => 'winter', 'product_code' => '245539P11', 'description_de' => '<p>Eigener Text</p>']);
        $this->tour(['position' => 3, 'languages' => ['en']]);

        $this->toursManager()
            ->set('activeTab', 'summer-en')
            ->callTableAction('searchTours', data: ['season_only' => true, 'selected' => ['viator:245539P11']])
            ->assertNotified('1 Tour hinzugefügt');

        $tour->refresh();
        $this->assertSame(1, PlaceTour::query()->where('product_code', '245539P11')->count());
        $this->assertSame(4, $tour->slotPosition(TravelSeason::Summer, 'en'));
        $this->assertFalse($tour->isOn(TravelSeason::Summer, 'de'));
        $this->assertTrue($tour->isOn(TravelSeason::Winter, 'de'));
        $this->assertSame('<p>Eigener Text</p>', $tour->description_de);
        $this->assertNull($tour->description_en);
        $this->assertSame(TourStatus::Active, $tour->status_en);
    }

    public function test_adding_in_one_language_leaves_the_other_language_of_the_page_unchanged(): void
    {
        $this->fakeViatorSearch();
        $this->fakeViatorProducts();
        $german = $this->tour(['position' => 1, 'languages' => ['de']]);

        $this->toursManager()
            ->set('activeTab', 'summer-en')
            ->callTableAction('searchTours', data: ['season_only' => true, 'selected' => ['viator:245539P11']]);

        $this->assertSame(
            [$german->id],
            PlaceTourSlot::query()->where('season', 'summer')->where('language', 'de')->pluck('place_tour_id')->all(),
        );
    }

    public function test_the_search_cache_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->toursManager()->set('tourSearchCache', ['summer|1' => [
            'options' => ['viator:FAKE' => 'Viator · Fake'],
            'contents' => ['viator:FAKE' => ['title' => 'Fake', 'url' => 'https://evil.example/']],
            'failed' => false,
        ]]);
    }

    public function test_adding_skips_a_tour_that_is_already_on_the_page(): void
    {
        $this->fakeViatorSearch();
        $this->fakeViatorProducts();
        $this->tour(['product_code' => '245539P11', 'position' => 1]);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('searchTours', data: ['selected' => ['viator:245539P11']])
            ->assertNotified('Keine neue Tour gewählt');

        $this->assertSame(1, PlaceTour::query()->where('product_code', '245539P11')->count());
        $this->assertSame(2, PlaceTourSlot::query()->count());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/products/245539P11'));
    }

    public function test_manual_gyg_tour_is_stored_checked_and_pushed(): void
    {
        $this->fakeDataForSeo();

        $this->toursManager()
            ->set('activeTab', 'autumn-de')
            ->mountTableAction('addGygTour')
            ->assertSee('GYG-Tour hinzufügen: Herbst DE')
            ->setTableActionData([
                'url_de' => 'https://www.getyourguide.de/berlin-l17/berlin-bootstour-t1284996?partner_id=X&utm_medium=online_publisher#top',
                'title_de' => 'Bootstour auf der Spree',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $tour = PlaceTour::query()->sole();
        $this->assertSame(TourProvider::Gyg, $tour->provider);
        $this->assertSame(TourEntry::Manual, $tour->entry);
        $this->assertSame('1284996', $tour->product_code);
        $this->assertSame(1, $tour->slotPosition(TravelSeason::Autumn, 'de'));
        $this->assertSame(1, $tour->slots()->count());
        $this->assertEquals(['de' => ['title' => 'Bootstour auf der Spree', 'url' => 'https://www.getyourguide.de/berlin-l17/berlin-bootstour-t1284996']], $tour->content);
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        Http::assertSentCount(1);
        $this->assertPushedForBothLanguages();
    }

    public function test_manual_gyg_tour_with_english_address(): void
    {
        $this->fakeDataForSeo();
        $this->manualTour(['season' => 'winter', 'position' => 3, 'product_code' => '999']);

        $this->toursManager()
            ->set('activeTab', 'winter-de')
            ->callTableAction('addGygTour', data: [
                'url_de' => self::GYG_URL_DE,
                'url_en' => self::GYG_URL_EN,
                'title_de' => 'Bootstour',
                'title_en' => 'Boat tour',
            ])
            ->assertHasNoTableActionErrors();

        $tour = PlaceTour::query()->where('product_code', '1284996')->sole();
        $this->assertSame(4, $tour->slotPosition(TravelSeason::Winter, 'de'));
        $this->assertEquals(['title' => 'Boat tour', 'url' => self::GYG_URL_EN], $tour->contentFor('en'));
        $this->assertSame(TourStatus::Active, $tour->status_en);
        Http::assertSentCount(2);
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function invalidManualTours(): array
    {
        $valid = ['url_de' => self::GYG_URL_DE, 'title_de' => 'Bootstour'];

        return [
            'http instead of https' => [['url_de' => 'http://www.getyourguide.de/berlin-l17/bootstour-t1284996/'] + $valid, 'url_de'],
            'other host' => [['url_de' => 'https://www.viator.com/berlin-l17/bootstour-t1284996/'] + $valid, 'url_de'],
            'english host for german address' => [['url_de' => self::GYG_URL_EN] + $valid, 'url_de'],
            'no tour number' => [['url_de' => 'https://www.getyourguide.de/berlin-l17/'] + $valid, 'url_de'],
            'missing german address' => [['url_de' => ''] + $valid, 'url_de'],
            'missing german title' => [['title_de' => ''] + $valid, 'title_de'],
            'german host for english address' => [['url_en' => self::GYG_URL_DE, 'title_en' => 'Boat tour'] + $valid, 'url_en'],
            'other tour number in english address' => [['url_en' => 'https://www.getyourguide.com/berlin-l17/boat-tour-t555/', 'title_en' => 'Boat tour'] + $valid, 'url_en'],
            'english address without english title' => [['url_en' => self::GYG_URL_EN] + $valid, 'title_en'],
        ];
    }

    /**
     * @param  array<string, string>  $data
     */
    #[DataProvider('invalidManualTours')]
    public function test_manual_gyg_tour_validation(array $data, string $field): void
    {
        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('addGygTour', data: $data)
            ->assertHasTableActionErrors([$field]);

        $this->assertSame(0, PlaceTour::query()->count());
    }

    public function test_an_existing_gyg_tour_is_reused_on_another_page_without_a_duplicate(): void
    {
        $this->fakeDataForSeo();
        $tour = $this->manualTour(['languages' => ['de']]);

        $this->toursManager()
            ->set('activeTab', 'autumn-en')
            ->callTableAction('addGygTour', data: ['url_de' => self::GYG_URL_DE, 'title_de' => 'Anderer Titel'])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Vorhandene GYG-Tour hinzugefügt');

        $tour->refresh();
        $this->assertSame(1, PlaceTour::query()->count());
        $this->assertSame('Bootstour', $tour->contentFor('de')['title']);
        $this->assertTrue($tour->isOn(TravelSeason::Autumn, 'en'));
        $this->assertFalse($tour->isOn(TravelSeason::Autumn, 'de'));
        $this->assertTrue($tour->isOn(TravelSeason::Summer, 'de'));
        $this->assertPushedForBothLanguages();
    }

    public function test_manual_gyg_action_is_hidden_once_the_api_token_is_set(): void
    {
        $this->toursManager()->set('activeTab', 'summer-de')->assertTableActionVisible('addGygTour');

        config(['services.gyg.access_token' => 'gyg-test-token']);

        $this->toursManager()->set('activeTab', 'summer-de')->assertTableActionHidden('addGygTour');
    }

    public function test_editing_a_manual_tour_title_keeps_its_status_and_pushes(): void
    {
        $tour = $this->manualTour(['status_de' => 'active']);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->mountTableAction('edit', $tour)
            ->assertTableActionDataSet(['url_de' => self::GYG_URL_DE, 'title_de' => 'Bootstour', 'title_en' => 'Boat tour', 'pages_de' => ['summer'], 'pages_en' => ['summer']])
            ->setTableActionData(['title_de' => 'Neue Bootstour'])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $tour->refresh();
        $this->assertSame('Neue Bootstour', $tour->contentFor('de')['title']);
        $this->assertSame(TourStatus::Active, $tour->status_de);
        Http::assertNothingSent();
        $this->assertPushedForBothLanguages();
    }

    public function test_changing_a_manual_tour_address_resets_and_rechecks_that_language(): void
    {
        config(['services.dataforseo.api_key' => '']);
        $tour = $this->manualTour(['status_de' => 'active', 'status_en' => 'active', 'checked_at_en' => '2026-12-12 04:30:00']);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('edit', $tour, data: [
                'url_de' => 'https://www.getyourguide.de/berlin-l17/andere-tour-t777/',
                'url_en' => '',
                'title_de' => 'Andere Tour',
                'title_en' => '',
            ])
            ->assertHasNoTableActionErrors();

        $tour->refresh();
        $this->assertSame('777', $tour->product_code);
        $this->assertSame(TourStatus::Unknown, $tour->status_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertNull($tour->checked_at_en);
        $this->assertArrayNotHasKey('en', $tour->content);
    }

    public function test_api_tours_can_be_edited_but_not_confirmed_by_hand(): void
    {
        $tour = $this->tour();
        $manual = $this->manualTour();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->assertTableActionVisible('edit', $tour)
            ->assertTableActionHidden('confirmOffered', $tour)
            ->assertTableActionHidden('confirmGone', $tour)
            ->assertTableActionVisible('check', $tour)
            ->assertTableActionVisible('loadViatorDescription', $tour)
            ->assertTableActionVisible('delete', $tour)
            ->assertTableActionHidden('loadViatorDescription', $manual)
            ->mountTableAction('edit', $tour)
            ->assertFormFieldDoesNotExist('url_de', 'mountedTableActionForm')
            ->assertFormFieldExists('description_de', 'mountedTableActionForm');
    }

    public function test_the_edit_dialog_places_the_tour_on_checked_pages_and_checks_it(): void
    {
        $this->fakeViatorProducts();
        $this->tour(['position' => 4, 'season' => 'autumn', 'languages' => ['de']]);
        $tour = $this->tour(['product_code' => '245539P11', 'position' => 2, 'languages' => ['de']]);

        $this->toursManager()
            ->callTableAction('edit', $tour, data: ['pages_de' => ['summer', 'autumn'], 'pages_en' => ['overview']])
            ->assertHasNoTableActionErrors();

        $tour->refresh();
        $this->assertSame(2, $tour->slotPosition(TravelSeason::Summer, 'de'));
        $this->assertSame(5, $tour->slotPosition(TravelSeason::Autumn, 'de'));
        $this->assertSame(1, $tour->slotPosition(TravelSeason::Overview, 'en'));
        $this->assertSame(3, $tour->slots()->count());
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Active, $tour->status_en);
        $this->assertPushedForBothLanguages();
    }

    public function test_unchecking_a_page_removes_only_its_slot(): void
    {
        $tour = $this->tour(['season' => 'overview']);

        $this->toursManager()
            ->callTableAction('edit', $tour, data: ['pages_de' => [], 'pages_en' => ['overview']])
            ->assertHasNoTableActionErrors();

        $this->assertModelExists($tour);
        $this->assertSame(['en'], $tour->slots()->pluck('language')->all());
        Http::assertNothingSent();
        $this->assertPushedForBothLanguages();
    }

    public function test_descriptions_are_saved_sanitized(): void
    {
        $tour = $this->tour();

        $this->toursManager()
            ->callTableAction('edit', $tour, data: [
                'description_de' => '<div>Mit <b>Badestopp</b> und <a href="https://www.vonortzuort.reisen/">Tipps</a><script>alert(1)</script></div><div><br></div>',
                'description_en' => '<div><br></div>',
            ])
            ->assertHasNoTableActionErrors();

        $tour->refresh();
        $this->assertSame('<p>Mit <strong>Badestopp</strong> und <a href="https://www.vonortzuort.reisen/" rel="nofollow noopener" target="_blank">Tipps</a></p>', $tour->description_de);
        $this->assertNull($tour->description_en);
        Http::assertNothingSent();
        $this->assertPushedForBothLanguages();
    }

    public function test_a_description_link_without_https_is_rejected(): void
    {
        $tour = $this->tour(['description_de' => '<p>Alt</p>']);

        $this->toursManager()
            ->callTableAction('edit', $tour, data: ['description_de' => '<div><a href="http://example.com/">Seite</a></div>'])
            ->assertHasTableActionErrors(['description_de'])
            ->assertSee('Links müssen mit https:// beginnen');

        $this->assertSame('<p>Alt</p>', $tour->fresh()->description_de);
    }

    public function test_loading_the_viator_description_replaces_both_languages(): void
    {
        $tour = $this->tour([
            'description_de' => '<p>Alt</p>',
            'description_en' => '<p>Old</p>',
            'content' => [
                'de' => ['title' => 'Tour', 'description' => "Erster Absatz\nzweite Zeile\n\nZweiter Absatz"],
                'en' => ['title' => 'Tour', 'description' => 'First paragraph'],
            ],
        ]);

        $this->toursManager()
            ->callTableAction('loadViatorDescription', $tour)
            ->assertNotified('Beschreibung von Viator geladen');

        $tour->refresh();
        $this->assertSame('<p>Erster Absatz<br>zweite Zeile</p><p>Zweiter Absatz</p>', $tour->description_de);
        $this->assertSame('<p>First paragraph</p>', $tour->description_en);
        Http::assertNothingSent();
        $this->assertPushedForBothLanguages();
    }

    public function test_loading_the_viator_description_without_checked_text_changes_nothing(): void
    {
        $tour = $this->tour(['description_de' => '<p>Alt</p>', 'content' => ['de' => ['title' => 'Tour']]]);

        $this->toursManager()
            ->callTableAction('loadViatorDescription', $tour)
            ->assertNotified('Kein Text von Viator vorhanden');

        $this->assertSame('<p>Alt</p>', $tour->fresh()->description_de);
        Queue::assertNothingPushed();
    }

    public function test_removing_a_tour_from_a_page_deletes_only_that_slot(): void
    {
        $tour = $this->tour(['position' => 1]);

        $this->toursManager()
            ->set('activeTab', 'summer-en')
            ->callTableAction('removeFromPage', $tour);

        $this->assertModelExists($tour);
        $this->assertSame(['de'], $tour->slots()->pluck('language')->all());
        $this->assertPushedForBothLanguages();
    }

    public function test_deleting_a_tour_updates_alerts_and_pushes(): void
    {
        $tours = collect(range(1, 4))->map(fn (int $position): PlaceTour => $this->tour(['position' => $position, 'status_de' => 'active'], linkable: true));

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('delete', $tours[0]);

        $this->assertModelMissing($tours[0]);
        $this->assertSame('no_spare', $this->place->fresh()->tour_alerts['summer.de'] ?? null);
        $this->assertPushedForBothLanguages();
    }

    public function test_reordering_a_page_tab_rewrites_only_that_page_and_language_and_pushes(): void
    {
        $first = $this->tour(['position' => 1]);
        $second = $this->tour(['position' => 2]);
        $third = $this->tour(['position' => 3]);
        $overview = $this->tour(['season' => 'overview', 'position' => 1]);

        $this->toursManager()
            ->set('activeTab', 'summer-en')
            ->call('reorderTable', [(string) $third->id, (string) $first->id, (string) $second->id]);

        $this->assertSame(1, $third->fresh()->slotPosition(TravelSeason::Summer, 'en'));
        $this->assertSame(2, $first->fresh()->slotPosition(TravelSeason::Summer, 'en'));
        $this->assertSame(3, $second->fresh()->slotPosition(TravelSeason::Summer, 'en'));
        $this->assertSame([1, 2, 3], array_map(fn (PlaceTour $tour): ?int => $tour->fresh()->slotPosition(TravelSeason::Summer, 'de'), [$first, $second, $third]));
        $this->assertSame(1, $overview->fresh()->slotPosition(TravelSeason::Overview, 'en'));
        $this->assertPushedForBothLanguages();
    }

    public function test_reordering_ignores_tours_of_other_places(): void
    {
        $own = $this->tour(['position' => 1]);
        $foreign = PlaceTour::factory()->on('summer', ['de'], 7)->create();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->call('reorderTable', [(string) $foreign->id, (string) $own->id]);

        $this->assertSame(7, $foreign->fresh()->slotPosition(TravelSeason::Summer, 'de'));
        $this->assertSame(1, $own->fresh()->slotPosition(TravelSeason::Summer, 'de'));
    }

    public function test_reordering_does_nothing_on_the_all_tab(): void
    {
        $first = $this->tour(['position' => 1]);
        $second = $this->tour(['position' => 2]);

        $this->toursManager()->call('reorderTable', [(string) $second->id, (string) $first->id]);

        $this->assertSame(1, $first->fresh()->slotPosition(TravelSeason::Summer, 'de'));
        Queue::assertNothingPushed();
    }

    public function test_checking_a_manual_link_now_runs_the_checker_for_both_languages(): void
    {
        $this->fakeDataForSeo();
        $tour = $this->manualTour(['check_attempted_at_de' => '2026-12-12 04:30:00']);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->assertTableActionVisible('check', $tour)
            ->callTableAction('check', $tour)
            ->assertNotified();

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Active, $tour->status_en);
        $this->assertSame('Bootstour', $tour->contentFor('de')['title']);
        Http::assertSentCount(2);
        $this->assertPushedForBothLanguages();
    }

    public function test_checking_an_api_tour_now_fetches_both_languages(): void
    {
        $this->fakeViatorProducts();
        $tour = $this->tour(['product_code' => '245539P11']);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('check', $tour)
            ->assertNotified('Tour geprüft');

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Active, $tour->status_en);
    }

    public function test_manual_review_still_offered_and_gone(): void
    {
        $tour = $this->manualTour(['status_de' => 'unavailable', 'unavailable_since_de' => '2026-12-01 04:30:00']);

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('confirmOffered', $tour);

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Active, $tour->status_en);
        $this->assertNull($tour->unavailable_since_de);
        $this->assertPushedForBothLanguages();

        $this->toursManager()
            ->set('activeTab', 'summer-de')
            ->callTableAction('confirmGone', $tour);

        $tour->refresh();
        $this->assertSame(TourStatus::Unavailable, $tour->status_de);
        $this->assertSame(TourStatus::Unavailable, $tour->status_en);
        $this->assertSame('2026-12-13 10:00:00', $tour->unavailable_since_de->format('Y-m-d H:i:s'));
        Http::assertNothingSent();
    }

    private function toursManager(): Testable
    {
        return Livewire::test(ToursRelationManager::class, [
            'ownerRecord' => $this->place,
            'pageClass' => EditPlace::class,
        ]);
    }

    /**
     * Creates a tour of the place on the page given by the pseudo attributes season (default summer), position
     * (default 0) and languages (default both, empty for no page).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function tour(array $attributes = [], bool $linkable = false): PlaceTour
    {
        $factory = $linkable ? PlaceTour::factory()->linkable() : PlaceTour::factory();

        return $this->placed($factory, ['place_id' => $this->place->id] + $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function placed(PlaceTourFactory $factory, array $attributes): PlaceTour
    {
        $season = $attributes['season'] ?? 'summer';
        $position = $attributes['position'] ?? 0;
        $languages = $attributes['languages'] ?? ['de', 'en'];
        unset($attributes['season'], $attributes['position'], $attributes['languages']);

        return $factory->on($season, $languages, $position)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function manualTour(array $attributes = []): PlaceTour
    {
        return $this->placed(PlaceTour::factory()->manualGyg(), $attributes + [
            'place_id' => $this->place->id,
            'product_code' => '1284996',
            'content' => [
                'de' => ['title' => 'Bootstour', 'url' => self::GYG_URL_DE],
                'en' => ['title' => 'Boat tour', 'url' => self::GYG_URL_EN],
            ],
        ]);
    }

    private function fakeViatorSearch(): void
    {
        Http::fake([self::VIATOR.'/products/search*' => Http::response($this->fixture('viator-search-korfu-de'))]);
    }

    /**
     * Product 245539P11 is active in both languages, every other product is unknown to Viator (404, unavailable).
     */
    private function fakeViatorProducts(): void
    {
        Http::fake([
            self::VIATOR.'/products/245539P11*' => fn (Request $request) => Http::response($this->fixture(
                $request->header('Accept-Language')[0] === 'de-DE' ? 'viator-product-active-de' : 'viator-product-active-en',
            )),
            self::VIATOR.'/availability/schedules/*' => Http::response($this->fixture('viator-schedule-active')),
            self::VIATOR.'/products/*' => Http::response($this->fixture('viator-product-unknown'), 404),
        ]);
    }

    private function fakeDataForSeo(): void
    {
        Http::fake([
            self::DATAFORSEO => fn (Request $request) => Http::response($this->fixture(
                str_contains($request[0]['url'], 'getyourguide.de') ? 'dataforseo-gyg-live-de' : 'dataforseo-gyg-live-en',
            )),
        ]);
    }

    private function assertPushedForBothLanguages(): void
    {
        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->place->is($this->place) && $job->language === 'de');
        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->place->is($this->place) && $job->language === 'en');
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/fixtures/tours/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
