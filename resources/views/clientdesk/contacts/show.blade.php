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
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $activity->typeLabel() }} · {{ $activity->occurred_at->timezone($tz)->format('j M Y, H:i') }} · {{ $activity->actor?->name ?? 'Former member' }}</p>
                        <p class="whitespace-pre-line break-words">{{ $activity->note }}</p>
                    </li>
                @empty
                    <li class="py-2">Nothing yet.</li>
                @endforelse
            </ol>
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
