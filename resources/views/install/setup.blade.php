<x-layouts.guest title="Set up {{ config('app.name') }}">
    @if ($resuming)
        <p role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">An earlier setup attempt stopped part way. Submit the same details to resume it.</p>
    @endif

    <section class="card mb-6" aria-labelledby="preflight-heading">
        <h2 id="preflight-heading" class="mb-3 text-lg font-semibold">Server checks</h2>
        <ul class="grid gap-1 text-sm">
            @foreach ($checks as $check)
                <li class="flex justify-between gap-3">
                    <span>{{ $check['label'] }}</span>
                    <span class="{{ $check['ok'] ? 'text-green-800 dark:text-green-300' : ($check['required'] ? 'font-semibold text-red-800 dark:text-red-300' : 'text-amber-800 dark:text-amber-300') }}">{{ $check['ok'] ? 'OK' : ($check['required'] ? 'Fix: ' : 'Note: ').$check['detail'] }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    @if ($passes)
        <form method="POST" action="{{ route('install.store') }}" class="card" autocomplete="off">
            @csrf
            <h2 class="mb-4 text-lg font-semibold">Site</h2>
            <x-field name="app_name" label="Site name" :value="config('app.name')" required />
            <x-field name="app_url" type="url" label="Site address" :value="request()->getSchemeAndHttpHost()" required help="The canonical HTTPS address." />
            <x-timezone-select />

            <h2 class="mt-6 mb-4 text-lg font-semibold">Database</h2>
            <div class="mb-4">
                <label for="db_driver" class="block text-sm font-medium">Database server</label>
                <select id="db_driver" name="db_driver" class="field-input">
                    <option value="mysql" @selected(old('db_driver') === 'mysql')>MySQL</option>
                    <option value="mariadb" @selected(old('db_driver') === 'mariadb')>MariaDB</option>
                </select>
            </div>
            <x-field name="db_host" label="Host" value="localhost" required />
            <x-field name="db_port" type="number" label="Port" value="3306" required />
            <x-field name="db_database" label="Database name" required help="Use the full name, including any account prefix. The database must be empty." />
            <x-field name="db_username" label="Database user" required />
            <x-field name="db_password" type="password" label="Database password" />

            <h2 class="mt-6 mb-4 text-lg font-semibold">Owner account</h2>
            <x-field name="owner_name" label="Your name" required />
            <x-field name="owner_email" type="email" label="Your email" required />
            <x-field name="owner_password" type="password" label="Password" required autocomplete="new-password" help="At least 12 characters with upper and lower case letters and a number." />
            <x-field name="owner_password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />
            <x-field name="workspace_name" label="First workspace name" value="My workspace" required />

            <h2 class="mt-6 mb-4 text-lg font-semibold">Email (optional)</h2>
            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">Leave the host empty to configure email later. Invitations stay in the outbox until email works.</p>
            <x-field name="mail_host" label="SMTP host" />
            <x-field name="mail_port" type="number" label="SMTP port" value="587" />
            <div class="mb-4">
                <label for="mail_scheme" class="block text-sm font-medium">Encryption</label>
                <select id="mail_scheme" name="mail_scheme" class="field-input">
                    <option value="smtp">STARTTLS (usually port 587)</option>
                    <option value="smtps">TLS (usually port 465)</option>
                </select>
            </div>
            <x-field name="mail_username" label="SMTP user" />
            <x-field name="mail_password" type="password" label="SMTP password" />
            <x-field name="mail_from_address" type="email" label="Send from address" />

            <button class="btn-primary mt-2 w-full">Install</button>
        </form>
    @else
        <p class="card">Fix the failed checks above, then reload this page. Nothing has been changed.</p>
    @endif
</x-layouts.guest>
