<?php

namespace App\Http\Controllers;

use App\Actions\Workspaces\TransferOwnership;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TransferOwnershipController extends Controller
{
    public function __invoke(Request $request, CurrentWorkspace $current, TransferOwnership $transfer): RedirectResponse
    {
        $this->authorize('transfer', $current->workspace);
        $data = $request->validate(['successor' => ['required', 'integer']]);

        $transfer->handle($request->user(), $current->workspace, (int) $data['successor']);

        return redirect()->route('workspaces.settings', $current->workspace->slug)
            ->with('status', 'Ownership transferred. You are now a manager of this workspace.')
            ->setStatusCode(303);
    }
}
