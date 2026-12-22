@php($editing = $deal->exists)
<x-layouts.app :title="$editing ? 'Edit '.$deal->title : 'New deal for '.$contact->name">
    <form method="POST" action="{{ $editing ? route('deals.update', [$workspace->slug, $deal->id]) : route('deals.store', $workspace->slug) }}" class="card max-w-2xl">
        @csrf
        @if ($editing) @method('PUT') @else <input type="hidden" name="contact_id" value="{{ $contact->id }}"> @endif
        <x-field name="title" label="Title" :value="$deal->title ?? $contact->name" required maxlength="160" />
        <x-field name="amount" :label="'Amount in '.$pipeline->currency" :value="$editing ? \App\Support\ClientDesk\Money::input($deal->amount_minor, $pipeline->currency) : ''"
            inputmode="decimal" maxlength="30" help="For example 1250 or 1250.50." />
        @if ($team)
            <x-select-field name="owner_id" label="Owner" :value="$deal->owner_id" placeholder="Unassigned" :options="$members->pluck('name', 'id')->all()" />
        @endif
        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ $editing ? 'Save deal' : 'Add deal' }}</button>
            <a class="btn-secondary" href="{{ $editing ? route('deals.show', [$workspace->slug, $deal->id]) : route('contacts.show', [$workspace->slug, $contact->id]) }}">Cancel</a>
        </div>
    </form>
</x-layouts.app>
