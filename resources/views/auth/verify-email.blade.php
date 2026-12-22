<x-layouts.guest title="Verify your email">
    <div class="card">
        <p class="mb-4">We sent a verification link to <strong class="break-all">{{ auth()->user()->email }}</strong>. Open it to continue.</p>
        <form method="POST" action="{{ route('verification.send') }}" class="mb-3">
            @csrf
            <button class="btn-primary w-full">Send the link again</button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn-secondary w-full">Sign out</button>
        </form>
    </div>
</x-layouts.guest>
