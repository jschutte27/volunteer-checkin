<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * An admin login. Volunteers are a separate model.
 *
 * Admins are rows with is_admin = true, managed under Settings -> Admins.
 * Emails in ADMIN_EMAILS are "owner" admins: always allowed (so the app can
 * be bootstrapped and nobody can lock everyone out) and not removable in the UI.
 */
#[Fillable(['name', 'email', 'is_admin', 'notify_signups', 'added_by', 'google_id', 'avatar_url', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'notify_signups' => 'boolean',
            'preferences' => 'array',
        ];
    }

    /** Rows per page this admin last picked for a table (keyed by the table's page or widget class). */
    public function tableRowsPerPage(string $table): int|string|null
    {
        return $this->preferences['table_rows'][$table] ?? null;
    }

    public function setTableRowsPerPage(string $table, int|string|null $rows): void
    {
        $preferences = $this->preferences ?? [];
        $preferences['table_rows'][$table] = $rows;
        // forceFill + saveQuietly: only this column, and no "last login" style side effects.
        $this->forceFill(['preferences' => $preferences])->saveQuietly();
    }

    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::set(fn (?string $value) => $value === null ? null : strtolower(trim($value)));
    }

    /** Listed in ADMIN_EMAILS (config). */
    public static function isOwnerEmail(?string $email): bool
    {
        return $email !== null
            && in_array(strtolower(trim($email)), config('checkin.admin_emails'), true);
    }

    /** May this email sign in to the admin panel? */
    public static function isAllowedAdminEmail(?string $email): bool
    {
        if ($email === null || trim($email) === '') {
            return false;
        }

        return self::isOwnerEmail($email)
            || self::query()->admins()->whereRaw('lower(email) = ?', [strtolower(trim($email))])->exists();
    }

    public function isOwner(): bool
    {
        return self::isOwnerEmail($this->email);
    }

    public function isAdmin(): bool
    {
        return $this->is_admin || $this->isOwner();
    }

    public function scopeAdmins(Builder $query): void
    {
        $query->where('is_admin', true);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'added_by');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_url;
    }
}
