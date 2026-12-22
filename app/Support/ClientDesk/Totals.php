<?php

namespace App\Support\ClientDesk;

use App\Models\Deal;
use App\Models\Stage;
use App\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Pipeline totals. Open value is what is still open right now. Won and lost
 * count deals closed inside the period. The three never overlap, so a deal
 * moving from open to won leaves the open total and joins the won total.
 */
class Totals
{
    /**
     * @return array{open_minor: int, open_count: int, won_minor: int, won_count: int, lost_minor: int, lost_count: int}
     */
    public static function for(Workspace $workspace, ?int $ownerId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = fn () => Deal::query()
            ->join('stages', 'stages.id', '=', 'deals.stage_id')
            ->where('deals.workspace_id', $workspace->getKey())
            ->when($ownerId, fn ($q) => $q->where('deals.owner_id', $ownerId));

        $open = $base()->where('stages.kind', Stage::OPEN);
        $closed = fn (string $kind) => $base()->where('stages.kind', $kind)
            ->where('deals.closed_at', '>=', $from->utc())
            ->where('deals.closed_at', '<', $to->utc());

        return [
            'open_minor' => (int) $open->clone()->sum('deals.amount_minor'),
            'open_count' => $open->clone()->count(),
            'won_minor' => (int) $closed(Stage::WON)->sum('deals.amount_minor'),
            'won_count' => $closed(Stage::WON)->count(),
            'lost_minor' => (int) $closed(Stage::LOST)->sum('deals.amount_minor'),
            'lost_count' => $closed(Stage::LOST)->count(),
        ];
    }
}
