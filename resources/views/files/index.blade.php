<x-layouts.app title="Files">
    <form method="POST" action="{{ route('files.store', $workspace->slug) }}" enctype="multipart/form-data" class="card mb-6">
        @csrf
        <label for="file" class="block text-sm font-medium">Upload a file</label>
        <input id="file" name="file" type="file" required class="field-input" aria-describedby="file-help" accept=".{{ implode(',.', $extensions) }}">
        <p id="file-help" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Allowed: {{ implode(', ', $extensions) }}. Up to {{ intdiv($maxKilobytes, 1024) }} MB. Files are private to this workspace.</p>
        <button class="btn-primary mt-4">Upload</button>
    </form>

    <section class="card" aria-labelledby="files-heading">
        <h2 id="files-heading" class="mb-4 text-lg font-semibold">Workspace files</h2>
        @if ($attachments->isEmpty())
            <p>No files yet.</p>
        @else
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($attachments as $attachment)
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <div class="min-w-0 flex-1">
                            <a class="link break-all" href="{{ route('files.download', [$workspace->slug, $attachment->id]) }}">{{ $attachment->original_name }}</a>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ number_format($attachment->size / 1024, 1) }} KB · {{ $attachment->uploader?->name ?? 'Former member' }}</p>
                        </div>
                        @can('delete', $attachment)
                            <form method="POST" action="{{ route('files.destroy', [$workspace->slug, $attachment->id]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="btn-secondary">Delete</button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $attachments->links() }}</div>
        @endif
    </section>
</x-layouts.app>
