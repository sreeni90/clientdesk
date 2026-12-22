<x-layouts.guest :title="config('app.name')">
    <p class="mb-6 text-zinc-700 dark:text-zinc-300">ClientDesk is a self-hosted sales CRM: contacts, a CSV import that never overwrites, a pipeline with clear ownership and a short daily list of follow-ups.</p>
    <div class="flex flex-wrap gap-3">
        @auth
            <a href="{{ route('dashboard') }}" class="btn-primary">Open dashboard</a>
        @else
            <a href="{{ route('login') }}" class="btn-primary">Sign in</a>
            @if (app(\App\Support\Settings::class)->registrationMode() === 'open')
                <a href="{{ route('register') }}" class="btn-secondary">Create an account</a>
            @endif
        @endauth
    </div>
</x-layouts.guest>
