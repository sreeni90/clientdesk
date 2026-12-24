@php($tz = auth()->user()->timezone ?: 'UTC')
<x-layouts.app :title="$contact->name">
    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <section class="card lg:col-span-2" aria-labelledby="details-heading">
            <h2 id="details-heading" class="mb-3 text-lg font-semibold">Details</h2>
            <dl class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Email</dt><dd class="break-all">{{ $contact->email }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Phone</dt><dd class="break-words">{{ $contact->phone ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Company</dt><dd class="break-words">{{ $contact->company?->name ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Owner</dt><dd class="break-words">{{ $contact->owner?->name ?? 'Unassigned' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Lead status</dt><dd><strong>{{ $contact->stateLabel() }}</strong></dd></div>
            </dl>
            @if ($contact->notes)
                <h3 class="mt-4 text-sm font-semibold">Notes</h3>
                <p class="whitespace-pre-line break-words">{{ $contact->notes }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                <a class="btn-secondary" href="{{ route('contacts.edit', [$workspace->slug, $contact->id]) }}">Edit contact</a>
                @foreach ($transitions as $to)
                    <form method="POST" action="{{ route('contacts.state', [$workspace->slug, $contact->id]) }}">
                        @csrf
                        <input type="hidden" name="state" value="{{ $to }}">
                        <button class="btn-secondary">{{ $to === 'contacted' ? ($contact->lead_state === 'disqualified' ? 'Reconsider (back to contacted)' : 'Mark as contacted') : 'Disqualify' }}</button>
                    </form>
                @endforeach
            </div>
        </section>

        <section class="card" aria-labelledby="deals-heading">
            <h2 id="deals-heading" class="mb-3 text-lg font-semibold">Deals</h2>
            @if (in_array($contact->lead_state, ['new', 'contacted'], true))
                <form method="POST" action="{{ route('contacts.qualify', [$workspace->slug, $contact->id]) }}" class="mb-4">
                    @csrf
                    <x-field name="deal_title" label="Deal title (optional)" maxlength="160" :value="$contact->name" />
                    <x-field name="deal_amount" :label="'Amount in '.$pipeline->currency.' (optional)'" inputmode="decimal" maxlength="30" />
                    <button class="btn-primary">Qualify and open a deal</button>
                </form>
            @endif
            @forelse ($deals as $deal)
                <p class="mb-2 break-words">
                    <a class="link" href="{{ route('deals.show', [$workspace->slug, $deal->id]) }}">{{ $deal->title }}</a><br>
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $deal->stage->label }} · {{ \App\Support\ClientDesk\Money::display($deal->amount_minor, $pipeline->currency) }}</span>
                </p>
            @empty
                <p class="mb-2">No deals yet.</p>
            @endforelse
            <a class="btn-secondary mt-2" href="{{ route('deals.create', [$workspace->slug, 'contact' => $contact->id]) }}">Add a deal</a>
        </section>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <section class="card" aria-labelledby="followups-heading">
            <h2 id="followups-heading" class="mb-3 text-lg font-semibold">Follow-ups</h2>
            @forelse ($reminders as $reminder)
                @php($local = $reminder->due_at->timezone($reminder->timezone()))
                <div class="mb-3 flex flex-wrap items-center gap-2 border-b border-zinc-100 pb-3 dark:border-zinc-700">
                    <p class="min-w-0 flex-1 break-words">{{ $reminder->title }}<br>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $local->format('D j M Y, H:i') }} ({{ $reminder->timezone() }}) · {{ $reminder->owner?->name ?? 'Unassigned' }}</span></p>
                    @can('update', $reminder)
                        <form method="POST" action="{{ route('reminders.complete', [$workspace->slug, $reminder->id]) }}">
                            @csrf
                            <input type="hidden" name="return" value="contact">
                            <input type="hidden" name="contact" value="{{ $contact->id }}">
                            <button class="btn-secondary" aria-label="Mark done: {{ $reminder->title }}">Done</button>
                        </form>
                    @endcan
                </div>
            @empty
                <p class="mb-3">No open follow-ups.</p>
            @endforelse

            <form method="POST" action="{{ route('contacts.reminders.store', [$workspace->slug, $contact->id]) }}" class="mt-4">
                @csrf
                <h3 class="mb-2 font-semibold">Book a follow-up</h3>
                <x-field name="follow_up" label="What to do" maxlength="160" required />
                <div class="grid gap-x-4 sm:grid-cols-2">
                    <x-field name="due_date" label="Date" type="date" required :value="now($tz)->addDay()->toDateString()" />
                    <x-field name="due_time" label="Time (optional)" type="time" help="In the owner's time zone. Default 09:00." />
                </div>
                @if ($deals->isNotEmpty())
                    <x-select-field name="deal_id" label="Deal (optional)" placeholder="None" :options="$deals->pluck('title', 'id')->all()" />
                @endif
                @if ($team)
                    <x-select-field name="owner_id" label="For" :value="$contact->owner_id ?? auth()->id()" :options="$members->pluck('name', 'id')->all()" />
                @endif
                <button class="btn-primary">Book follow-up</button>
            </form>
        </section>

        <section class="card" aria-labelledby="timeline-heading">
            <h2 id="timeline-heading" class="mb-3 text-lg font-semibold">Timeline</h2>
            <form method="POST" action="{{ route('contacts.activities.store', [$workspace->slug, $contact->id]) }}" class="mb-4">
                @csrf
                <x-select-field name="type" label="Kind" :options="collect($loggable)->mapWithKeys(fn ($t) => [$t => ucfirst($t)])->all()" />
                <x-textarea-field name="note" label="What happened" rows="3" required maxlength="5000" />
                <button class="btn-primary">Add to timeline</button>
            </form>
            <ol class="divide-y divide-zinc-100 dark:divide-zinc-700">
                @forelse ($activities as $activity)
                    <li class="py-2">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $activity->typeLabel() }} · {{ $activity->occurred_at->timezone($tz)->format('j M Y, H:i') }} · {{ $activity->actorLabel() }}@if ($activity->isShared()) · <strong>Visible in the portal</strong>@endif</p>
                        <p class="whitespace-pre-line break-words">{{ $activity->note }}</p>
                    </li>
                @empty
                    <li class="py-2">Nothing yet.</li>
                @endforelse
            </ol>
        </section>
    </div>


    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <section class="card" aria-labelledby="portal-heading">
            <h2 id="portal-heading" class="mb-3 text-lg font-semibold">Customer portal</h2>
            @if (! $portalEnabled)
                <p class="mb-2">The customer portal is off for this workspace.</p>
                @can('crm.settings', $workspace)
                    <a class="link" href="{{ route('connections.show', $workspace->slug) }}">Turn it on in Portal and email</a>
                @else
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">A manager can turn it on.</p>
                @endcan
            @elseif ($portalAccess?->isActive())
                <p class="mb-1">{{ $contact->name }} can sign in at <span class="break-all">{{ route('portal.show', $workspace->slug) }}</span> with a link sent to {{ $contact->email }}.</p>
                <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">Access since {{ $portalAccess->granted_at->timezone($tz)->format('j M Y') }} · Last visit {{ $portalAccess->last_seen_at ? $portalAccess->last_seen_at->timezone($tz)->format('j M Y, H:i') : 'not yet' }}</p>
                <form method="POST" action="{{ route('contacts.updates.store', [$workspace->slug, $contact->id]) }}" class="mb-4">
                    @csrf
                    <x-textarea-field name="update" bag="update" label="Update for the customer" rows="3" required maxlength="2000"
                        help="{{ $contact->name }} sees this in the portal. Notes added to the timeline stay internal." />
                    <button class="btn-primary">Share update</button>
                </form>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('contacts.portal.link', [$workspace->slug, $contact->id]) }}">@csrf<button class="btn-secondary">Email a new sign-in link</button></form>
                    <form method="POST" action="{{ route('contacts.portal.revoke', [$workspace->slug, $contact->id]) }}">@csrf @method('DELETE')<button class="btn-secondary">Remove portal access</button></form>
                </div>
            @else
                @if ($portalAccess)
                    <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $portalAccess->revokedLabel() }} on {{ $portalAccess->revoked_at->timezone($tz)->format('j M Y') }}.</p>
                @endif
                <p class="mb-3">Give {{ $contact->name }} a sign-in to see their deals and the updates you share, and to message you.</p>
                <form method="POST" action="{{ route('contacts.portal.grant', [$workspace->slug, $contact->id]) }}">
                    @csrf
                    @php($consentError = $errors->getBag('portal')->first('consent'))
                    <div class="mb-4">
                        <div class="flex items-start gap-2">
                            <input id="portal-consent" type="checkbox" name="consent" value="1" class="mt-1 h-5 w-5" @if ($consentError) aria-invalid="true" aria-describedby="portal-consent-error" @endif>
                            <label for="portal-consent">{{ $contact->name }} agreed to receive portal sign-in emails at <span class="break-all">{{ $contact->email }}</span>.</label>
                        </div>
                        @if ($consentError)
                            <p id="portal-consent-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $consentError }}</p>
                        @endif
                    </div>
                    <button class="btn-primary">Give portal access</button>
                </form>
            @endif
        </section>

        <section class="card" aria-labelledby="sync-heading">
            <h2 id="sync-heading" class="mb-3 text-lg font-semibold">Email sync</h2>
            @if (! $mailSyncOn)
                <p class="mb-2">Email sync is not set up for this workspace.</p>
            @endif
            <form method="POST" action="{{ route('contacts.email-sync', [$workspace->slug, $contact->id]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="email_sync" value="0">
                <div class="mb-4 flex items-start gap-2">
                    <input id="email-sync" type="checkbox" name="email_sync" value="1" class="mt-1 h-5 w-5" @checked($contact->email_sync)>
                    <label for="email-sync">Copy emails with {{ $contact->name }} to this timeline. Untick if they asked not to be tracked; emails already copied stay.</label>
                </div>
                <button class="btn-secondary">Save email choice</button>
            </form>
        </section>
    </div>

    @can('delete', $contact)
        <section class="card border-red-200 dark:border-red-900" aria-labelledby="remove-heading">
            <h2 id="remove-heading" class="mb-2 text-lg font-semibold">Remove permanently</h2>
            <p class="mb-3">Deletes this contact with its deals, timeline and follow-ups. This cannot be undone.</p>
            <form method="POST" action="{{ route('contacts.destroy', [$workspace->slug, $contact->id]) }}">
                @csrf
                @method('DELETE')
                <div class="mb-3 flex items-start gap-2">
                    <input id="confirm-remove" type="checkbox" name="confirm" value="1" class="mt-1 h-5 w-5">
                    <label for="confirm-remove">I understand this removes {{ $contact->name }} for good.</label>
                </div>
                <button class="btn-danger">Remove contact</button>
            </form>
        </section>
    @endcan
</x-layouts.app>
