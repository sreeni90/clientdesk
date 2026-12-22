<x-layouts.guest title="Confirm your password">
    <form method="POST" action="{{ route('password.confirm.store') }}" class="card">
        @csrf
        <p class="mb-4">This action needs your password again.</p>
        <x-field name="password" type="password" label="Password" autocomplete="current-password" required autofocus />
        <button class="btn-primary w-full">Confirm</button>
    </form>
</x-layouts.guest>
