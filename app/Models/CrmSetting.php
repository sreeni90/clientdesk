<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ClientDesk options for one workspace. Until a manager saves them, everything is off. */
class CrmSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['portal_enabled' => 'boolean', 'portal_enabled_at' => 'datetime'];
    }

    public static function for(Workspace $workspace): self
    {
        return static::query()->firstOrNew(['workspace_id' => $workspace->getKey()], ['portal_enabled' => false]);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
