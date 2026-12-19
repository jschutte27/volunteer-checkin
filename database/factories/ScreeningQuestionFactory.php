<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ScreeningQuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'question' => fake()->sentence().'?',
            'expected_answer' => false,
            'active' => true,
            'sort_order' => 0,
        ];
    }
}
