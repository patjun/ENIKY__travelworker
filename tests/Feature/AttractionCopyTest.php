<?php

namespace Tests\Feature;

use App\Filament\Resources\AttractionResource;
use App\Filament\Resources\AttractionResource\Pages\EditAttraction;
use App\Filament\Resources\AttractionResource\Pages\ListAttractions;
use App\Models\AccessibilityAttribute;
use App\Models\Attraction;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AttractionCopyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function makeSyncedAttraction(): Attraction
    {
        $attraction = Attraction::factory()->withPrices()->create([
            'name' => 'Zoo Berlin',
            'en_name' => 'Berlin Zoo',
            'transit_lines' => 'U2',
            'en_transit_lines' => 'U2',
            'facts_topics' => ['address', 'transit'],
            'wp_de_id' => 101,
            'wp_en_id' => 202,
            'wp_de_last_sync' => '2026-12-01 10:00:00',
            'wp_en_last_sync' => '2026-12-01 10:00:00',
            'task_id' => 'task-de',
            'en_task_id' => 'task-en',
            'job_status' => 'task_posted',
            'en_job_status' => 'task_posted',
        ]);
        $attraction->accessibilityAttributes()->attach(AccessibilityAttribute::factory()->count(2)->create());
        $attraction->generateWidgets();
        $attraction->save();

        return $attraction->fresh();
    }

    public function test_copy_puts_kopie_before_the_title_and_keeps_the_data(): void
    {
        $original = $this->makeSyncedAttraction();

        $copy = $original->duplicate();

        $this->assertNotSame($original->id, $copy->id);
        $this->assertSame('Kopie Zoo Berlin', $copy->name);
        $this->assertSame('Copy Berlin Zoo', $copy->en_name);
        $this->assertSame($original->city_id, $copy->city_id);
        $this->assertSame($original->street, $copy->street);
        $this->assertSame($original->prices, $copy->prices);
        $this->assertSame(['address', 'transit'], $copy->facts_topics);
        $this->assertEqualsCanonicalizing(
            $original->accessibilityAttributes->modelKeys(),
            $copy->accessibilityAttributes->modelKeys()
        );
    }

    public function test_copy_is_a_new_attraction_for_wordpress_and_dataforseo(): void
    {
        $copy = $this->makeSyncedAttraction()->duplicate()->fresh();

        foreach (['wp_de_id', 'wp_en_id', 'wp_de_last_sync', 'wp_en_last_sync', 'task_id', 'en_task_id', 'job_status', 'en_job_status'] as $column) {
            $this->assertNull($copy->{$column}, $column);
        }
    }

    public function test_copy_gets_its_own_widgets_marked_as_changed(): void
    {
        Carbon::setTestNow('2026-12-07 10:00:00');
        $original = $this->makeSyncedAttraction();

        Carbon::setTestNow('2026-12-07 12:00:00');
        $copy = $original->duplicate()->fresh();

        $this->assertStringContainsString('Kopie Zoo Berlin', $copy->contact_info_html);
        $this->assertStringStartsWith('<div class="am-facts-bar">', $copy->facts_html);
        $this->assertTrue($copy->contact_info_changed_at->equalTo(Carbon::parse('2026-12-07 12:00:00')));
        $this->assertTrue($copy->en_facts_changed_at->equalTo(Carbon::parse('2026-12-07 12:00:00')));
        $this->assertTrue($copy->rating_changed_at->equalTo(Carbon::parse('2026-12-07 12:00:00')));
        $this->assertTrue($copy->en_prices_changed_at->equalTo(Carbon::parse('2026-12-07 12:00:00')));
        $this->assertTrue($copy->structured_data_changed_at->equalTo(Carbon::parse('2026-12-07 12:00:00')));
    }

    public function test_original_stays_unchanged(): void
    {
        $original = $this->makeSyncedAttraction();
        $before = $original->fresh()->getAttributes();

        $original->duplicate();

        $this->assertSame($before, $original->fresh()->getAttributes());
        $this->assertCount(2, $original->fresh()->accessibilityAttributes);
    }

    public function test_copy_without_english_name_keeps_it_empty(): void
    {
        $original = $this->makeSyncedAttraction();
        $original->update(['en_name' => null]);

        $this->assertNull($original->duplicate()->en_name);
    }

    public function test_list_row_action_copies_and_opens_the_copy(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $original = $this->makeSyncedAttraction();

        $component = Livewire::test(ListAttractions::class)
            ->callTableAction('copy', $original);

        $copy = Attraction::query()->where('name', 'Kopie Zoo Berlin')->sole();
        $component->assertRedirect(AttractionResource::getUrl('edit', ['record' => $copy]));
    }

    public function test_edit_page_action_copies_and_opens_the_copy(): void
    {
        $this->actingAs($this->createUserWithRole('admin'));
        $original = $this->makeSyncedAttraction();

        $component = Livewire::test(EditAttraction::class, ['record' => $original->getRouteKey()])
            ->callAction('copy');

        $copy = Attraction::query()->where('name', 'Kopie Zoo Berlin')->sole();
        $component->assertRedirect(AttractionResource::getUrl('edit', ['record' => $copy]));
    }

    public function test_users_who_cannot_create_attractions_do_not_see_the_copy_action(): void
    {
        $this->createUserWithRole('admin');
        Role::create(['name' => 'viewer'])->givePermissionTo('view attractions');
        $this->actingAs($this->createUserWithRole('viewer'));
        $original = $this->makeSyncedAttraction();

        Livewire::test(ListAttractions::class)
            ->assertTableActionHidden('copy', $original);
    }
}
