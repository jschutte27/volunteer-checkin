<?php

namespace App\Models;

use App\Support\CheckInSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'first_name', 'last_name', 'badge_code', 'email', 'remote_login', 'cell_phone', 'home_phone',
    'emergency_contact_name', 'emergency_contact_phone',
    'default_ministry_id', 'last_ministry_id', 'last_checked_in_at', 'active', 'comment', 'legacy_id',
    'signed_up_at', 'approved_at', 'approved_by',
])]
class Volunteer extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // Volunteers added by staff are approved straight away; only kiosk
        // sign-ups (signed_up_at set) can be left waiting for approval.
        static::creating(function (Volunteer $volunteer) {
            if ($volunteer->signed_up_at === null && $volunteer->approved_at === null) {
                $volunteer->approved_at = now();
            }
        });

        // Deleting someone keeps their check-ins (and hours) under "Deleted volunteer".
        static::deleting(function (Volunteer $volunteer) {
            if ($volunteer->placeholder) {
                return false;
            }
            Visit::where('volunteer_id', $volunteer->id)->update(['volunteer_id' => self::deletedPlaceholder()->id]);
        });

        // New or edited without a badge code: hand out the next number, if that's switched on.
        static::saving(function (Volunteer $volunteer) {
            if (blank($volunteer->badge_code) && ! $volunteer->placeholder && app(CheckInSettings::class)->autoBadgeNumbers()) {
                $volunteer->badge_code = (string) self::nextBadgeNumber();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'remote_login' => 'boolean',
            'placeholder' => 'boolean',
            'last_checked_in_at' => 'datetime',
            'signed_up_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /** One more than the highest all-digit badge code at or above the start, or the start itself. */
    public static function nextBadgeNumber(): int
    {
        $start = app(CheckInSettings::class)->badgeNumberStart();

        // Longest first, then highest: the first all-digit code is the largest number
        // (ignoring leading zeros), without needing a database-specific cast.
        $highest = self::query()->whereNotNull('badge_code')
            ->orderByRaw('length(badge_code) desc')->orderByDesc('badge_code')
            ->toBase()->select('badge_code')->cursor()
            ->map(fn ($row) => $row->badge_code)
            ->first(fn ($code) => ctype_digit((string) $code));

        return max($start, $highest !== null ? (int) $highest + 1 : $start);
    }

    public function isPendingApproval(): bool
    {
        return $this->approved_at === null;
    }

    public function approve(?User $by = null): void
    {
        $this->forceFill(['approved_at' => now(), 'approved_by' => $by?->id])->save();
    }

    public function scopePendingApproval(Builder $query): void
    {
        $query->whereNull('approved_at');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** Stored lower-case so Google sign-in can match it exactly. */
    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $value) => filled($value) ? strtolower(trim($value)) : null);
    }

    /** @return \Illuminate\Support\Collection<int, int> ids of active volunteers allowed to sign in remotely with this email */
    public static function idsForEmail(string $email): \Illuminate\Support\Collection
    {
        // lower() as well, in case older or imported rows weren't normalised.
        return self::active()->where('remote_login', true)->whereRaw('lower(email) = ?', [strtolower(trim($email))])->orderBy('first_name')->pluck('id');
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
        // The "Deleted volunteer" placeholder can never check in, even if marked active.
        $query->where('active', true)->where('placeholder', false);
    }

    public const DELETED_NAME = 'Deleted volunteer';

    /** The record that holds deleted volunteers' check-ins; created the first time it's needed. */
    public static function deletedPlaceholder(): self
    {
        return self::where('placeholder', true)->first()
            ?? tap((new self)->forceFill([
                'first_name' => '',
                'last_name' => self::DELETED_NAME,
                'active' => false,
                'placeholder' => true,
                'remote_login' => false,
                'approved_at' => now(),
                'comment' => 'Holds the check-ins of deleted volunteers, so their hours stay in reports. It can\'t be deleted or check in.',
            ]))->save();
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
