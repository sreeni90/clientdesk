@php($tz = auth()->user()->timezone ?: 'UTC')
<x-layouts.app title="Portal and email">
    <section class="card mb-6 max-w-2xl" aria-labelledby="portal-heading">
        <h2 id="portal-heading" class="mb-2 text-lg font-semibold">Customer portal</h2>
        <p class="mb-3 text-sm text-zinc-700 dark:text-zinc-300">
            Customers you give access to sign in with a one-time link emailed to them; they never get a password.
            They see their own deals (title, stage name and amount), the updates you share with them, and can send you messages.
            Internal notes, other contacts and your reports stay hidden.
        </p>
        <p class="mb-4 text-sm">
            {{ $activeAccesses }} {{ \Illuminate\Support\Str::plural('customer', $activeAccesses) }} with access.
            @if ($settings->portal_enabled)
                Portal address: <a class="link break-all" href="{{ route('portal.show', $workspace->slug) }}">{{ route('portal.show', $workspace->slug) }}</a>
            @endif
        </p>
        <form method="POST" action="{{ route('connections.portal', $workspace->slug) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="portal_enabled" value="0">
            <div class="mb-4 flex items-start gap-2">
                <input id="portal-enabled" type="checkbox" name="portal_enabled" value="1" class="mt-1 h-5 w-5" @checked(old('portal_enabled', $settings->portal_enabled))>
                <label for="portal-enabled">Turn on the customer portal. Turning it off signs every customer out at once; their access returns when you turn it back on.</label>
            </div>
            <x-textarea-field name="portal_welcome" bag="portal" label="Welcome text (optional)" :value="$settings->portal_welcome" rows="3" maxlength="1000"
                help="Shown on the portal sign-in page and home page, for example who runs the portal and how to reach you." />
            <button class="btn-primary">Save portal</button>
        </form>
    </section>

    <section class="card mb-6 max-w-2xl" aria-labelledby="mail-heading">
        <h2 id="mail-heading" class="mb-2 text-lg font-semibold">Email sync</h2>
        @unless ($syncAvailable)
            <p class="mb-3 font-semibold">Email sync is switched off for this installation by its operator.</p>
        @endunless
        <p class="mb-3 text-sm text-zinc-700 dark:text-zinc-300">
            Connect one IMAP mailbox, such as a shared sales inbox or an address your team copies (Bcc) on customer emails.
            ClientDesk copies emails sent by a team member to a contact, and emails from a contact, onto that contact's timeline:
            the subject and up to 2,000 characters of text, without attachments or quoted replies. Every other message is read past and stored nowhere.
            The mailbox is only read: nothing is marked read, moved or deleted.
        </p>
        @if ($account)
            <dl class="mb-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div><dt class="text-zinc-600 dark:text-zinc-400">Status</dt><dd><strong>{{ $account->enabled ? 'On' : 'Off' }}</strong></dd></div>
                <div><dt class="text-zinc-600 dark:text-zinc-400">Last sync</dt><dd>{{ $account->last_synced_at ? $account->last_synced_at->timezone($tz)->format('j M Y, H:i') : 'Not yet' }}</dd></div>
                <div><dt class="text-zinc-600 dark:text-zinc-400">Emails copied</dt><dd>{{ number_format($account->matched_count) }}</dd></div>
                <div><dt class="text-zinc-600 dark:text-zinc-400">How it runs</dt><dd>{{ $cronRunning ? 'Every 5 minutes (cron is running)' : 'When someone opens Today or Contacts, at most every '.config('clientdesk.mail_sync.stale_minutes').' minutes, or with Sync now' }}</dd></div>
            </dl>
            @if ($account->last_error)
                <p role="alert" class="mb-4 rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-700 dark:bg-red-950 dark:text-red-100">
                    {{ \App\Support\ClientDesk\Mail\MailSyncException::describe($account->last_error) }}
                </p>
            @endif
        @endif

        <form method="POST" action="{{ route('connections.mail', $workspace->slug) }}">
            @csrf
            @method('PUT')
            <x-field name="host" bag="mail" label="IMAP server" :value="$account?->host" required maxlength="255" autocomplete="off" placeholder="imap.example.com" />
            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-field name="port" bag="mail" label="Port" type="number" :value="$account?->port ?? 993" required min="1" max="65535" />
                <x-select-field name="security" bag="mail" label="Security" :value="$account?->security ?? 'ssl'"
                    :options="['ssl' => 'SSL/TLS (port 993)', 'starttls' => 'STARTTLS (port 143)', 'none' => 'None (testing only)']" />
            </div>
            <x-field name="username" bag="mail" label="Username" :value="$account?->username" required maxlength="255" autocomplete="off" />
            <x-field name="password" bag="mail" label="Password or app password" type="password" maxlength="500" autocomplete="new-password"
                :required="! $account" :help="$account ? 'Leave empty to keep the saved password. It is stored encrypted and never shown again.' : 'Stored encrypted with the installation key. Many providers need an app password here.'" />
            <x-field name="folder" bag="mail" label="Folder" :value="$account?->folder ?? 'INBOX'" required maxlength="255" />
            <x-field name="retention_days" bag="mail" label="Remove copied email text after (days)" type="number" :value="$account?->retention_days ?? 365" required min="0" max="3650"
                help="After this many days the timeline keeps only the email's subject. 0 keeps the text until the contact is removed." />
            <input type="hidden" name="enabled" value="0">
            <div class="mb-4 flex items-start gap-2">
                <input id="mail-enabled" type="checkbox" name="enabled" value="1" class="mt-1 h-5 w-5" @checked(old('enabled', $account?->enabled))>
                <label for="mail-enabled">Copy emails. A contact can be left out with the choice on their contact page.</label>
            </div>
            <button class="btn-primary">Save email sync</button>
        </form>

        @if ($account)
            <div class="mt-4 flex flex-wrap gap-2">
                <form method="POST" action="{{ route('connections.mail.test', $workspace->slug) }}">@csrf<button class="btn-secondary">Test connection</button></form>
                <form method="POST" action="{{ route('connections.mail.sync', $workspace->slug) }}">@csrf<button class="btn-secondary">Sync now</button></form>
                <form method="POST" action="{{ route('connections.mail.destroy', $workspace->slug) }}">@csrf @method('DELETE')<button class="btn-secondary">Disconnect mailbox</button></form>
            </div>
        @endif
    </section>
</x-layouts.app>
