<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A CSV import: one previewed file, applied at most once. Written by the import actions only. */
class Import extends Model
{
    public const PREVIEWED = 'previewed';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const EXPIRED = 'expired';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mapping_json' => 'array',
            'preview_json' => 'array',
            'result_json' => 'array',
            'expires_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function assignTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assign_to_id');
    }

    public function isExpired(): bool
    {
        return $this->status === self::PREVIEWED && $this->expires_at->isPast();
    }

    /** The token a confirmation must carry: the file digest and the exact mapping it was previewed with. */
    public function previewToken(): string
    {
        // MySQL returns JSON object keys in its own order, so sort them first.
        $mapping = $this->mapping_json;
        ksort($mapping);

        return hash('sha256', $this->source_digest.'|'.json_encode($mapping).'|'.$this->assign_to_id);
    }
}
