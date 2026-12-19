<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A one-time sign-in code emailed to a volunteer. Only an HMAC of the code is stored. */
#[Fillable(['email', 'code_hash', 'attempts', 'expires_at', 'used_at', 'requested_ip'])]
class VolunteerLoginCode extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'attempts' => 'integer'];
    }

    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', now());
    }
}
