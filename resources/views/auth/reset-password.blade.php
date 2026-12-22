<x-layouts.guest title="Choose a new password">
    <form method="POST" action="{{ route('password.update') }}" class="card">
        @csrf
        <x-field name="email" type="email" label="Email" :value="$email" autocomplete="username" required />
        <x-field name="password" type="password" label="New password" autocomplete="new-password" required help="At least 12 characters." />
        <x-field name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />
        <button class="btn-primary w-full">Save password</button>
    </form>
</x-layouts.guest>
