<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\CreateWorkspace;
use App\Actions\Workspaces\DeleteWorkspace;
use App\Http\Requests\WorkspaceRequest;
use App\Models\Delivery;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Scheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorize('create', Workspace::class);

        return view('workspaces.create', ['timezone' => $request->user()->timezone]);
    }

    public function store(WorkspaceRequest $request, CreateWorkspace $create): RedirectResponse
    {
        $this->authorize('create', Workspace::class);
        $workspace = $create->handle($request->user(), $request->validated());

        return redirect()->route('workspaces.show', $workspace->slug)->with('status', 'Workspace created.')->setStatusCode(303);
    }

    public function show(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('view', $workspace);

        return view('workspaces.show', [
            'workspace' => $workspace,
            'role' => $current->role,
            'memberCount' => $workspace->memberships()->active()->count(),
            'fileCount' => $workspace->attachments()->count(),
            'pendingDeliveries' => $workspace->deliveries()->whereIn('state', [Delivery::PENDING, Delivery::FAILED])->count(),
            'schedulerRunning' => Scheduler::isRunning(),
        ]);
    }

    /** Switch to another workspace; the target is resolved through membership. */
    public function switch(Request $request): RedirectResponse
    {
        $request->validate(['workspace' => ['required', 'string', 'max:64']]);
        [$workspace] = CurrentWorkspace::resolve($request->user(), (string) $request->input('workspace'));

        $request->user()->forceFill(['current_workspace_id' => $workspace->getKey()])->save();

        return redirect()->route('workspaces.show', $workspace->slug)->setStatusCode(303);
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteWorkspace $delete): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('delete', $workspace);
        $request->validate(['confirm_slug' => ['required', 'string']]);

        if (! hash_equals($workspace->slug, (string) $request->input('confirm_slug'))) {
            throw ValidationException::withMessages(['confirm_slug' => 'Type the workspace address exactly to confirm.']);
        }

        $delete->handle($request->user(), $workspace);

        return redirect()->route('dashboard')->with('status', 'Workspace deleted.')->setStatusCode(303);
    }
}
