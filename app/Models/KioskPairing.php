<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A QR pairing request. The QR code carries only the UUID. The kiosk token is
 * handed out only to the browser session that created the request, so scanning
 * or photographing the QR code doesn't let anyone else claim the kiosk.
 */
#[Fillable(['code', 'secret_hash', 'requested_ip', 'requested_user_agent', 'kiosk_id', 'approved_by', 'approved_at', 'claimed_at', 'expires_at'])]
class KioskPairing extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'claimed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function kiosk(): BelongsTo
    {
        return $this->belongsTo(Kiosk::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isPending(): bool
    {
        return $this->approved_at === null && ! $this->isExpired();
    }
}
