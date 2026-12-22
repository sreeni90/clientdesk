<x-layouts.guest title="Confirm your email address">
    <form method="POST" action="{{ $action }}" class="card">
        @csrf
        <p class="mb-4">Confirm that <strong class="break-all">{{ auth()->user()->email }}</strong> is your address.</p>
        <button class="btn-primary w-full">Confirm my email</button>
    </form>
</x-layouts.guest>
