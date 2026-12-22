@php($money = fn ($minor) => \App\Support\ClientDesk\Money::display($minor, $pipeline->currency))
<x-layouts.app :title="$pipeline->name">
    <div class="mb-4 flex flex-wrap items-end gap-3">
        @if ($team)
            <form method="GET" action="{{ route('pipeline.index', $workspace->slug) }}" class="flex flex-wrap items-end gap-2">
                <x-select-field name="owner" label="Show deals of" :value="$owner" placeholder="The whole team" :options="$members->pluck('name', 'id')->all()" class="field-input mb-0" />
                <button class="btn-secondary mb-4">Show</button>
            </form>
        @endif
        @if ($canConfigure)
            <a class="btn-secondary mb-4" href="{{ route('pipeline.settings', $workspace->slug) }}">Stages and currency</a>
        @endif
    </div>

    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach ($stages as $stage)
            @php($list = $deals->get($stage->id, collect()))
            <section class="card" aria-labelledby="stage-{{ $stage->id }}">
                <h2 id="stage-{{ $stage->id }}" class="text-lg font-semibold break-words">{{ $stage->label }}</h2>
                <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $list->count() }} {{ \Illuminate\Support\Str::plural('deal', $list->count()) }} · {{ $money($list->sum('amount_minor')) }}</p>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @forelse ($list as $deal)
                        <li class="py-2 break-words">
                            <a class="link" href="{{ route('deals.show', [$workspace->slug, $deal->id]) }}">{{ $deal->title }}</a>
                            <span class="block text-sm text-zinc-600 dark:text-zinc-400">{{ $money($deal->amount_minor) }} · {{ $deal->contact->name }}@if ($team) · {{ $deal->owner?->name ?? 'Unassigned' }}@endif</span>
                        </li>
                    @empty
                        <li class="py-2 text-sm">No open deals here.</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
    <p class="mt-4 text-sm">Won and lost deals leave the board. See <a class="link" href="{{ route('reports.index', $workspace->slug) }}">Reports</a> for closed deals.</p>
</x-layouts.app>
