<?php

namespace App\Livewire\Workspace;

use App\Actions\Workspaces\UpdateWorkspace;
use App\Http\Requests\WorkspaceRequest;
use App\Livewire\Concerns\BelongsToWorkspace;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Component;

class Settings extends Component
{
    use AuthorizesRequests, BelongsToWorkspace;

    public string $name = '';

    public string $timezone = 'UTC';

    public string $locale = 'en';

    public ?string $status = null;

    public function mount(int $workspaceId): void
    {
        $this->workspaceId = $workspaceId;
        $workspace = $this->workspace();
        $this->authorize('update', $workspace);

        $this->fill($workspace->only(['name', 'timezone', 'locale']));
    }

    public function save(UpdateWorkspace $update): void
    {
        $workspace = $this->workspace();
        $this->authorize('update', $workspace);

        $data = $this->validate(WorkspaceRequest::fieldRules());
        $update->handle(auth()->user(), $workspace, $data);
        $this->status = 'Settings saved.';
    }

    public function render()
    {
        return view('livewire.workspace.settings', ['timezones' => \DateTimeZone::listIdentifiers()]);
    }
}
