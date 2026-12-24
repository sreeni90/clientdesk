<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time portal sign-in link. Only a hash of the token is used for lookups. */
class PortalLink extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_encrypted', 'token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'token_encrypted' => 'encrypted',
            'access_version' => 'integer',
        ];
    }

    public function access(): BelongsTo
    {
        return $this->belongsTo(PortalAccess::class, 'portal_access_id');
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
