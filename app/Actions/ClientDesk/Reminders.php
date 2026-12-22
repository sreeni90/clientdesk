<?php

namespace App\Actions\ClientDesk;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Follow-ups. Dates and times are entered in the owner's own time zone and
 * stored in UTC, so "today" on the Today screen is the owner's today.
 * Nothing here needs cron: the Today screen reads due follow-ups directly.
 */
class Reminders
{
    public function schedule(User $actor, Contact $contact, array $data): Reminder
    {
        $workspace = $contact->workspace;
        $ownerId = $actor->getKey();
        if (($data['owner_id'] ?? null) && $workspace->roleOf($actor)?->atLeast(Role::Manager)) {
            $ownerId = (int) $data['owner_id'];
            if (! $workspace->hasActiveMember($ownerId)) {
                throw ValidationException::withMessages(['owner_id' => 'Choose an active member of this workspace.']);
            }
        }
        $owner = User::query()->findOrFail($ownerId);

        $dealId = null;
        if (! empty($data['deal_id'])) {
            $deal = $contact->deals()->whereKey((int) $data['deal_id'])->first();
            if (! $deal || ! $actor->can('view', $deal)) {
                throw ValidationException::withMessages(['deal_id' => 'Choose a deal of this contact.']);
            }
            $dealId = $deal->getKey();
        }

        return Reminder::query()->create([
            'workspace_id' => $contact->workspace_id,
            'contact_id' => $contact->getKey(),
            'deal_id' => $dealId,
            'owner_id' => $ownerId,
            'title' => trim($data['title']),
            'due_at' => self::dueAt($data['due_date'], $data['due_time'] ?? null, $owner->timezone ?: 'UTC'),
        ]);
    }

    public function reschedule(User $actor, Reminder $reminder, string $date, ?string $time): Reminder
    {
        return DB::transaction(function () use ($reminder, $date, $time) {
            $reminder = Reminder::query()->whereKey($reminder->getKey())->lockForUpdate()->firstOrFail();
            if ($reminder->completed_at) {
                throw ValidationException::withMessages(['due_date' => 'This follow-up is already done.']);
            }
            $reminder->due_at = self::dueAt($date, $time, $reminder->timezone());
            $reminder->save();

            return $reminder;
        });
    }

    /** Marks a follow-up done once; repeating the request changes nothing. */
    public function complete(User $actor, Reminder $reminder): Reminder
    {
        return DB::transaction(function () use ($actor, $reminder) {
            $reminder = Reminder::query()->whereKey($reminder->getKey())->lockForUpdate()->firstOrFail();
            if ($reminder->completed_at) {
                return $reminder;
            }
            $reminder->completed_at = now();
            $reminder->completed_by = $actor->getKey();
            $reminder->save();

            Activity::query()->create([
                'workspace_id' => $reminder->workspace_id,
                'contact_id' => $reminder->contact_id,
                'deal_id' => $reminder->deal_id,
                'actor_id' => $actor->getKey(),
                'type' => 'follow_up',
                'note' => $reminder->title,
                'occurred_at' => now(),
            ]);

            return $reminder;
        });
    }

    /** A wall-clock date and time in the owner's zone, as a UTC instant. Default time 09:00. */
    public static function dueAt(string $date, ?string $time, string $timezone): CarbonImmutable
    {
        $time = $time ?: '09:00';
        $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $date.' '.$time, $timezone);
        if (! $local || $local->format('Y-m-d H:i') !== $date.' '.$time) {
            throw ValidationException::withMessages(['due_date' => 'Enter a real date and time.']);
        }

        return $local->utc();
    }

    /**
     * Open follow-ups that are due today or overdue, each judged in its own
     * owner's time zone. Grouped by owner, oldest first.
     *
     * @return array<int, array{owner: ?User, overdue: list<Reminder>, today: list<Reminder>}>
     */
    public static function today(Workspace $workspace, User $viewer, ?int $ownerFilter, int $limit = 300): array
    {
        $query = Reminder::query()->visibleTo($viewer, $workspace)
            ->whereNull('completed_at')
            // The latest "end of today" anywhere is 14 hours ahead of UTC.
            ->where('due_at', '<', now()->utc()->addDay()->endOfDay()->addHours(14))
            ->when($ownerFilter, fn ($q) => $q->where('owner_id', $ownerFilter))
            ->with(['owner', 'contact', 'deal'])
            ->orderBy('due_at')
            ->limit($limit);

        $groups = [];
        foreach ($query->get() as $reminder) {
            $tz = $reminder->timezone();
            $today = now()->timezone($tz)->toDateString();
            $day = $reminder->due_at->timezone($tz)->toDateString();
            if ($day > $today) {
                continue;
            }
            $key = (int) $reminder->owner_id;
            $groups[$key] ??= ['owner' => $reminder->owner, 'overdue' => [], 'today' => []];
            $groups[$key][$day < $today ? 'overdue' : 'today'][] = $reminder;
        }

        uasort($groups, fn ($a, $b) => strcmp((string) $a['owner']?->name, (string) $b['owner']?->name));

        return $groups;
    }
}
