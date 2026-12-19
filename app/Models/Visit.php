<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'volunteer_id', 'ministry_id', 'kiosk_id', 'checked_in_at', 'checked_out_at',
    'checkout_method', 'passed_screening', 'comment', 'legacy_id',
])]
class Visit extends Model
{
    use HasFactory;

    public const CHECKOUT_KIOSK = 'kiosk';
    public const CHECKOUT_ADMIN = 'admin';
    public const CHECKOUT_AUTO = 'auto';
    public const CHECKOUT_SCREENING = 'screening';

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'passed_screening' => 'boolean',
        ];
    }

    public function volunteer(): BelongsTo
    {
        return $this->belongsTo(Volunteer::class);
    }

    public function ministry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class);
    }

    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(VisitAnswer::class);
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('checked_out_at');
    }

    public function isOpen(): bool
    {
        return $this->checked_out_at === null;
    }

    public function durationMinutes(): ?int
    {
        return $this->checked_out_at
            ? (int) $this->checked_in_at->diffInMinutes($this->checked_out_at)
            : null;
    }
}
