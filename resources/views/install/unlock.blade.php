<x-layouts.guest title="Unlock setup">
    <form method="POST" action="{{ route('install.unlock') }}" class="card" autocomplete="off">
        @csrf
        <x-field name="secret" type="password" label="Setup secret" required help="Paste the value from the private setup secret file." />
        <button class="btn-primary w-full">Continue</button>
    </form>
</x-layouts.guest>
