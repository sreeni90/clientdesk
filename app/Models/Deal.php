<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// stage_id, closed_at, lost_reason, previous_outcome and conversion_key
// change only through the deal actions.
#[Fillable(['title', 'amount_minor', 'owner_id'])]
class Deal extends Model
{
    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'amount_minor' => 'integer'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** Deals the user may open: all of them for a manager, their own otherwise. */
    public function scopeVisibleTo(Builder $query, User $user, Workspace $workspace): Builder
    {
        $query->where('deals.workspace_id', $workspace->getKey());

        if (! $workspace->roleOf($user)?->atLeast(Role::Manager)) {
            $query->where('deals.owner_id', $user->getKey());
        }

        return $query;
    }

    public function outcome(): string
    {
        return $this->stage->kind;
    }
}
