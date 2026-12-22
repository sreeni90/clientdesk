<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Support\CurrentWorkspace;
use Illuminate\View\View;

class WorkspaceSettingsController extends Controller
{
    public function __invoke(CurrentWorkspace $current): View
    {
        $this->authorize('update', $current->workspace);

        return view('workspaces.settings', [
            'workspace' => $current->workspace,
            'role' => $current->role,
            'candidates' => $current->role === Role::Owner
                ? $current->workspace->memberships()->active()->with('user')
                    ->where('user_id', '!=', $current->workspace->owner_user_id)->get()
                : collect(),
        ]);
    }
}
