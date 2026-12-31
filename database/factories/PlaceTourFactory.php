<?php

namespace Database\Factories;

use App\Enums\TravelSeason;
use App\Models\Place;
use App\Models\PlaceTour;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceTour>
 */
class PlaceTourFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'place_id' => Place::factory(),
            'provider' => 'viator',
            'product_code' => fake()->unique()->numerify('######P#'),
            'entry' => 'api',
            'content' => null,
        ];
    }

    /**
     * Places the tour on a season page in the given languages at the given position.
     *
     * @param  list<string>  $languages
     */
    public function on(TravelSeason|string $season, array $languages = ['de', 'en'], int $position = 0): static
    {
        $season = $season instanceof TravelSeason ? $season : TravelSeason::from($season);

        return $this->afterCreating(function (PlaceTour $tour) use ($season, $languages, $position): void {
            foreach ($languages as $language) {
                $tour->slots()->create(['season' => $season, 'language' => $language, 'position' => $position]);
            }

            $tour->unsetRelation('slots');
        });
    }

    /**
     * Tour that is active in both languages.
     */
    public function active(): static
    {
        return $this->state(fn (): array => [
            'status_de' => 'active',
            'status_en' => 'active',
        ]);
    }

    /**
     * Viator tour with a title and a product link in both languages, so it gets a card.
     */
    public function linkable(): static
    {
        return $this->state(fn (array $attributes): array => [
            'content' => [
                'de' => ['title' => 'Tour '.$attributes['product_code'], 'url' => 'https://www.viator.com/tours/Test/d1-'.$attributes['product_code']],
                'en' => ['title' => 'Tour '.$attributes['product_code'], 'url' => 'https://www.viator.com/tours/Test/d1-'.$attributes['product_code']],
            ],
        ]);
    }

    /**
     * GetYourGuide tour entered by hand.
     */
    public function manualGyg(): static
    {
        return $this->state(fn (): array => [
            'provider' => 'gyg',
            'entry' => 'manual',
            'product_code' => fake()->unique()->numerify('#######'),
        ]);
    }
}
