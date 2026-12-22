@php($money = fn ($minor) => \App\Support\ClientDesk\Money::display($minor, $pipeline->currency))
<x-layouts.app title="Reports">
    <form method="GET" action="{{ route('reports.index', $workspace->slug) }}" class="card mb-6">
        <div class="grid gap-x-4 sm:grid-cols-3">
            <x-field name="from" label="From" type="date" :value="$from->toDateString()" required />
            <x-field name="to" label="To (included)" type="date" :value="$to->toDateString()" required />
            @if ($team)
                <x-select-field name="owner" label="Owner" :value="$owner" placeholder="The whole team" :options="$members->pluck('name', 'id')->all()" />
            @endif
        </div>
        <button class="btn-secondary">Show</button>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Days run in the workspace time zone, {{ $workspace->timezone }}.</p>
    </form>

    <dl class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Open value now</dt><dd class="text-2xl font-semibold break-words" id="open-value">{{ $money($totals['open_minor']) }}</dd><dd class="text-sm">{{ $totals['open_count'] }} open {{ \Illuminate\Support\Str::plural('deal', $totals['open_count']) }}</dd></div>
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Won in the period</dt><dd class="text-2xl font-semibold break-words" id="won-value">{{ $money($totals['won_minor']) }}</dd><dd class="text-sm">{{ $totals['won_count'] }} won</dd></div>
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Lost in the period</dt><dd class="text-2xl font-semibold break-words" id="lost-value">{{ $money($totals['lost_minor']) }}</dd><dd class="text-sm">{{ $totals['lost_count'] }} lost</dd></div>
    </dl>
    <p class="mb-6 text-sm">Open value counts deals that are still open. Won and lost count deals closed between the two dates. A deal is in one total only.</p>

    @if ($canExport)
        <section class="card" aria-labelledby="export-heading">
            <h2 id="export-heading" class="mb-2 text-lg font-semibold">Export</h2>
            <p class="mb-3">Spreadsheet-safe CSV files of every record. Each export is written to the activity log.</p>
            <div class="flex flex-wrap gap-2">
                <a class="btn-secondary" href="{{ route('contacts.export', $workspace->slug) }}">Export contacts</a>
                <a class="btn-secondary" href="{{ route('deals.export', $workspace->slug) }}">Export deals</a>
            </div>
        </section>
    @endif
</x-layouts.app>
