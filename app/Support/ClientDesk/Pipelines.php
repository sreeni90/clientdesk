<?php

namespace App\Support\ClientDesk;

use App\Models\Pipeline;
use App\Models\Stage;
use App\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Every workspace has one pipeline, created with sensible stages the first
 * time anything needs it. Managers rename and reorder the open stages; the
 * won and lost outcomes always exist exactly once.
 */
class Pipelines
{
    public const DEFAULT_OPEN_STAGES = ['Qualified', 'Proposal sent', 'Negotiation'];

    public static function for(Workspace $workspace): Pipeline
    {
        $existing = Pipeline::query()->where('workspace_id', $workspace->getKey())->first();
        if ($existing) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($workspace) {
                $pipeline = new Pipeline(['name' => 'Sales', 'currency' => self::defaultCurrency()]);
                $pipeline->workspace_id = $workspace->getKey();
                $pipeline->save();

                foreach (self::DEFAULT_OPEN_STAGES as $i => $label) {
                    self::addStage($pipeline, $label, Stage::OPEN, $i);
                }
                self::addStage($pipeline, 'Won', Stage::WON, 100);
                self::addStage($pipeline, 'Lost', Stage::LOST, 101);

                return $pipeline;
            });
        } catch (UniqueConstraintViolationException) {
            // Two first requests raced; the other one created it.
            return Pipeline::query()->where('workspace_id', $workspace->getKey())->firstOrFail();
        }
    }

    public static function addStage(Pipeline $pipeline, string $label, string $kind, int $position): Stage
    {
        $stage = new Stage(['label' => $label, 'position' => $position]);
        $stage->workspace_id = $pipeline->workspace_id;
        $stage->pipeline_id = $pipeline->getKey();
        $stage->kind = $kind;
        $stage->outcome = $kind === Stage::OPEN ? null : $kind;
        $stage->save();

        return $stage;
    }

    public static function defaultCurrency(): string
    {
        $currency = strtoupper((string) config('clientdesk.currency', 'USD'));

        return array_key_exists($currency, Money::CURRENCIES) ? $currency : 'USD';
    }
}
