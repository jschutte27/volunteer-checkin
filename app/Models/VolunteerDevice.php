<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A phone/browser signed in to volunteer self check-in. Only a hash of its token is stored. */
#[Fillable(['email', 'token_hash', 'ip', 'user_agent', 'last_used_at', 'expires_at'])]
class VolunteerDevice extends Model
{
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function scopeUsable(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
