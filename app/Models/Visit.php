<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'volunteer_id', 'ministry_id', 'kiosk_id', 'checkout_kiosk_id', 'check_in_method', 'checked_in_at', 'checked_out_at', 'duration_minutes',
    'checkout_method', 'passed_screening', 'comment', 'legacy_id', 'volunteer_edited_at', 'hours_only',
])]
class Visit extends Model
{
    use HasFactory;

    public const CHECKIN_KIOSK = 'kiosk';
    public const CHECKIN_SELF = 'self';
    public const CHECKIN_ADMIN = 'admin';

    public const CHECKIN_IMPORT = 'import';

    /** Added afterwards by the volunteer on /me ("I forgot to check in"). */
    public const CHECKIN_SELF_ADDED = 'self_added';

    public const CHECKOUT_KIOSK = 'kiosk';
    public const CHECKOUT_SELF = 'self';
    public const CHECKOUT_ADMIN = 'admin';
    public const CHECKOUT_AUTO = 'auto';
    public const CHECKOUT_SCREENING = 'screening';

    public const CHECKOUT_IMPORT = 'import';

    /** @return array<string, string> */
    public static function checkInMethods(): array
    {
        return [
            self::CHECKIN_KIOSK => 'Kiosk',
            self::CHECKIN_SELF => 'Self',
            self::CHECKIN_ADMIN => 'Admin',
            self::CHECKIN_IMPORT => 'Imported',
            self::CHECKIN_SELF_ADDED => 'Added by volunteer',
        ];
    }

    /** @return array<string, string> */
    public static function checkoutMethods(): array
    {
        return [
            self::CHECKOUT_KIOSK => 'Kiosk',
            self::CHECKOUT_SELF => 'Self',
            self::CHECKOUT_ADMIN => 'Admin',
            self::CHECKOUT_AUTO => 'Auto',
            self::CHECKOUT_SCREENING => 'Failed screening',
            self::CHECKOUT_IMPORT => 'Imported',
        ];
    }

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
            'volunteer_edited_at' => 'datetime',
            'hours_only' => 'boolean',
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

    /** The kiosk used to check in. */
    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    /** The kiosk used to check out (can differ from the check-in kiosk). */
    public function checkoutKiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class, 'checkout_kiosk_id');
    }

    /** How they checked in, e.g. "Kiosk - Front desk" or "Self". */
    public function checkInLabel(): ?string
    {
        return self::methodLabel($this->check_in_method, self::checkInMethods(), self::CHECKIN_KIOSK, $this->kiosk);
    }

    /** How they checked out, e.g. "Kiosk - Front desk" or "Auto". */
    public function checkOutLabel(): ?string
    {
        return self::methodLabel($this->checkout_method, self::checkoutMethods(), self::CHECKOUT_KIOSK, $this->checkoutKiosk);
    }

    private static function methodLabel(?string $method, array $labels, string $kioskMethod, ?Kiosk $kiosk): ?string
    {
        if ($method === null) {
            return null;
        }
        $label = $labels[$method] ?? $method;

        // Older check-outs (and deleted kiosks) have no kiosk recorded: just "Kiosk".
        return $method === $kioskMethod && $kiosk ? "{$label} - {$kiosk->name}" : $label;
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
        // Qualified, so the scope also works on queries joined to other tables.
        $query->whereNotNull($query->qualifyColumn('checked_out_at'))->where($query->qualifyColumn('passed_screening'), true);
    }
}
