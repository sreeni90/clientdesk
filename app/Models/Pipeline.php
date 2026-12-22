<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'currency'])]
class Pipeline extends Model
{
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class)->orderBy('position')->orderBy('id');
    }

    public function openStages(): HasMany
    {
        return $this->stages()->where('kind', Stage::OPEN);
    }

    public function wonStage(): Stage
    {
        return $this->stages()->where('kind', Stage::WON)->firstOrFail();
    }

    public function lostStage(): Stage
    {
        return $this->stages()->where('kind', Stage::LOST)->firstOrFail();
    }
}
