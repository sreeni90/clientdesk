<?php

namespace App\Http\Controllers\ClientDesk;

use App\Actions\ClientDesk\Imports;
use App\Http\Controllers\Controller;
use App\Models\Import;
use App\Support\ClientDesk\CsvReader;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImportController extends Controller
{
    public function create(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.import', $workspace);

        return view('clientdesk.imports.create', [
            'workspace' => $workspace,
            'members' => $workspace->activeUsers(),
            'recent' => $workspace->imports()->with('actor')->latest('id')->limit(10)->get(),
            'maxRows' => CsvReader::MAX_ROWS,
        ]);
    }

    public function preview(Request $request, CurrentWorkspace $current, Imports $imports): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.import', $workspace);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.intdiv(CsvReader::MAX_BYTES, 1024), 'extensions:csv,txt'],
            'assign_to_id' => ['nullable', 'integer'],
        ], ['file.max' => 'The file is larger than 2 MB.', 'file.extensions' => 'Upload a .csv file.']);

        $import = $imports->preview($request->user(), $workspace, $request->file('file'), isset($data['assign_to_id']) ? (int) $data['assign_to_id'] : null);

        return redirect()->route('imports.show', [$workspace->slug, $import->id])->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current, Imports $imports, int $import): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.import', $workspace);
        $imports->prune();
        $import = $workspace->imports()->whereKey($import)->firstOrFail();

        return view('clientdesk.imports.show', [
            'workspace' => $workspace,
            'import' => $import,
            'members' => $workspace->activeUsers(),
            'fields' => Imports::FIELDS,
        ]);
    }

    public function mapping(Request $request, CurrentWorkspace $current, Imports $imports, int $import): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.import', $workspace);
        $import = $workspace->imports()->whereKey($import)->where('status', Import::PREVIEWED)->firstOrFail();
        $data = $request->validate([
            'mapping' => ['array'],
            'mapping.*' => ['nullable', 'string', 'max:4'],
            'assign_to_id' => ['nullable', 'integer'],
        ]);
        $imports->remap($request->user(), $workspace, $import, $data['mapping'] ?? [], isset($data['assign_to_id']) ? (int) $data['assign_to_id'] : null);

        return redirect()->route('imports.show', [$workspace->slug, $import->id])->with('status', 'Preview updated. Check it again before you confirm.')->setStatusCode(303);
    }

    public function apply(Request $request, CurrentWorkspace $current, Imports $imports, int $import): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('crm.import', $workspace);
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'skip' => ['array'],
            'skip.*' => ['integer'],
        ]);
        $import = $imports->apply($request->user(), $workspace, $import, $data['token'], $data['skip'] ?? []);
        $c = $import->result_json['counts'];

        return redirect()->route('imports.show', [$workspace->slug, $import->id])
            ->with('status', "Import finished: {$c['inserted']} added, {$c['skipped']} skipped, {$c['rejected']} rejected.")->setStatusCode(303);
    }
}
