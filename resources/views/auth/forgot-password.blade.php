<x-layouts.guest title="Reset your password">
    <form method="POST" action="{{ route('password.email') }}" class="card">
        @csrf
        <x-field name="email" type="email" label="Email" autocomplete="email" required />
        <button class="btn-primary w-full">Email me a reset link</button>
        <p class="mt-4 text-sm"><a class="link" href="{{ route('login') }}">Back to sign in</a></p>
    </form>
</x-layouts.guest>
