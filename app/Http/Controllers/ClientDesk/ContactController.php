<?php

namespace App\Http\Controllers\ClientDesk;

use App\Actions\ClientDesk\ChangeLeadState;
use App\Actions\ClientDesk\DeleteContact;
use App\Actions\ClientDesk\QualifyContact;
use App\Actions\ClientDesk\SaveContact;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\Deal;
use App\Support\ActivityLogger;
use App\Support\ClientDesk\MailSync;
use App\Support\ClientDesk\Money;
use App\Support\ClientDesk\Pipelines;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    use FindsRecords;

    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        MailSync::afterResponseIfStale($workspace);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(Contact::STATES)],
            'owner' => ['nullable', 'integer'],
        ]);
        $team = $request->user()->can('crm.team', $workspace);

        $contacts = Contact::query()->visibleTo($request->user(), $workspace)
            ->with(['company', 'owner'])
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('normalized_email', 'like', mb_strtolower($like)));
            })
            ->when($filters['state'] ?? null, fn ($q, $state) => $q->where('lead_state', $state))
            ->when($team && ($filters['owner'] ?? null), fn ($q) => $q->where('owner_id', (int) $filters['owner']))
            ->orderBy('name')->orderBy('id')
            ->paginate(25)->withQueryString();

        return view('clientdesk.contacts.index', [
            'workspace' => $workspace,
            'contacts' => $contacts,
            'filters' => $filters,
            'team' => $team,
            'members' => $team ? $workspace->activeUsers() : collect(),
        ]);
    }

    public function create(Request $request, CurrentWorkspace $current): View
    {
        $this->authorize('crm.use', $current->workspace);

        return $this->form($request, $current, new Contact(['owner_id' => $request->user()->getKey()]));
    }

    public function store(Request $request, CurrentWorkspace $current, SaveContact $save): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        $contact = $save->handle($request->user(), $workspace, $this->validated($request));

        return redirect()->route('contacts.show', [$workspace->slug, $contact->id])->with('status', 'Contact added.')->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current, int $contact): View
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact);
        $user = $request->user();

        $deals = Deal::query()->visibleTo($user, $workspace)->where('contact_id', $contact->id)->with(['stage', 'owner'])->orderByDesc('id')->get();
        // Only entries about this contact or about deals the viewer may open.
        $activities = $contact->activities()
            ->where(fn ($q) => $q->whereNull('deal_id')->orWhereIn('deal_id', $deals->pluck('id')))
            ->with('actor')->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get();
        $reminders = $contact->reminders()->whereNull('completed_at')
            ->when(! $user->can('crm.team', $workspace), fn ($q) => $q->where('owner_id', $user->id))
            ->with('owner')->orderBy('due_at')->get();

        return view('clientdesk.contacts.show', [
            'workspace' => $workspace,
            'contact' => $contact->load(['company', 'owner']),
            'deals' => $deals,
            'activities' => $activities,
            'reminders' => $reminders,
            'pipeline' => Pipelines::for($workspace),
            'team' => $user->can('crm.team', $workspace),
            'members' => $user->can('crm.team', $workspace) ? $workspace->activeUsers() : collect(),
            'transitions' => ChangeLeadState::ALLOWED[$contact->lead_state] ?? [],
            'loggable' => Activity::LOGGABLE,
            'portalEnabled' => (bool) CrmSetting::for($workspace)->portal_enabled,
            'portalAccess' => $contact->portalAccess,
            'mailSyncOn' => (bool) $workspace->mailAccount?->enabled && MailSync::available(),
        ]);
    }

    public function edit(Request $request, CurrentWorkspace $current, int $contact): View
    {
        return $this->form($request, $current, $this->contact($request, $current->workspace, $contact, 'update'));
    }

    public function update(Request $request, CurrentWorkspace $current, SaveContact $save, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $save->handle($request->user(), $workspace, $this->validated($request), $contact);

        return redirect()->route('contacts.show', [$workspace->slug, $contact->id])->with('status', 'Contact saved.')->setStatusCode(303);
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteContact $delete, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'delete');
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Tick the box to confirm permanent removal.']);
        $delete->handle($request->user(), $contact);

        return redirect()->route('contacts.index', $workspace->slug)->with('status', 'Contact and its deals, notes and follow-ups removed.')->setStatusCode(303);
    }

    public function state(Request $request, CurrentWorkspace $current, ChangeLeadState $change, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $data = $request->validate(['state' => ['required', Rule::in([Contact::CONTACTED, Contact::DISQUALIFIED])]]);
        $change->handle($request->user(), $contact, $data['state']);

        return redirect()->route('contacts.show', [$workspace->slug, $contact->id])->with('status', 'Lead status updated.')->setStatusCode(303);
    }

    public function qualify(Request $request, CurrentWorkspace $current, QualifyContact $qualify, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $input = $request->validate(['deal_title' => ['nullable', 'string', 'max:160'], 'deal_amount' => ['nullable', 'string', 'max:30']]);
        $currency = Pipelines::for($workspace)->currency;
        try {
            $data = ['title' => $input['deal_title'] ?? null, 'amount_minor' => Money::parse((string) ($input['deal_amount'] ?? ''), $currency)];
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['deal_amount' => $e->getMessage()]);
        }

        [$deal, $created] = $qualify->handle($request->user(), $contact, $data);
        $target = $request->user()->can('view', $deal)
            ? route('deals.show', [$workspace->slug, $deal->id])
            : route('contacts.show', [$workspace->slug, $contact->id]);

        return redirect($target)->with('status', $created ? 'Lead qualified and deal opened.' : 'This lead was already qualified. Here is its deal.')->setStatusCode(303);
    }

    /** Owner only. Spreadsheet-safe CSV; import files are never part of it. */
    public function export(Request $request, CurrentWorkspace $current): StreamedResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.export', $workspace);
        ActivityLogger::record($workspace, $request->user(), 'contacts.exported');

        $rows = $workspace->contacts()->with(['company', 'owner'])->orderBy('id')->lazy()->map(fn (Contact $c) => [
            $c->id, $c->name, $c->email, $c->company?->name, $c->phone, $c->owner?->name, $c->lead_state, $c->notes, $c->created_at?->utc()->toIso8601String(),
        ]);

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(['id', 'name', 'email', 'company', 'phone', 'owner', 'lead_status', 'notes', 'created_utc'], $rows));
        }, $workspace->slug.'-contacts-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    private function form(Request $request, CurrentWorkspace $current, Contact $contact): View
    {
        $workspace = $current->workspace;
        $team = $request->user()->can('crm.team', $workspace);
        $companies = $workspace->companies()->orderBy('name')->get()->filter(fn (Company $c) => $team || $request->user()->can('view', $c));

        return view('clientdesk.contacts.form', [
            'workspace' => $workspace,
            'contact' => $contact,
            'companies' => $companies,
            'team' => $team,
            'members' => $team ? $workspace->activeUsers() : collect(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'max:254', 'email:rfc'],
            'phone' => ['nullable', 'string', 'max:40'],
            'company_id' => ['nullable', 'integer'],
            'new_company' => ['nullable', 'string', 'max:160'],
            'owner_id' => ['sometimes', 'nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
