<x-layouts.app title="Today">
    @if ($team)
        <form method="GET" action="{{ route('today', $workspace->slug) }}" class="mb-4 flex flex-wrap items-end gap-2">
            <x-select-field name="owner" label="Follow-ups of" :value="$filter"
                :options="['me' => 'Me', 'team' => 'The whole team'] + $members->pluck('name', 'id')->all()" class="field-input" />
            <button class="btn-secondary mb-4">Show</button>
        </form>
    @endif

    @if ($groups === [])
        <section class="card"><p>Nothing due today or overdue. Book follow-ups from a contact's page.</p></section>
    @endif

    @foreach ($groups as $ownerId => $group)
        @php($tz = $group['owner']?->timezone ?: 'UTC')
        <section class="card mb-6" aria-labelledby="owner-{{ $ownerId }}">
            <h2 id="owner-{{ $ownerId }}" class="text-lg font-semibold break-words">{{ $group['owner']?->name ?? 'Unassigned' }}</h2>
            <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">Times in {{ $tz }}, where today is {{ now($tz)->format('l j M') }}.</p>
            @foreach (['overdue' => 'Overdue', 'today' => 'Due today'] as $key => $heading)
                @if ($group[$key] !== [])
                    <h3 class="mb-2 font-semibold">{{ $heading }} ({{ count($group[$key]) }})</h3>
                    <ul class="mb-4 divide-y divide-zinc-100 dark:divide-zinc-700">
                        @foreach ($group[$key] as $reminder)
                            @php($bag = 'reminder'.$reminder->id)
                            <li class="py-3">
                                <p class="break-words"><strong>{{ $reminder->title }}</strong> ·
                                    <a class="link" href="{{ route('contacts.show', [$workspace->slug, $reminder->contact_id]) }}">{{ $reminder->contact->name }}</a></p>
                                <p class="mb-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $reminder->due_at->timezone($tz)->format('D j M, H:i') }}@if ($reminder->deal) · {{ $reminder->deal->title }}@endif</p>
                                <div class="flex flex-wrap items-end gap-2">
                                    <form method="POST" action="{{ route('reminders.complete', [$workspace->slug, $reminder->id]) }}">
                                        @csrf
                                        <input type="hidden" name="owner" value="{{ $filter }}">
                                        <button class="btn-primary mb-4" aria-label="Mark done: {{ $reminder->title }}">Done</button>
                                    </form>
                                    <form method="POST" action="{{ route('reminders.update', [$workspace->slug, $reminder->id]) }}" class="flex flex-wrap items-end gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="owner" value="{{ $filter }}">
                                        <x-field name="due_date" :id="'date-'.$reminder->id" :bag="$bag" label="New date" type="date" required :value="now($tz)->addDay()->toDateString()" />
                                        <x-field name="due_time" :id="'time-'.$reminder->id" :bag="$bag" label="Time" type="time" :value="$reminder->due_at->timezone($tz)->format('H:i')" />
                                        <button class="btn-secondary mb-4" aria-label="Reschedule: {{ $reminder->title }}">Reschedule</button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </section>
    @endforeach
</x-layouts.app>
