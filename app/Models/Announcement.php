<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'body', 'active'])]
class Announcement extends Model
{
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public static function current(): ?self
    {
        return self::where('active', true)->latest('updated_at')->first();
    }
}
