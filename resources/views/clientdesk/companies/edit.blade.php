<x-layouts.app :title="'Edit '.$company->name">
    <form method="POST" action="{{ route('companies.update', [$workspace->slug, $company->id]) }}" class="card max-w-2xl">
        @csrf
        @method('PUT')
        <x-field name="name" label="Name" :value="$company->name" required maxlength="160" />
        <x-field name="website" label="Website (optional)" type="url" :value="$company->website" maxlength="255" />
        <div class="flex flex-wrap gap-2">
            <button class="btn-primary">Save company</button>
            <a class="btn-secondary" href="{{ route('companies.index', $workspace->slug) }}">Cancel</a>
        </div>
    </form>
</x-layouts.app>
