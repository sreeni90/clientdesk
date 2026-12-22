<?php

namespace App\Http\Controllers\ClientDesk;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompanyController extends Controller
{
    use FindsRecords;

    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        $user = $request->user();
        $team = $user->can('crm.team', $workspace);

        $companies = $workspace->companies()->with('owner')
            ->withCount(['contacts' => fn ($q) => $team ? $q : $q->where('owner_id', $user->id)])
            ->when(! $team, fn ($q) => $q->where(fn ($q) => $q->where('owner_id', $user->id)
                ->orWhereHas('contacts', fn ($c) => $c->where('owner_id', $user->id))))
            ->orderBy('name')->orderBy('id')->paginate(25);

        return view('clientdesk.companies.index', ['workspace' => $workspace, 'companies' => $companies]);
    }

    public function store(Request $request, CurrentWorkspace $current): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        $data = $this->validated($request);

        $company = new Company($data + ['owner_id' => $request->user()->id]);
        $company->workspace_id = $workspace->id;
        $company->save();

        return redirect()->route('companies.index', $workspace->slug)->with('status', 'Company added.')->setStatusCode(303);
    }

    public function edit(Request $request, CurrentWorkspace $current, int $company): View
    {
        $workspace = $current->workspace;

        return view('clientdesk.companies.edit', ['workspace' => $workspace, 'company' => $this->company($request, $workspace, $company, 'update')]);
    }

    public function update(Request $request, CurrentWorkspace $current, int $company): RedirectResponse
    {
        $workspace = $current->workspace;
        $company = $this->company($request, $workspace, $company, 'update');
        $company->fill($this->validated($request))->save();

        return redirect()->route('companies.index', $workspace->slug)->with('status', 'Company saved.')->setStatusCode(303);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'website' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ]);
        $data['name'] = trim($data['name']);
        $data['website'] = trim((string) ($data['website'] ?? '')) ?: null;

        return $data;
    }
}
