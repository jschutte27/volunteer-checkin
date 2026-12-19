<?php

namespace Database\Factories;

use App\Models\Kiosk;
use Illuminate\Database\Eloquent\Factories\Factory;

class KioskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Front desk',
            'token_hash' => null,
            'paired_at' => now(),
            'last_seen_at' => now(),
            'expires_at' => now()->addDays(30),
        ];
    }

    /** A kiosk paired with the given plain-text token. */
    public function withToken(string $token): static
    {
        return $this->state(['token_hash' => Kiosk::hashToken($token)]);
    }
}
