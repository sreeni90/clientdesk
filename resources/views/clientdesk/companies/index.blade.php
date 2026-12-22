<x-layouts.app title="Companies">
    <form method="POST" action="{{ route('companies.store', $workspace->slug) }}" class="card mb-6 max-w-2xl">
        @csrf
        <h2 class="mb-3 text-lg font-semibold">Add a company</h2>
        <x-field name="name" label="Name" required maxlength="160" />
        <x-field name="website" label="Website (optional)" type="url" maxlength="255" placeholder="https://example.org" />
        <button class="btn-primary">Add company</button>
    </form>

    <section class="card" aria-labelledby="companies-heading">
        <h2 id="companies-heading" class="mb-4 text-lg font-semibold">Companies ({{ $companies->total() }})</h2>
        @if ($companies->isEmpty())
            <p>No companies yet.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($companies as $company)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <p class="break-words font-medium">{{ $company->name }}</p>
                            <p class="break-all text-sm text-zinc-600 dark:text-zinc-400">{{ $company->website ?? 'No website' }} · {{ $company->contacts_count }} {{ \Illuminate\Support\Str::plural('contact', $company->contacts_count) }}</p>
                        </div>
                        @can('update', $company)
                            <a class="btn-secondary" href="{{ route('companies.edit', [$workspace->slug, $company->id]) }}" aria-label="Edit {{ $company->name }}">Edit</a>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $companies->links() }}</div>
        @endif
    </section>
</x-layouts.app>
