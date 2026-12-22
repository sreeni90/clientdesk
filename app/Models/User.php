<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// is_operator, email_verified_at and current_workspace_id are never mass assignable.
#[Fillable(['name', 'email', 'password', 'timezone', 'theme'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const THEMES = ['system', 'light', 'dark'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_operator' => 'boolean',
        ];
    }

    public static function normalizeEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => self::normalizeEmail($value));
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** Workspaces where this user currently has an active membership. */
    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'memberships')
            ->wherePivotNotNull('active_at')
            ->wherePivotNull('revoked_at')
            ->withPivot(['role', 'active_at', 'revoked_at'])
            ->orderBy('workspaces.name');
    }

    public function activeMembershipFor(Workspace|int $workspace): ?Membership
    {
        $id = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;

        return Membership::query()
            ->where('workspace_id', $id)
            ->where('user_id', $this->getKey())
            ->active()
            ->first();
    }
}
