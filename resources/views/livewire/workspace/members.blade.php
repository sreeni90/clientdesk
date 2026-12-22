<div class="grid gap-6">
    @if ($status)
        <div role="status" class="rounded-md border border-green-300 bg-green-50 p-3 text-sm text-green-900 dark:border-green-700 dark:bg-green-950 dark:text-green-100">{{ $status }}</div>
    @endif

    @if ($canManage)
        <form wire:submit="invite" class="card">
            <h2 class="mb-4 text-lg font-semibold">Invite someone</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="invite-email" class="block text-sm font-medium">Email</label>
                    <input id="invite-email" type="email" wire:model="email" class="field-input" required @error('email') aria-invalid="true" aria-describedby="invite-email-error" @enderror>
                    @error('email') <p id="invite-email-error" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="invite-role" class="block text-sm font-medium">Role</label>
                    <select id="invite-role" wire:model="role" class="field-input">
                        @foreach ($roles as $item)
                            <option value="{{ $item }}">{{ ucfirst($item) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <button type="submit" class="btn-primary mt-4">Send invitation</button>
        </form>
    @endif

    <section class="card overflow-x-auto" aria-labelledby="members-heading">
        <h2 id="members-heading" class="mb-4 text-lg font-semibold">People</h2>
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($memberships as $membership)
                @php($isOwner = $membership->user_id === $workspace->owner_user_id)
                <li class="flex flex-wrap items-center gap-3 py-3" wire:key="m-{{ $membership->id }}">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium break-words">{{ $membership->user->name }}</p>
                        <p class="text-sm break-all text-zinc-600 dark:text-zinc-400">{{ $membership->user->email }}</p>
                    </div>
                    @if ($isOwner)
                        <span class="text-sm font-semibold">Owner</span>
                    @elseif ($canManage)
                        <label class="sr-only" for="role-{{ $membership->id }}">Role for {{ $membership->user->name }}</label>
                        <select id="role-{{ $membership->id }}" class="field-input w-auto" wire:change="changeRole({{ $membership->id }}, $event.target.value)">
                            @foreach ($roles as $item)
                                <option value="{{ $item }}" @selected($membership->role === $item)>{{ ucfirst($item) }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="btn-secondary" wire:click="revoke({{ $membership->id }})" wire:confirm="Remove {{ $membership->user->name }} from this workspace?">Remove</button>
                    @else
                        <span class="text-sm">{{ ucfirst($membership->role) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    @if ($canManage && $invitations->isNotEmpty())
        <section class="card" aria-labelledby="invitations-heading">
            <h2 id="invitations-heading" class="mb-4 text-lg font-semibold">Pending invitations</h2>
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($invitations as $invitation)
                    @php($delivery = $deliveries->get($invitation->id))
                    <li class="flex flex-wrap items-center gap-3 py-3" wire:key="i-{{ $invitation->id }}">
                        <div class="min-w-0 flex-1">
                            <p class="font-medium break-all">{{ $invitation->email }}</p>
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                {{ ucfirst($invitation->role) }} · expires {{ $invitation->expires_at->toFormattedDateString() }}
                                @if ($delivery && in_array($delivery->state, $outstanding, true))
                                    · <span class="font-semibold text-amber-800 dark:text-amber-200">Email not sent yet{{ $delivery->last_error_code ? ' ('.$delivery->last_error_code.')' : '' }}</span>
                                @elseif ($delivery && $delivery->state === 'sent')
                                    · Email sent
                                @endif
                            </p>
                        </div>
                        @if ($delivery && in_array($delivery->state, ['pending', 'failed'], true))
                            <form method="POST" action="{{ route('deliveries.retry', [$workspace->slug, $delivery->id]) }}">
                                @csrf
                                <button class="btn-secondary">Retry email</button>
                            </form>
                        @endif
                        <button type="button" class="btn-secondary" wire:click="revokeInvitation({{ $invitation->id }})">Cancel invitation</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
