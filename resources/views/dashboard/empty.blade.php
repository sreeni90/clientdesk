<x-layouts.app title="Welcome">
    <div class="card max-w-xl">
        <p class="mb-4">You are not a member of any workspace yet. Ask a workspace owner to invite you{{ $canCreate ? ', or create one' : '' }}.</p>
        @if ($canCreate)
            <a href="{{ route('workspaces.create') }}" class="btn-primary">Create a workspace</a>
        @endif
    </div>
</x-layouts.app>
