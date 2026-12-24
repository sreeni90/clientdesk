<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A contact's permission to use the customer portal. One row per contact:
 * granting again reuses it and raises the version, so links and sessions
 * from an earlier grant stop working. Rows change only through PortalAccounts.
 */
class PortalAccess extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'granted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function links(): HasMany
    {
        return $this->hasMany(PortalLink::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }

    public function revokedLabel(): string
    {
        return match ($this->revoked_reason) {
            'customer' => 'The customer closed their access',
            'email_changed' => 'Removed when the email address changed',
            default => 'Removed by the team',
        };
    }
}
