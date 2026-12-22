<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Send the user to their last workspace, or show the empty state. */
    public function __invoke(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $workspaces = $user->workspaces()->get();

        $target = $workspaces->firstWhere('id', $user->current_workspace_id) ?? $workspaces->first();

        if ($target) {
            return redirect()->route('workspaces.show', $target->slug);
        }

        return view('dashboard.empty', ['canCreate' => $request->user()->can('create', Workspace::class)]);
    }
}
