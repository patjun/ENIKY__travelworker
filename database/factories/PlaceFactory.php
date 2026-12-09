<?php

namespace Database\Factories;

use App\Models\Country;
use App\Models\Place;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Place>
 */
class PlaceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'key' => str($name)->slug()->append('-'.fake()->unique()->numberBetween(1, 99999))->toString(),
            'name_de' => $name,
            'name_en' => $name,
            'country_id' => Country::factory(),
            'timezone' => 'Europe/Lisbon',
            'land_lat' => fake()->latitude(36, 44),
            'land_lon' => fake()->longitude(-9, 20),
            'sea_lat' => null,
            'sea_lon' => null,
            'viator_destination_id' => null,
            'viator_tags' => [],
            'gyg_radius_km' => 20,
            'wp_category_slug' => str($name)->slug()->toString(),
        ];
    }

    /**
     * Place with a sea coordinate for the water temperature.
     */
    public function withSea(): static
    {
        return $this->state(fn (array $attributes): array => [
            'sea_lat' => $attributes['land_lat'] - 0.05,
            'sea_lon' => $attributes['land_lon'] + 0.05,
        ]);
    }
}
