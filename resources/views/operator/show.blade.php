<x-layouts.app title="Installation">
    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('operator.update') }}" class="card">
            @csrf
            @method('PUT')
            <h2 class="mb-4 text-lg font-semibold">Access</h2>
            <fieldset class="mb-4">
                <legend class="text-sm font-medium">Who can create an account</legend>
                @foreach (['invite' => 'Only people with an invitation', 'open' => 'Anyone (requires working email)', 'closed' => 'Nobody'] as $value => $label)
                    <div class="mt-2 flex items-center gap-2">
                        <input type="radio" id="reg-{{ $value }}" name="registration_mode" value="{{ $value }}" class="h-5 w-5" @checked($registrationMode === $value)>
                        <label for="reg-{{ $value }}">{{ $label }}</label>
                    </div>
                @endforeach
            </fieldset>
            <fieldset class="mb-4">
                <legend class="text-sm font-medium">Who can create workspaces</legend>
                @foreach (['operators' => 'Installation operators', 'verified' => 'Any verified account'] as $value => $label)
                    <div class="mt-2 flex items-center gap-2">
                        <input type="radio" id="ws-{{ $value }}" name="workspace_creation" value="{{ $value }}" class="h-5 w-5" @checked($workspaceCreation === $value)>
                        <label for="ws-{{ $value }}">{{ $label }}</label>
                    </div>
                @endforeach
            </fieldset>
            <button class="btn-primary">Save</button>
        </form>

        <section class="card" aria-labelledby="mail-heading">
            <h2 id="mail-heading" class="mb-2 text-lg font-semibold">Email</h2>
            <p class="mb-4 text-sm">{{ $mailVerifiedAt ? 'Last successful test: '.$mailVerifiedAt : 'No successful test yet.' }} Emails waiting in the outbox: {{ $outstandingDeliveries }}.</p>
            <form method="POST" action="{{ route('operator.test-mail') }}">
                @csrf
                <button class="btn-secondary">Send a test email to me</button>
            </form>
        </section>

        <section class="card" aria-labelledby="schedule-heading">
            <h2 id="schedule-heading" class="mb-2 text-lg font-semibold">Scheduled tasks</h2>
            <p class="text-sm">
                @if ($schedulerRunning)
                    Running. Last run {{ $schedulerLastRun->diffForHumans() }}.
                @else
                    Not running{{ $schedulerLastRun ? ' since '.$schedulerLastRun->toDayDateTimeString().' UTC' : '' }}. Add the cron entry from docs/HOSTING.md to retry emails and clean up expired invitations automatically.
                @endif
            </p>
        </section>

        <section class="card" aria-labelledby="env-heading">
            <h2 id="env-heading" class="mb-2 text-lg font-semibold">Environment</h2>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                @foreach ($environment as $label => $value)
                    <dt class="text-zinc-600 dark:text-zinc-400">{{ $label }}</dt><dd class="break-words">{{ $value }}</dd>
                @endforeach
            </dl>
        </section>
    </div>
</x-layouts.app>
