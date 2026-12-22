<x-layouts.guest title="Create an account">
    <form method="POST" action="{{ route('register.store') }}" class="card">
        @csrf
        <x-field name="name" label="Name" autocomplete="name" required />
        @if ($lockedEmail)
            <x-field name="email" type="email" label="Email" :value="$lockedEmail" readonly help="Invitations are accepted with the address they were sent to." />
        @else
            <x-field name="email" type="email" label="Email" autocomplete="email" required />
        @endif
        <x-field name="password" type="password" label="Password" autocomplete="new-password" required help="At least 12 characters." />
        <x-field name="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />
        <button class="btn-primary w-full">Create account</button>
        <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">Creating an account does not add you to any workspace.</p>
    </form>
</x-layouts.guest>
