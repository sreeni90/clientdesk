<?php

namespace App\Http\Controllers\ClientDesk;

use App\Actions\ClientDesk\MoveDeal;
use App\Actions\ClientDesk\SaveDeal;
use App\Http\Controllers\Controller;
use App\Models\Deal;
use App\Support\ActivityLogger;
use App\Support\ClientDesk\Money;
use App\Support\ClientDesk\Pipelines;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DealController extends Controller
{
    use FindsRecords;

    public function create(Request $request, CurrentWorkspace $current): View|RedirectResponse
    {
        $workspace = $current->workspace;
        if (! $request->filled('contact')) {
            $this->authorize('crm.use', $workspace);

            return redirect()->route('contacts.index', $workspace->slug)->with('status', 'Open a contact, then choose Add a deal.');
        }
        $contact = $this->contact($request, $workspace, $request->integer('contact'));

        return $this->form($request, $current, new Deal(['owner_id' => $contact->owner_id ?? $request->user()->id]), $contact);
    }

    public function store(Request $request, CurrentWorkspace $current, SaveDeal $save): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $request->integer('contact_id'), 'update');
        $deal = $save->handle($request->user(), $workspace, $this->validated($request, $workspace), contact: $contact);

        return redirect()->route('deals.show', [$workspace->slug, $deal->id])->with('status', 'Deal added.')->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current, int $deal): View
    {
        $workspace = $current->workspace;
        $deal = $this->deal($request, $workspace, $deal);
        $pipeline = Pipelines::for($workspace);

        return view('clientdesk.deals.show', [
            'workspace' => $workspace,
            'deal' => $deal->load(['stage', 'owner', 'contact']),
            'pipeline' => $pipeline,
            'stages' => $pipeline->stages()->get(),
            'canOpenContact' => $request->user()->can('view', $deal->contact),
            'activities' => $deal->activities()->with('actor')->orderByDesc('occurred_at')->orderByDesc('id')->limit(50)->get(),
            'team' => $request->user()->can('crm.team', $workspace),
            'members' => $request->user()->can('crm.team', $workspace) ? $workspace->activeUsers() : collect(),
        ]);
    }

    public function edit(Request $request, CurrentWorkspace $current, int $deal): View
    {
        $deal = $this->deal($request, $current->workspace, $deal, 'update');

        return $this->form($request, $current, $deal, $deal->contact);
    }

    public function update(Request $request, CurrentWorkspace $current, SaveDeal $save, int $deal): RedirectResponse
    {
        $workspace = $current->workspace;
        $deal = $this->deal($request, $workspace, $deal, 'update');
        $save->handle($request->user(), $workspace, $this->validated($request, $workspace), $deal);

        return redirect()->route('deals.show', [$workspace->slug, $deal->id])->with('status', 'Deal saved.')->setStatusCode(303);
    }

    public function stage(Request $request, CurrentWorkspace $current, MoveDeal $move, int $deal): RedirectResponse
    {
        $workspace = $current->workspace;
        $deal = $this->deal($request, $workspace, $deal, 'update');
        $data = $request->validate([
            'stage_id' => ['required', 'integer'],
            'lost_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $deal = $move->handle($request->user(), $deal, (int) $data['stage_id'], $data['lost_reason'] ?? null);

        return redirect()->route('deals.show', [$workspace->slug, $deal->id])->with('status', 'Deal moved to '.$deal->stage->label.'.')->setStatusCode(303);
    }

    /** Owner only. Spreadsheet-safe CSV of every deal. */
    public function export(Request $request, CurrentWorkspace $current): StreamedResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.export', $workspace);
        ActivityLogger::record($workspace, $request->user(), 'deals.exported');
        $currency = Pipelines::for($workspace)->currency;

        $rows = $workspace->deals()->with(['contact', 'stage', 'owner'])->orderBy('id')->lazy()->map(fn (Deal $d) => [
            $d->id, $d->title, $d->contact?->name, $d->contact?->email, $d->stage?->label, $d->stage?->kind,
            Money::input($d->amount_minor, $currency), $currency, $d->owner?->name,
            $d->closed_at?->utc()->toIso8601String(), $d->lost_reason, $d->created_at?->utc()->toIso8601String(),
        ]);

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(['id', 'title', 'contact', 'contact_email', 'stage', 'outcome', 'amount', 'currency', 'owner', 'closed_utc', 'lost_reason', 'created_utc'], $rows));
        }, $workspace->slug.'-deals-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private function form(Request $request, CurrentWorkspace $current, Deal $deal, $contact): View
    {
        $workspace = $current->workspace;
        $team = $request->user()->can('crm.team', $workspace);

        return view('clientdesk.deals.form', [
            'workspace' => $workspace,
            'deal' => $deal,
            'contact' => $contact,
            'pipeline' => Pipelines::for($workspace),
            'team' => $team,
            'members' => $team ? $workspace->activeUsers() : collect(),
        ]);
    }

    private function validated(Request $request, $workspace): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['nullable', 'string', 'max:30'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        try {
            $data['amount_minor'] = Money::parse((string) ($data['amount'] ?? ''), Pipelines::for($workspace)->currency);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
        unset($data['amount']);

        return $data;
    }
}
