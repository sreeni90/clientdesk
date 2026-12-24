<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated entry on a contact's timeline. Rows are written by the actions only. */
class Activity extends Model
{
    public const LOGGABLE = ['note', 'call', 'email', 'meeting'];

    /** Entries the customer can see in the portal. */
    public const SHAREABLE = ['update', 'customer_message'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'shared_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function syncedEmail(): BelongsTo
    {
        return $this->belongsTo(SyncedEmail::class);
    }

    public function isShared(): bool
    {
        return $this->shared_at !== null;
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** Who wrote the entry, for the timeline. */
    public function actorLabel(): string
    {
        return match (true) {
            $this->type === 'customer_message' => ($this->contact?->name ?? 'The customer').' (customer)',
            $this->actor_id === null && $this->synced_email_id !== null => 'Email sync',
            $this->actor_id === null && $this->type === 'portal' => 'Customer portal',
            default => $this->actor?->name ?? 'Former member',
        };
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'state' => 'Lead status',
            'qualified' => 'Qualified',
            'stage' => 'Stage change',
            'won' => 'Won',
            'lost' => 'Lost',
            'reopened' => 'Reopened',
            'follow_up' => 'Follow-up done',
            'update' => 'Update for the customer',
            'customer_message' => 'Message from the customer',
            'portal' => 'Customer portal',
            default => ucfirst($this->type),
        };
    }
}
