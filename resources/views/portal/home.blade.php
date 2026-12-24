@php($tz = $workspace->timezone ?: 'UTC')
<x-layouts.portal :title="'Hello, '.$contact->name" :workspace="$workspace" :signed-in="true">
    @if ($settings->portal_welcome)
        <p class="mb-6 whitespace-pre-line break-words">{{ $settings->portal_welcome }}</p>
    @endif

    <div class="mb-6 grid gap-6 md:grid-cols-2">
        <section class="card" aria-labelledby="work-heading">
            <h2 id="work-heading" class="mb-3 text-lg font-semibold">Your work with {{ $workspace->name }}</h2>
            @forelse ($deals as $deal)
                <p class="mb-3 break-words">
                    <strong>{{ $deal->title }}</strong><br>
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $deal->stage->kind === 'won' ? 'Agreed' : ($deal->stage->kind === 'lost' ? 'Closed' : $deal->stage->label) }}@if ($currency && $deal->amount_minor > 0) · {{ \App\Support\ClientDesk\Money::display($deal->amount_minor, $currency) }}@endif
                    </span>
                </p>
            @empty
                <p>Nothing here yet.</p>
            @endforelse
        </section>

        <section class="card" aria-labelledby="details-heading">
            <h2 id="details-heading" class="mb-3 text-lg font-semibold">Your details</h2>
            <dl class="grid gap-y-2">
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Email</dt><dd class="break-all">{{ $contact->email }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Phone</dt><dd class="break-words">{{ $contact->phone ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Company</dt><dd class="break-words">{{ $contact->company?->name ?? '—' }}</dd></div>
                <div class="min-w-0"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Your contact</dt><dd class="break-words">{{ $contact->owner?->name ?? $workspace->name }}</dd></div>
            </dl>
            <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Something wrong? Send a message below.</p>
        </section>
    </div>

    <section class="card mb-6" aria-labelledby="messages-heading">
        <h2 id="messages-heading" class="mb-3 text-lg font-semibold">Messages</h2>
        <ol class="mb-4 divide-y divide-zinc-100 dark:divide-zinc-700">
            @forelse ($messages as $message)
                <li class="py-2">
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $message->type === 'customer_message' ? 'You' : ($message->actor?->name ?? $workspace->name) }} · {{ $message->occurred_at->timezone($tz)->format('j M Y, H:i') }}</p>
                    <p class="whitespace-pre-line break-words">{{ $message->note }}</p>
                </li>
            @empty
                <li class="py-2">No messages yet.</li>
            @endforelse
        </ol>
        <form method="POST" action="{{ route('portal.messages', $workspace->slug) }}">
            @csrf
            <x-textarea-field name="message" label="Send a message" rows="3" required maxlength="2000" />
            <button class="btn-primary">Send message</button>
        </form>
    </section>

    <section class="card" aria-labelledby="close-heading">
        <h2 id="close-heading" class="mb-2 text-lg font-semibold">Close my portal access</h2>
        <p class="mb-3">You will be signed out and get no more sign-in emails. {{ $workspace->name }} keeps its own records about your work together.</p>
        <form method="POST" action="{{ route('portal.close', $workspace->slug) }}">
            @csrf
            @php($closeError = $errors->getBag('close')->first('confirm'))
            <div class="mb-3">
                <div class="flex items-start gap-2">
                    <input id="close-confirm" type="checkbox" name="confirm" value="1" class="mt-1 h-5 w-5" @if ($closeError) aria-invalid="true" aria-describedby="close-confirm-error" @endif>
                    <label for="close-confirm">Yes, close my access.</label>
                </div>
                @if ($closeError)
                    <p id="close-confirm-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $closeError }}</p>
                @endif
            </div>
            <button class="btn-danger">Close access</button>
        </form>
    </section>
</x-layouts.portal>
