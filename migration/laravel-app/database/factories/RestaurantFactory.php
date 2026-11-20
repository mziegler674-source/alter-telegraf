<?php

namespace Database\Factories;

use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Restaurant> */
class RestaurantFactory extends Factory
{
    protected $model = Restaurant::class;

    public function definition(): array
    {
        return [
            'name' => 'Testrestaurant',
            'slug' => 'test-'.fake()->unique()->numberBetween(1000, 999999),
        ];
    }
}
