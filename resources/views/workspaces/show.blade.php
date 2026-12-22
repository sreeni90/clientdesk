<x-layouts.app :title="$workspace->name">
    @if (! $schedulerRunning && $role->atLeast(\App\Enums\Role::Manager))
        <div role="status" class="mb-4 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
            Scheduled tasks are not running on this server. Failed emails are retried only when you press Retry, and timed reminders are paused. Expiry rules still apply on every request.
        </div>
    @endif
    <p class="mb-6 text-zinc-700 dark:text-zinc-300">Your role: <strong>{{ $role->label() }}</strong></p>
    <dl class="grid gap-4 sm:grid-cols-3">
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Members</dt><dd class="text-2xl font-semibold">{{ $memberCount }}</dd></div>
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Files</dt><dd class="text-2xl font-semibold">{{ $fileCount }}</dd></div>
        <div class="card"><dt class="text-sm text-zinc-600 dark:text-zinc-400">Emails waiting</dt><dd class="text-2xl font-semibold">{{ $pendingDeliveries }}</dd></div>
    </dl>
</x-layouts.app>
