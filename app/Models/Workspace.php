<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

// owner_user_id is changed only by the ownership transfer action.
#[Fillable(['name', 'slug', 'locale', 'timezone'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory;

    /** Slugs that would collide with application paths. */
    public const RESERVED_SLUGS = [
        'admin', 'api', 'app', 'assets', 'build', 'dashboard', 'email', 'forgot-password', 'install',
        'invitations', 'livewire', 'login', 'logout', 'operator', 'portal', 'profile', 'register',
        'reset-password', 'settings', 'storage', 'up', 'user', 'w', 'workspaces', 'confirm-password',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    public function imports(): HasMany
    {
        return $this->hasMany(Import::class);
    }

    public function crmSetting(): HasOne
    {
        return $this->hasOne(CrmSetting::class);
    }

    public function mailAccount(): HasOne
    {
        return $this->hasOne(MailAccount::class);
    }

    public function pipeline(): HasOne
    {
        return $this->hasOne(Pipeline::class);
    }

    /** Users with an active membership, for owner pickers. Ordered by name. */
    public function activeUsers()
    {
        return User::query()
            ->whereIn('id', $this->memberships()->active()->select('user_id'))
            ->orderBy('name')
            ->get();
    }

    public function hasActiveMember(int|string|null $userId): bool
    {
        return $userId !== null && $userId !== '' && $this->memberships()->active()->where('user_id', (int) $userId)->exists();
    }

    public function isOwner(User $user): bool
    {
        return (int) $this->owner_user_id === (int) $user->getKey();
    }

    /** The effective role, or null without an active membership. */
    public function roleOf(User $user): ?Role
    {
        $membership = $user->activeMembershipFor($this);

        if (! $membership) {
            return null;
        }

        return $this->isOwner($user) ? Role::Owner : Role::from($membership->role);
    }

    public static function normalizeSlug(string $value): string
    {
        return Str::slug(Str::limit($value, 60, ''));
    }

    public static function uniqueSlugFrom(string $name): string
    {
        $base = self::normalizeSlug($name) ?: 'workspace';
        if (in_array($base, self::RESERVED_SLUGS, true)) {
            $base .= '-team';
        }

        $slug = $base;
        $i = 2;
        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
