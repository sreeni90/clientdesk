<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A follow-up. Rows are written by the actions only. */
class Reminder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function scopeVisibleTo(Builder $query, User $user, Workspace $workspace): Builder
    {
        $query->where('reminders.workspace_id', $workspace->getKey());

        if (! $workspace->roleOf($user)?->atLeast(Role::Manager)) {
            $query->where('reminders.owner_id', $user->getKey());
        }

        return $query;
    }

    /** The owner's time zone, which decides what "today" means for this follow-up. */
    public function timezone(): string
    {
        return $this->owner?->timezone ?: 'UTC';
    }
}
