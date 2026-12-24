<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One email copied into the timeline, kept so the same message is never copied twice. */
class SyncedEmail extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'text_removed_at' => 'datetime'];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }
}
