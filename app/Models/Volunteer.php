<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'first_name', 'last_name', 'badge_code', 'email', 'cell_phone', 'home_phone',
    'default_ministry_id', 'last_ministry_id', 'last_checked_in_at', 'active', 'comment', 'legacy_id',
])]
class Volunteer extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'last_checked_in_at' => 'datetime',
        ];
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    public function defaultMinistry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class, 'default_ministry_id');
    }

    public function lastMinistry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class, 'last_ministry_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function openVisit(): HasOne
    {
        return $this->hasOne(Visit::class)->whereNull('checked_out_at')->latestOfMany('checked_in_at');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }

    /**
     * Name search for the kiosk: every word typed must match the start of the
     * first or last name ("jo sm" finds "John Smith").
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $words = preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word).'%';
            $query->where(fn (Builder $q) => $q
                ->where('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like));
        }
    }
}
