<x-layouts.guest title="Join {{ $invitation->workspace->name }}">
    <div class="card">
        <p class="mb-4">You have been invited to join <strong class="break-words">{{ $invitation->workspace->name }}</strong> as a {{ $invitation->role }}. The invitation was sent to <strong class="break-all">{{ $invitation->email }}</strong>.</p>

        @guest
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('login') }}" class="btn-primary">Sign in to accept</a>
                @if ($canRegister)
                    <a href="{{ route('register') }}" class="btn-secondary">Create an account</a>
                @endif
            </div>
            <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">After signing in, open this page again from the invitation email.</p>
        @else
            @if (! $emailMatches)
                <p class="mb-4">You are signed in as <strong class="break-all">{{ $user->email }}</strong>. Sign in with the invited address to accept.</p>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-secondary">Sign out</button></form>
            @elseif (! $user->hasVerifiedEmail())
                <p class="mb-4">Verify your email address first, then return to this page.</p>
                <a href="{{ route('verification.notice') }}" class="btn-primary">Verify email</a>
            @else
                <form method="POST" action="{{ route('invitations.accept') }}">
                    @csrf
                    <button class="btn-primary">Accept invitation</button>
                </form>
            @endif
        @endguest
    </div>
</x-layouts.guest>
