<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'token_hash', 'paired_by', 'paired_at', 'last_seen_at', 'last_ip', 'expires_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
class Kiosk extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        $kiosk = self::where('token_hash', self::hashToken($token))->first();

        return $kiosk?->isUsable() ? $kiosk : null;
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null
            && $this->token_hash !== null
            && $this->expires_at !== null
            && $this->expires_at->isFuture();
    }

    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now(), 'token_hash' => null])->save();
    }

    public function pairedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paired_by');
    }
}
