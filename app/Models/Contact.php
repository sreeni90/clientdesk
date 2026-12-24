<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// workspace_id, normalized_email and lead_state change only through the actions.
#[Fillable(['name', 'email', 'phone', 'company_id', 'owner_id', 'notes', 'email_sync'])]
class Contact extends Model
{
    public const NEW = 'new';

    public const CONTACTED = 'contacted';

    public const QUALIFIED = 'qualified';

    public const DISQUALIFIED = 'disqualified';

    public const STATES = [self::NEW, self::CONTACTED, self::QUALIFIED, self::DISQUALIFIED];

    /**
     * The one email form used for duplicate checks, in forms and imports
     * alike: surrounding spaces removed and the whole address lowercased.
     */
    public static function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email), 'UTF-8');
    }

    protected function casts(): array
    {
        return ['email_sync' => 'boolean'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function portalAccess(): HasOne
    {
        return $this->hasOne(PortalAccess::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** Contacts the user may open: all of them for a manager, their own otherwise. */
    public function scopeVisibleTo(Builder $query, User $user, Workspace $workspace): Builder
    {
        $query->where('workspace_id', $workspace->getKey());

        if (! $workspace->roleOf($user)?->atLeast(Role::Manager)) {
            $query->where('owner_id', $user->getKey());
        }

        return $query;
    }

    public function stateLabel(): string
    {
        return ucfirst($this->lead_state);
    }
}
