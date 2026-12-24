<x-layouts.portal title="Sign in" :workspace="$workspace">
    <div class="card max-w-md">
        @if ($usable)
            <p class="mb-4">Continue to your {{ $workspace->name }} customer portal.</p>
            <form method="POST" action="{{ route('portal.enter.store', $workspace->slug) }}">
                @csrf
                <button class="btn-primary">Continue</button>
            </form>
        @else
            <p class="mb-4">This sign-in link has expired or was already used.</p>
            <a class="btn-primary" href="{{ route('portal.show', $workspace->slug) }}">Ask for a new link</a>
        @endif
    </div>
</x-layouts.portal>
