<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    // Memberships are only written by actions; nothing is mass assignable from requests.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotNull('active_at')->whereNull('revoked_at');
    }

    public function isActive(): bool
    {
        return $this->active_at !== null && $this->revoked_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
