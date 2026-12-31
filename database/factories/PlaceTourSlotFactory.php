<?php

namespace Database\Factories;

use App\Models\PlaceTour;
use App\Models\PlaceTourSlot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaceTourSlot>
 */
class PlaceTourSlotFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'place_tour_id' => PlaceTour::factory(),
            'season' => 'summer',
            'language' => 'de',
            'position' => 0,
        ];
    }
}
