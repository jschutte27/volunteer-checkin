<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class VolunteerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'cell_phone' => fake()->numerify('555-###-####'), // no extensions: the form's phone check rejects them
            'active' => true,
        ];
    }

    /** Allowed to sign in with Google or an email code (off by default). */
    public function remoteLogin(): static
    {
        return $this->state(['remote_login' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
