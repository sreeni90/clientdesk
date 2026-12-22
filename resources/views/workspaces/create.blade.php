<x-layouts.app title="Create a workspace">
    <form method="POST" action="{{ route('workspaces.store') }}" class="card max-w-xl">
        @csrf
        <x-field name="name" label="Workspace name" required maxlength="120" />
        <x-timezone-select :value="$timezone" />
        <input type="hidden" name="locale" value="en">
        <button class="btn-primary">Create workspace</button>
    </form>
</x-layouts.app>
