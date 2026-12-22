<?php

namespace App\Http\Controllers\ClientDesk;

use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Models\Stage;
use App\Support\ClientDesk\Money;
use App\Support\ClientDesk\Pipelines;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PipelineController extends Controller
{
    /** The board: open deals by stage, own deals for a sales member, the team for a manager. */
    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        $user = $request->user();
        $team = $user->can('crm.team', $workspace);
        $owner = $team ? $request->integer('owner') ?: null : null;
        $pipeline = Pipelines::for($workspace);
        $stages = $pipeline->openStages()->get();

        $deals = Deal::query()->visibleTo($user, $workspace)
            ->whereIn('stage_id', $stages->pluck('id'))
            ->when($owner, fn ($q) => $q->where('owner_id', $owner))
            ->with(['contact', 'owner'])->orderByDesc('amount_minor')->orderBy('id')
            ->limit(500)->get()->groupBy('stage_id');

        return view('clientdesk.pipeline.index', [
            'workspace' => $workspace,
            'pipeline' => $pipeline,
            'stages' => $stages,
            'deals' => $deals,
            'team' => $team,
            'owner' => $owner,
            'members' => $team ? $workspace->activeUsers() : collect(),
            'canConfigure' => $user->can('crm.pipeline', $workspace),
        ]);
    }

    public function settings(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $pipeline = Pipelines::for($workspace);

        return view('clientdesk.pipeline.settings', [
            'workspace' => $workspace,
            'pipeline' => $pipeline,
            'stages' => $pipeline->stages()->withCount('deals')->get(),
            'currencies' => array_keys(Money::CURRENCIES),
            'currencyLocked' => $workspace->deals()->where('amount_minor', '>', 0)->exists(),
        ]);
    }

    public function update(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $pipeline = Pipelines::for($workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'currency' => ['required', Rule::in(array_keys(Money::CURRENCIES))],
        ]);

        if ($data['currency'] !== $pipeline->currency && $workspace->deals()->where('amount_minor', '>', 0)->exists()) {
            throw ValidationException::withMessages(['currency' => 'The currency cannot change once a deal has an amount. Totals must stay in one currency.']);
        }
        $pipeline->fill($data)->save();

        return $this->back($workspace, 'Pipeline saved.');
    }

    public function storeStage(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $pipeline = Pipelines::for($workspace);
        $data = $request->validate(['label' => ['required', 'string', 'max:60']]);

        if ($pipeline->openStages()->count() >= 12) {
            throw ValidationException::withMessages(['label' => 'A pipeline can have up to 12 open stages.']);
        }
        $position = (int) $pipeline->openStages()->max('position') + 1;
        Pipelines::addStage($pipeline, trim($data['label']), Stage::OPEN, $position);

        return $this->back($workspace, 'Stage added.');
    }

    public function updateStage(Request $request, CurrentWorkspace $current, int $stage): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $stage = $this->stage($workspace, $stage);
        $data = $request->validate(['label' => ['required', 'string', 'max:60']]);
        $stage->label = trim($data['label']);
        $stage->save();

        return $this->back($workspace, 'Stage renamed.');
    }

    public function moveStage(Request $request, CurrentWorkspace $current, int $stage): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $stage = $this->stage($workspace, $stage);
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        abort_unless($stage->isOpen(), 404);

        DB::transaction(function () use ($stage, $data) {
            $open = Stage::query()->where('pipeline_id', $stage->pipeline_id)->where('kind', Stage::OPEN)
                ->orderBy('position')->orderBy('id')->lockForUpdate()->get()->values();
            $index = $open->search(fn ($s) => $s->is($stage));
            $swap = $data['direction'] === 'up' ? $index - 1 : $index + 1;
            if ($swap < 0 || $swap >= $open->count()) {
                return;
            }
            $order = $open->all();
            [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
            foreach ($order as $position => $s) {
                $s->position = $position;
                $s->save();
            }
        });

        return $this->back($workspace, 'Stage moved.');
    }

    public function destroyStage(Request $request, CurrentWorkspace $current, int $stage): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.pipeline', $workspace);
        $stage = $this->stage($workspace, $stage);

        if (! $stage->isOpen()) {
            throw ValidationException::withMessages(['stage' => 'The won and lost outcomes are always kept.']);
        }
        if ($stage->deals()->exists()) {
            throw ValidationException::withMessages(['stage' => 'Move the deals out of "'.$stage->label.'" before removing it.']);
        }
        if (Stage::query()->where('pipeline_id', $stage->pipeline_id)->where('kind', Stage::OPEN)->count() <= 1) {
            throw ValidationException::withMessages(['stage' => 'Keep at least one open stage.']);
        }
        $stage->delete();

        return $this->back($workspace, 'Stage removed.');
    }

    private function stage($workspace, int $id): Stage
    {
        return Stage::query()->where('pipeline_id', Pipelines::for($workspace)->id)->whereKey($id)->firstOrFail();
    }

    private function back($workspace, string $status): RedirectResponse
    {
        return redirect()->route('pipeline.settings', $workspace->slug)->with('status', $status)->setStatusCode(303);
    }
}
