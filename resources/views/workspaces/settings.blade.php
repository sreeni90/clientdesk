<x-layouts.app title="Settings">
    <div class="grid gap-6">
        <livewire:workspace.settings :workspace-id="$workspace->id" />

        @if ($role === \App\Enums\Role::Owner)
            <section class="card" aria-labelledby="transfer-heading">
                <h2 id="transfer-heading" class="mb-2 text-lg font-semibold">Transfer ownership</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">The new owner must be an active member with a verified email address. You will stay on as a manager. You will be asked for your password.</p>
                @if ($candidates->isEmpty())
                    <p class="text-sm">Invite another member first.</p>
                @else
                    <form method="POST" action="{{ route('workspaces.transfer', $workspace->slug) }}">
                        @csrf
                        <label for="successor" class="block text-sm font-medium">New owner</label>
                        <select id="successor" name="successor" class="field-input mb-4">
                            @foreach ($candidates as $membership)
                                <option value="{{ $membership->id }}">{{ $membership->user->name }} ({{ $membership->user->email }})</option>
                            @endforeach
                        </select>
                        <button class="btn-secondary">Transfer ownership</button>
                    </form>
                @endif
            </section>

            <section class="card border-red-300 dark:border-red-800" aria-labelledby="delete-heading">
                <h2 id="delete-heading" class="mb-2 text-lg font-semibold">Delete workspace</h2>
                <p class="mb-4 text-sm text-zinc-700 dark:text-zinc-300">This removes the workspace, its members, files and activity history. It cannot be undone; restore from a backup if needed.</p>
                <form method="POST" action="{{ route('workspaces.destroy', $workspace->slug) }}">
                    @csrf
                    @method('DELETE')
                    <x-field name="confirm_slug" label="Type the workspace address ({{ $workspace->slug }}) to confirm" required />
                    <button class="btn-danger">Delete workspace</button>
                </form>
            </section>
        @endif
    </div>
</x-layouts.app>
