<?php

namespace Tests\Feature;

use App\Jobs\PushPlaceToWordPress;
use App\Models\Place;
use App\Services\PlacePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\CallQueuedHandler;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PushPlaceToWordPressTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://wp.example.test/wp-json/attraction-manager/v1';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'wordpress.de' => ['api_url' => self::API, 'username' => 'travelworker', 'password' => 'app pass word'],
            'wordpress.en' => ['api_url' => null, 'username' => null, 'password' => null],
        ]);
        Http::preventStrayRequests();
        $this->travelTo('2026-12-13 04:30:00');
    }

    private function korfu(): Place
    {
        return Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu']);
    }

    public function test_dispatch_delayed_queues_the_job_thirty_seconds_later(): void
    {
        Queue::fake();
        $place = $this->korfu();

        PushPlaceToWordPress::dispatchDelayed($place, 'de');

        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->place->is($place)
            && $job->language === 'de'
            && $job->delay->equalTo(now()->addSeconds(30)));
    }

    public function test_job_is_unique_per_place_and_language(): void
    {
        Queue::fake();
        $place = $this->korfu();
        $other = Place::factory()->create(['key' => 'kreta']);

        PushPlaceToWordPress::dispatchDelayed($place, 'de');
        PushPlaceToWordPress::dispatchDelayed($place, 'de');
        PushPlaceToWordPress::dispatchDelayed($place, 'en');
        PushPlaceToWordPress::dispatchDelayed($other, 'de');

        Queue::assertPushed(PushPlaceToWordPress::class, 3);
        $this->assertSame("{$place->id}-de", (new PushPlaceToWordPress($place, 'de'))->uniqueId());
    }

    public function test_a_change_during_a_running_push_queues_the_next_push(): void
    {
        Queue::fake();
        $place = $this->korfu();
        PushPlaceToWordPress::dispatchDelayed($place, 'de');
        $queued = Queue::pushed(PushPlaceToWordPress::class)->sole();
        $this->mock(PlacePushService::class)->shouldReceive('pushLanguage')->once()->andReturnUsing(function () use ($place): bool {
            PushPlaceToWordPress::dispatchDelayed($place, 'de');

            return true;
        });

        app(CallQueuedHandler::class)->call(new FakeJob, ['command' => serialize($queued)]);

        Queue::assertPushed(PushPlaceToWordPress::class, 2);
    }

    public function test_dispatch_for_all_languages_queues_one_job_per_language(): void
    {
        Queue::fake();
        $place = $this->korfu();

        PushPlaceToWordPress::dispatchDelayedForAllLanguages($place);

        Queue::assertPushed(PushPlaceToWordPress::class, 2);
        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->language === 'de');
        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->language === 'en');
    }

    public function test_job_pushes_only_its_language_and_only_when_changed(): void
    {
        config(['wordpress.en' => ['api_url' => 'https://en.example.test/wp-json/attraction-manager/v1', 'username' => 'u', 'password' => 'p']]);
        Http::fake([self::API.'/places/korfu' => Http::response(['ok' => true])]);
        $place = $this->korfu();

        (new PushPlaceToWordPress($place, 'de'))->handle(app(PlacePushService::class));
        (new PushPlaceToWordPress($place->fresh(), 'de'))->handle(app(PlacePushService::class));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::API.'/places/korfu');
        $place->refresh();
        $this->assertNotNull($place->push_hash_de);
        $this->assertSame('2026-12-13 04:30:00', $place->pushed_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($place->push_hash_en);
    }

    public function test_language_without_wordpress_site_is_skipped_without_error(): void
    {
        $place = $this->korfu();

        (new PushPlaceToWordPress($place, 'en'))->handle(app(PlacePushService::class));

        Http::assertNothingSent();
        $this->assertNull($place->fresh()->push_hash_en);
    }

    public function test_service_push_language_reports_whether_it_sent(): void
    {
        Http::fake([self::API.'/places/korfu' => Http::response(['ok' => true])]);
        $place = $this->korfu();
        $service = app(PlacePushService::class);

        $this->assertTrue($service->pushLanguage($place, 'de', onlyIfChanged: true));
        $this->assertFalse($service->pushLanguage($place, 'de', onlyIfChanged: true));
        $this->assertFalse($service->pushLanguage($place, 'en', onlyIfChanged: true));
    }

    public function test_failed_push_fails_the_job_and_notifies(): void
    {
        Http::fake([self::API.'/places/korfu' => Http::response(['message' => 'Server down'], 500)]);
        $editor = $this->createUserWithRole('editor');
        $place = $this->korfu();

        try {
            PushPlaceToWordPress::dispatch($place, 'de');
            $this->fail('The job should fail.');
        } catch (RequestException) {
        }

        $this->assertNull($place->fresh()->push_hash_de);
        $notification = $editor->notifications()->sole();
        $this->assertSame('Korfu: Senden an WordPress (DE) fehlgeschlagen', $notification->data['title']);
    }

    public function test_job_is_dropped_when_its_place_was_deleted(): void
    {
        $this->assertTrue((new \ReflectionClass(PushPlaceToWordPress::class))->getProperty('deleteWhenMissingModels')->getDefaultValue());
    }
}
