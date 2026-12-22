<x-layouts.app title="Activity">
    <div class="mb-4">
        <a href="{{ route('activity.export', $workspace->slug) }}" class="btn-secondary">Export CSV</a>
    </div>
    <section class="card overflow-x-auto" aria-label="Activity log">
        <table class="w-full text-left text-sm">
            <thead>
                <tr class="border-b border-zinc-200 dark:border-zinc-700">
                    <th scope="col" class="py-2 pr-4">Time ({{ $workspace->timezone }})</th>
                    <th scope="col" class="py-2 pr-4">Who</th>
                    <th scope="col" class="py-2">Event</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    <tr class="border-b border-zinc-100 dark:border-zinc-700">
                        <td class="py-2 pr-4 whitespace-nowrap">{{ $entry->created_at?->timezone($workspace->timezone)->format('Y-m-d H:i') }}</td>
                        <td class="py-2 pr-4 break-words">{{ $entry->actor?->name ?? 'System' }}</td>
                        <td class="py-2 break-words">{{ $entry->event }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="py-2">No activity yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $entries->links() }}</div>
    </section>
</x-layouts.app>
