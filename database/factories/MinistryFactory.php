<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class MinistryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'category' => null,
            'active' => true,
            'sort_order' => 0,
        ];
    }
}
