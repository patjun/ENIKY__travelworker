<?php

namespace Database\Factories;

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
            'season' => 'summer',
            'provider' => 'viator',
            'product_code' => fake()->unique()->numerify('######P#'),
            'entry' => 'api',
            'position' => 0,
            'content' => null,
        ];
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
