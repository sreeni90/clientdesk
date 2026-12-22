<?php

namespace App\Http\Controllers;

use App\Support\CurrentWorkspace;
use Illuminate\View\View;

class MembersController extends Controller
{
    public function __invoke(CurrentWorkspace $current): View
    {
        $this->authorize('viewMembers', $current->workspace);

        return view('workspaces.members', ['workspace' => $current->workspace]);
    }
}
