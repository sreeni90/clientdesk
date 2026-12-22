<?php

namespace App\Http\Controllers\ClientDesk;

use App\Http\Controllers\Controller;
use App\Support\ClientDesk\Pipelines;
use App\Support\ClientDesk\Totals;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Open value (still open now), won value and losses (closed in the period).
 * Periods are whole days in the workspace time zone. Sales members see their
 * own figures; managers see the team or one person.
 */
class ReportController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        $user = $request->user();
        $team = $user->can('crm.team', $workspace);
        $tz = $workspace->timezone ?: 'UTC';

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'owner' => ['nullable', 'integer'],
        ]);
        $now = CarbonImmutable::now($tz);
        $from = isset($data['from']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $tz) : $now->startOfMonth();
        $to = isset($data['to']) ? CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $tz) : $now->startOfDay();
        $ownerId = $team ? (($data['owner'] ?? null) ?: null) : $user->id;

        return view('clientdesk.reports', [
            'workspace' => $workspace,
            'pipeline' => Pipelines::for($workspace),
            'totals' => Totals::for($workspace, $ownerId, $from, $to->addDay()),
            'from' => $from,
            'to' => $to,
            'owner' => $ownerId,
            'team' => $team,
            'members' => $team ? $workspace->activeUsers() : collect(),
            'canExport' => $user->can('crm.export', $workspace),
        ]);
    }
}
