<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;

class ActivityLogger
{
    /** Metadata keys that may be stored. Anything else is dropped. */
    private const ALLOWED_METADATA = ['role', 'from_role', 'to_role', 'email', 'name', 'previous_owner_id', 'new_owner_id', 'size', 'kind', 'fields'];

    public static function record(Workspace $workspace, ?User $actor, string $event, ?Model $subject = null, array $metadata = []): ActivityLog
    {
        $metadata = array_intersect_key($metadata, array_flip(self::ALLOWED_METADATA));

        return ActivityLog::query()->create([
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $actor?->getKey(),
            'event' => $event,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
        ]);
    }
}
