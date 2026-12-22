<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An outbox row for one email. Message bodies are never stored: the mail is
 * rebuilt from the current state of its subject when it is sent.
 */
class Delivery extends Model
{
    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'next_try_at' => 'datetime',
            'lease_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function isOutstanding(): bool
    {
        return in_array($this->state, [self::PENDING, self::SENDING, self::FAILED], true);
    }
}
