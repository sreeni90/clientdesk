<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated entry on a contact's timeline. Rows are written by the actions only. */
class Activity extends Model
{
    public const LOGGABLE = ['note', 'call', 'email', 'meeting'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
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
            default => ucfirst($this->type),
        };
    }
}
