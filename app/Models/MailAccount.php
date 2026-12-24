<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one mailbox a workspace copies emails from. The password is encrypted
 * with the application key and never shown again after it is saved.
 */
class MailAccount extends Model
{
    public const SECURITY = ['ssl', 'starttls', 'none'];

    protected $guarded = ['id', 'workspace_id'];

    protected $hidden = ['password_encrypted'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'password_encrypted' => 'encrypted',
            'port' => 'integer',
            'retention_days' => 'integer',
            'uidvalidity' => 'integer',
            'last_uid' => 'integer',
            'matched_count' => 'integer',
            'lease_until' => 'datetime',
            'last_synced_at' => 'datetime',
            'last_attempt_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function securityLabel(): string
    {
        return match ($this->security) {
            'ssl' => 'SSL/TLS',
            'starttls' => 'STARTTLS',
            default => 'None',
        };
    }
}
