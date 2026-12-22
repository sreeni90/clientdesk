<x-layouts.app title="Import contacts">
    <form method="POST" action="{{ route('imports.preview', $workspace->slug) }}" enctype="multipart/form-data" class="card mb-6 max-w-2xl">
        @csrf
        <p class="mb-4">Upload a CSV file saved as UTF-8 with the column names in the first row. Up to {{ $maxRows }} rows and 2 MB. Nothing is added until you confirm the preview, and existing contacts are never changed.</p>
        <div class="mb-4">
            <label for="file" class="block text-sm font-medium">CSV file</label>
            <input id="file" name="file" type="file" required accept=".csv,text/csv" class="field-input"
                @error('file') aria-invalid="true" aria-describedby="file-error" @enderror>
            @error('file')
                <p id="file-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
            @enderror
        </div>
        <x-select-field name="assign_to_id" label="Owner of the new contacts" :value="auth()->id()" :options="$members->pluck('name', 'id')->all()" />
        <button class="btn-primary">Preview import</button>
    </form>

    <section class="card" aria-labelledby="recent-heading">
        <h2 id="recent-heading" class="mb-3 text-lg font-semibold">Recent imports</h2>
        @forelse ($recent as $import)
            <p class="mb-2 break-words"><a class="link" href="{{ route('imports.show', [$workspace->slug, $import->id]) }}">{{ $import->original_name }}</a>
                <span class="text-sm text-zinc-600 dark:text-zinc-400">· {{ ucfirst($import->status) }} · {{ $import->row_count }} rows · {{ $import->actor?->name ?? 'Former member' }}</span></p>
        @empty
            <p>No imports yet.</p>
        @endforelse
    </section>
</x-layouts.app>
