@php($editing = $contact->exists)
<x-layouts.app :title="$editing ? 'Edit '.$contact->name : 'Add a contact'">
    <form method="POST" action="{{ $editing ? route('contacts.update', [$workspace->slug, $contact->id]) : route('contacts.store', $workspace->slug) }}" class="card max-w-2xl">
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-field name="name" label="Name" :value="$contact->name" required maxlength="160" autocomplete="off" />
        <x-field name="email" label="Email" type="email" :value="$contact->email" required maxlength="254" autocomplete="off"
            help="Required. Two contacts in a workspace cannot share an email, whatever its capital letters." />
        <x-field name="phone" label="Phone (optional)" type="tel" :value="$contact->phone" maxlength="40" autocomplete="off" />
        <x-select-field name="company_id" label="Company (optional)" :value="$contact->company_id" placeholder="No company"
            :options="$companies->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->website ? ' ('.parse_url($c->website, PHP_URL_HOST).')' : '')])->all()" />
        <x-field name="new_company" label="Or a new company" maxlength="160"
            help="Fill this in to create a new company. Companies with similar names are never merged." />
        @if ($team)
            <x-select-field name="owner_id" label="Owner" :value="$contact->owner_id" placeholder="Unassigned"
                :options="$members->pluck('name', 'id')->all()" help="The salesperson who works this contact." />
        @endif
        <x-textarea-field name="notes" label="Notes (optional)" :value="$contact->notes" maxlength="5000" />
        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">{{ $editing ? 'Save contact' : 'Add contact' }}</button>
            <a class="btn-secondary" href="{{ $editing ? route('contacts.show', [$workspace->slug, $contact->id]) : route('contacts.index', $workspace->slug) }}">Cancel</a>
        </div>
    </form>
</x-layouts.app>
