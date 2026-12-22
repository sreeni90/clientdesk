<x-layouts.app title="Contacts">
    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('contacts.create', $workspace->slug) }}" class="btn-primary">Add a contact</a>
        <a href="{{ route('companies.index', $workspace->slug) }}" class="btn-secondary">Companies</a>
        @can('crm.import', $workspace)
            <a href="{{ route('imports.create', $workspace->slug) }}" class="btn-secondary">Import CSV</a>
        @endcan
        @can('crm.export', $workspace)
            <a href="{{ route('contacts.export', $workspace->slug) }}" class="btn-secondary">Export CSV</a>
        @endcan
    </div>

    <form method="GET" action="{{ route('contacts.index', $workspace->slug) }}" class="card mb-6" role="search" aria-label="Filter contacts">
        <div class="grid gap-x-4 sm:grid-cols-3">
            <x-field name="q" label="Name or email" :value="$filters['q'] ?? ''" type="search" maxlength="100" />
            <x-select-field name="state" label="Lead status" :value="$filters['state'] ?? ''" placeholder="Any status"
                :options="collect(\App\Models\Contact::STATES)->mapWithKeys(fn ($s) => [$s => ucfirst($s)])->all()" />
            @if ($team)
                <x-select-field name="owner" label="Owner" :value="$filters['owner'] ?? ''" placeholder="Everyone"
                    :options="$members->pluck('name', 'id')->all()" />
            @endif
        </div>
        <button class="btn-secondary">Filter</button>
    </form>

    <section class="card" aria-labelledby="contacts-heading">
        <h2 id="contacts-heading" class="mb-4 text-lg font-semibold">{{ $team ? 'All contacts' : 'Your contacts' }} ({{ $contacts->total() }})</h2>
        @if ($contacts->isEmpty())
            <p>No contacts yet. Add one, or ask a manager to import your list.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($contacts as $contact)
                    <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-3">
                        <a class="link min-w-0 break-words" href="{{ route('contacts.show', [$workspace->slug, $contact->id]) }}">{{ $contact->name }}</a>
                        <span class="min-w-0 break-all text-sm text-zinc-600 dark:text-zinc-400">{{ $contact->email }}</span>
                        <span class="w-full text-sm text-zinc-600 dark:text-zinc-400 break-words">
                            {{ $contact->stateLabel() }}
                            @if ($contact->company) · {{ $contact->company->name }} @endif
                            @if ($team) · {{ $contact->owner?->name ?? 'Unassigned' }} @endif
                        </span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $contacts->links() }}</div>
        @endif
    </section>
</x-layouts.app>
