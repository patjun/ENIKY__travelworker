<?php

namespace Tests\Feature;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource\Pages\EditPlace;
use App\Jobs\ComputeClimateNormals;
use App\Models\ClimateDay;
use App\Models\Place;
use App\Services\PlacePushService;
use Carbon\CarbonPeriod;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Tests\TestCase;

class PlacePushTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://wp.example.test/wp-json/attraction-manager/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config(['wordpress.de' => ['api_url' => self::API, 'username' => 'travelworker', 'password' => 'app pass word']]);
        Http::preventStrayRequests();
    }

    private function korfu(ClimateStatus $status = ClimateStatus::Ok): Place
    {
        $place = Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu', 'climate_status' => $status]);
        $place->climateDays()->create(['date' => '2025-01-15', 'temp_max' => 12.0, 'temp_min' => 10.0, 'precip_mm' => 2.4]);

        return $place;
    }

    /**
     * Same values every day from 1991 to 2025, so the computation is complete and matches the reference.
     */
    private function completeKorfu(): Place
    {
        $place = Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu']);
        $rows = [];

        foreach (CarbonPeriod::create('1991-01-01', '2025-12-31') as $date) {
            $rows[] = ['place_id' => $place->id, 'date' => $date->toDateString(), 'temp_max' => 12.0, 'temp_min' => 8.0, 'precip_mm' => 1.0];
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            ClimateDay::insert($chunk);
        }

        $place->climateReferences()->create(['month' => 1, 'metric' => 'temp_max', 'value' => 12.0]);

        return $place;
    }

    private function fakeWordPress(int $status = 200): void
    {
        Http::fake([self::API.'/places/korfu' => Http::response(['ok' => true], $status)]);
    }

    public function test_dry_run_prints_the_json_and_sends_nothing(): void
    {
        $this->korfu();

        $this->artisan('travel:push', ['place' => 'korfu', '--dry-run' => true])
            ->expectsOutputToContain('"key": "korfu"')
            ->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_push_posts_the_payload_with_the_wordpress_user(): void
    {
        $place = $this->korfu();
        $this->fakeWordPress();
        $this->travelTo('2026-12-10 12:00:00');

        $this->artisan('travel:push', ['place' => 'korfu'])->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::API.'/places/korfu'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('travelworker:apppassword'))
            && $request['schema_version'] === 1);
        $place->refresh();
        $this->assertSame('2026-12-10 12:00:00', $place->pushed_at->toDateTimeString());
        $this->assertNotNull($place->push_hash);
    }

    public function test_push_without_place_sends_every_place(): void
    {
        $this->korfu();
        Place::factory()->create(['key' => 'lissabon']);
        Http::fake([self::API.'/places/*' => Http::response(['ok' => true])]);

        $this->artisan('travel:push')->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_failed_push_is_reported_by_the_command(): void
    {
        $this->korfu();
        $this->fakeWordPress(401);

        $this->artisan('travel:push', ['place' => 'korfu'])
            ->expectsOutputToContain('401')
            ->assertFailed();
    }

    public function test_computation_pushes_automatically_only_when_the_json_changed(): void
    {
        $place = $this->completeKorfu();
        $this->fakeWordPress();

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');
        $this->travel(1)->days();
        ComputeClimateNormals::dispatchSync($place->id, 'batch-2');

        $this->assertSame(ClimateStatus::Ok, $place->refresh()->climate_status);
        Http::assertSentCount(1);
    }

    public function test_computation_in_review_does_not_push(): void
    {
        $place = $this->korfu();
        $this->fakeWordPress();

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $this->assertSame(ClimateStatus::Review, $place->refresh()->climate_status);
        Http::assertNothingSent();
    }

    public function test_failed_automatic_push_notifies_and_logs(): void
    {
        $editor = $this->createUserWithRole('editor');
        $place = $this->completeKorfu();
        $this->fakeWordPress(403);
        Log::spy();

        ComputeClimateNormals::dispatchSync($place->id, 'batch-1');

        $this->assertNull($place->refresh()->pushed_at);
        $this->assertTrue($editor->notifications()->get()->contains(fn ($notification): bool => str_contains($notification->data['title'], 'WordPress')));
        Log::shouldHaveReceived('error')->withArgs(fn (string $message): bool => str_contains($message, 'korfu'))->atLeast()->once();
    }

    public function test_editor_can_view_the_json_and_send_it(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($this->createUserWithRole('editor'));
        $place = $this->korfu();
        $this->fakeWordPress();

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->mountAction('viewJson')
            ->assertSee('schema_version');

        Livewire::test(EditPlace::class, ['record' => $place->getRouteKey()])
            ->callAction('pushToWordPress');

        $this->assertNotNull($place->refresh()->pushed_at);
        Http::assertSentCount(1);
    }

    public function test_service_reports_whether_it_pushed(): void
    {
        $place = $this->korfu();
        $this->fakeWordPress();
        $service = app(PlacePushService::class);

        $this->assertTrue($service->push($place, onlyIfChanged: true));
        $this->assertFalse($service->push($place, onlyIfChanged: true));
        $this->assertTrue($service->push($place));
    }
}
