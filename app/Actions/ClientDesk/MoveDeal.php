<?php

namespace App\Actions\ClientDesk;

use App\Models\Activity;
use App\Models\Deal;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a deal to another stage of its pipeline.
 *  - Lost needs a reason; without one the deal stays where it was.
 *  - Won and lost set closed_at, which the reports use for the period.
 *  - Moving a closed deal back to an open stage reopens it and records the
 *    outcome it had, both on the deal and on the contact's timeline.
 */
class MoveDeal
{
    public function handle(User $actor, Deal $deal, int $stageId, ?string $lostReason = null): Deal
    {
        return DB::transaction(function () use ($actor, $deal, $stageId, $lostReason) {
            $deal = Deal::query()->whereKey($deal->getKey())->lockForUpdate()->firstOrFail();
            $from = Stage::query()->findOrFail($deal->stage_id);
            $to = Stage::query()->where('pipeline_id', $from->pipeline_id)->whereKey($stageId)->first();

            if (! $to) {
                throw ValidationException::withMessages(['stage_id' => 'Choose a stage from this pipeline.']);
            }
            if ($to->is($from)) {
                return $deal;
            }

            $reason = trim((string) $lostReason);
            if ($to->kind === Stage::LOST && mb_strlen($reason) < 3) {
                throw ValidationException::withMessages(['lost_reason' => 'Say why the deal was lost (at least 3 characters).']);
            }
            if (! $from->isOpen() && ! $to->isOpen()) {
                throw ValidationException::withMessages(['stage_id' => 'Reopen the deal in an open stage before closing it another way.']);
            }

            [$type, $note] = match (true) {
                $to->kind === Stage::WON => ['won', 'Won in '.$to->label.'.'],
                $to->kind === Stage::LOST => ['lost', 'Lost: '.$reason],
                ! $from->isOpen() => ['reopened', 'Reopened in '.$to->label.'. It was '.$from->kind.' before.'],
                default => ['stage', $from->label.' → '.$to->label],
            };

            if ($to->isOpen()) {
                if (! $from->isOpen()) {
                    $deal->previous_outcome = $from->kind;
                }
                $deal->closed_at = null;
                $deal->lost_reason = null;
            } else {
                $deal->closed_at = now();
                $deal->lost_reason = $to->kind === Stage::LOST ? $reason : null;
            }
            $deal->stage_id = $to->getKey();
            $deal->save();

            Activity::query()->create([
                'workspace_id' => $deal->workspace_id,
                'contact_id' => $deal->contact_id,
                'deal_id' => $deal->getKey(),
                'actor_id' => $actor->getKey(),
                'type' => $type,
                'note' => $note,
                'occurred_at' => now(),
            ]);

            return $deal;
        });
    }
}
