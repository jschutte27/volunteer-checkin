<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'volunteer_id', 'ministry_id', 'kiosk_id', 'check_in_method', 'checked_in_at', 'checked_out_at', 'duration_minutes',
    'checkout_method', 'passed_screening', 'comment', 'legacy_id',
])]
class Visit extends Model
{
    use HasFactory;

    public const CHECKIN_KIOSK = 'kiosk';
    public const CHECKIN_SELF = 'self';
    public const CHECKIN_ADMIN = 'admin';

    public const CHECKOUT_KIOSK = 'kiosk';
    public const CHECKOUT_SELF = 'self';
    public const CHECKOUT_ADMIN = 'admin';
    public const CHECKOUT_AUTO = 'auto';
    public const CHECKOUT_SCREENING = 'screening';

    protected static function booted(): void
    {
        // Keep the stored duration in step with the times, whoever edits them.
        static::saving(function (Visit $visit) {
            $visit->duration_minutes = $visit->checked_out_at && $visit->checked_in_at
                ? max(0, (int) $visit->checked_in_at->diffInMinutes($visit->checked_out_at))
                : null;
        });
    }

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'passed_screening' => 'boolean',
            'duration_minutes' => 'integer',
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

    /** Visits that count towards hours: completed, and passed screening. */
    public function scopeCountable(Builder $query): void
    {
        $query->whereNotNull('checked_out_at')->where('passed_screening', true);
    }
}
