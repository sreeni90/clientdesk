@php
    $tz = auth()->user()->timezone ?: 'UTC';
    $open = $deal->stage->isOpen();
@endphp
<x-layouts.app :title="$deal->title">
    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        <section class="card" aria-labelledby="deal-heading">
            <h2 id="deal-heading" class="mb-3 text-lg font-semibold">Deal</h2>
            <dl class="grid gap-y-2">
                <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Amount</dt><dd class="text-2xl font-semibold">{{ \App\Support\ClientDesk\Money::display($deal->amount_minor, $pipeline->currency) }}</dd></div>
                <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Stage</dt><dd><strong>{{ $deal->stage->label }}</strong>@if (! $open) ({{ $deal->stage->kind }} {{ $deal->closed_at?->timezone($tz)->format('j M Y') }})@endif</dd></div>
                @if ($deal->lost_reason)<div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Why it was lost</dt><dd class="break-words">{{ $deal->lost_reason }}</dd></div>@endif
                @if ($deal->previous_outcome)<div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Before the last reopen</dt><dd>{{ ucfirst($deal->previous_outcome) }}</dd></div>@endif
                <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Contact</dt><dd class="break-words">
                    @if ($canOpenContact)<a class="link" href="{{ route('contacts.show', [$workspace->slug, $deal->contact_id]) }}">{{ $deal->contact->name }}</a>@else{{ $deal->contact->name }}@endif
                </dd></div>
                <div><dt class="text-sm text-zinc-600 dark:text-zinc-400">Owner</dt><dd class="break-words">{{ $deal->owner?->name ?? 'Unassigned' }}</dd></div>
            </dl>
            <a class="btn-secondary mt-4" href="{{ route('deals.edit', [$workspace->slug, $deal->id]) }}">Edit deal</a>
        </section>

        <section class="card" aria-labelledby="move-heading">
            <h2 id="move-heading" class="mb-3 text-lg font-semibold">{{ $open ? 'Move or close' : 'Reopen' }}</h2>
            <form method="POST" action="{{ route('deals.stage', [$workspace->slug, $deal->id]) }}">
                @csrf
                @method('PATCH')
                <x-select-field name="stage_id" label="Stage" :value="$deal->stage_id"
                    :options="$stages->filter(fn ($s) => $open || $s->isOpen() || $s->is($deal->stage))->mapWithKeys(fn ($s) => [$s->id => $s->label.($s->isOpen() ? '' : ' ('.$s->kind.')')])->all()" />
                @if ($open)
                    <x-textarea-field name="lost_reason" label="Reason, if lost" rows="2" maxlength="500" help="Required when you choose Lost." />
                @endif
                <button class="btn-primary">{{ $open ? 'Save stage' : 'Reopen deal' }}</button>
            </form>
        </section>
    </div>

    <section class="card" aria-labelledby="history-heading">
        <h2 id="history-heading" class="mb-3 text-lg font-semibold">History</h2>
        <ol class="divide-y divide-zinc-100 dark:divide-zinc-700">
            @forelse ($activities as $activity)
                <li class="py-2">
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $activity->typeLabel() }} · {{ $activity->occurred_at->timezone($tz)->format('j M Y, H:i') }} · {{ $activity->actor?->name ?? 'Former member' }}</p>
                    <p class="break-words">{{ $activity->note }}</p>
                </li>
            @empty
                <li class="py-2">Nothing yet.</li>
            @endforelse
        </ol>
    </section>
</x-layouts.app>
