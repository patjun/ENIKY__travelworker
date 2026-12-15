<?php

namespace Tests\Feature;

use App\Enums\FactsTopic;
use App\Models\AccessibilityAttribute;
use App\Models\Attraction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrefillFactsTopicsCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, array<string, mixed>>
     */
    private function hours(): array
    {
        return [[
            'name' => null,
            'is_year_round' => true,
            'start_date' => null,
            'end_date' => null,
            'time_slots' => [['days' => ['monday'], 'open_time' => '09:00', 'close_time' => '17:00']],
        ]];
    }

    /**
     * Attraction with address, contact and rating from the factory and no opening
     * hours, plus the given data.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function makeAttraction(array $attributes = []): Attraction
    {
        return Attraction::factory()->create(['manual_opening_hours' => null, ...$attributes]);
    }

    public function test_priority_order_starts_with_admission(): void
    {
        $this->assertSame(
            [
                FactsTopic::Admission,
                FactsTopic::OpeningHours,
                FactsTopic::Address,
                FactsTopic::Transit,
                FactsTopic::Rating,
                FactsTopic::Accessibility,
                FactsTopic::Contact,
            ],
            FactsTopic::byPriority()
        );
    }

    public function test_takes_the_three_most_important_topics_with_data(): void
    {
        $attraction = Attraction::factory()->withPrices()->create(['manual_opening_hours' => $this->hours()]);

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $this->assertSame(['admission', 'opening_hours', 'address'], $attraction->fresh()->facts_topics);
    }

    public function test_skips_topics_without_data_in_one_language(): void
    {
        $attraction = $this->makeAttraction(['transit_lines' => 'U2', 'en_transit_lines' => null, 'transit_stop' => null, 'en_transit_stop' => null, 'parking' => null, 'en_parking' => null]);

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $this->assertSame(['address', 'rating', 'contact'], $attraction->fresh()->facts_topics);
    }

    public function test_uses_accessibility_when_it_is_among_the_first_three(): void
    {
        $attraction = $this->makeAttraction(['rating_value' => null, 'rating_votes_count' => null]);
        $attraction->accessibilityAttributes()->attach(AccessibilityAttribute::factory()->create());

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $this->assertSame(['address', 'accessibility', 'contact'], $attraction->fresh()->facts_topics);
    }

    public function test_two_topics_are_enough(): void
    {
        $attraction = $this->makeAttraction(['rating_value' => null, 'rating_votes_count' => null, 'email' => null, 'website' => null, 'en_website' => null]);
        $attraction->update(['transit_lines' => 'U2', 'en_transit_lines' => 'U2']);

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $this->assertSame(['address', 'transit'], $attraction->fresh()->facts_topics);
    }

    public function test_fewer_than_two_topics_with_data_stay_empty(): void
    {
        $attraction = $this->makeAttraction(['rating_value' => null, 'rating_votes_count' => null, 'email' => null, 'website' => null, 'en_website' => null]);

        $this->artisan('attractions:prefill-facts-topics')
            ->expectsOutputToContain('1 ohne genug Daten')
            ->assertSuccessful();

        $this->assertNull($attraction->fresh()->facts_topics);
    }

    public function test_existing_choice_stays(): void
    {
        $attraction = $this->makeAttraction(['facts_topics' => ['contact', 'rating']]);

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $this->assertSame(['contact', 'rating'], $attraction->fresh()->facts_topics);
    }

    public function test_dry_run_lists_without_saving(): void
    {
        $attraction = $this->makeAttraction(['name' => 'Zoo Berlin']);

        $this->artisan('attractions:prefill-facts-topics', ['--dry-run' => true])
            ->expectsOutputToContain('Zoo Berlin | Adresse, Bewertung, Kontakt')
            ->expectsOutputToContain('Probelauf')
            ->assertSuccessful();

        $this->assertNull($attraction->fresh()->facts_topics);
    }

    public function test_does_not_touch_widgets_or_change_dates(): void
    {
        $attraction = $this->makeAttraction();
        $attraction->generateWidgets();
        $attraction->save();
        $before = $attraction->fresh();

        $this->artisan('attractions:prefill-facts-topics')->assertSuccessful();

        $after = $attraction->fresh();
        $this->assertSame($before->facts_html, $after->facts_html);
        $this->assertEquals($before->facts_changed_at, $after->facts_changed_at);
    }
}
