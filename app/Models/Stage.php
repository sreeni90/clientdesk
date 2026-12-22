<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// kind and outcome are fixed when a stage is created.
#[Fillable(['label', 'position'])]
class Stage extends Model
{
    public const OPEN = 'open';

    public const WON = 'won';

    public const LOST = 'lost';

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function isOpen(): bool
    {
        return $this->kind === self::OPEN;
    }
}
