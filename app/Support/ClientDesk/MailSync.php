<?php

namespace App\Support\ClientDesk;

use App\Models\Activity;
use App\Models\Contact;
use App\Models\MailAccount;
use App\Models\SyncedEmail;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientDesk\Mail\EmailMessage;
use App\Support\ClientDesk\Mail\MailboxClient;
use App\Support\ClientDesk\Mail\MailboxConnector;
use App\Support\ClientDesk\Mail\MailSyncException;
use App\Support\Scheduler;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Copies emails between the team and their contacts into contact timelines.
 *
 * Only messages sent from a team member to a contact, or from a contact, are
 * copied, and only their subject and a short text excerpt; everything else in
 * the mailbox is read past and stored nowhere. A run reads a bounded batch,
 * holds a lease so two runs never overlap, and moves a cursor forward one
 * message at a time, so a failure part-way resumes where it stopped. The
 * Message-ID keeps a message from being copied twice.
 */
class MailSync
{
    /** On the first run (or when the mailbox was rebuilt), look back this many messages. */
    public const FIRST_LOOK_BACK = 200;

    public function __construct(private MailboxConnector $connector) {}

    public static function available(): bool
    {
        return (bool) config('clientdesk.mail_sync.enabled');
    }

    /**
     * Runs one batch. Returns counts, or null when another run holds the lease.
     *
     * @return array{copied: int, skipped: int, more: bool}|null
     */
    public function run(MailAccount $account): ?array
    {
        if (! self::available()) {
            throw new MailSyncException('disabled');
        }
        if (! $this->claim($account)) {
            return null;
        }

        $account->refresh();
        $client = null;
        $result = ['copied' => 0, 'skipped' => 0, 'more' => false];

        try {
            $client = $this->connector->connect($account);
            $state = $client->open($account->folder);
            $this->resetCursorIfNeeded($account, $client, $state);

            $batch = max(1, (int) config('clientdesk.mail_sync.batch_size'));
            $uids = $client->uidsAfter($account->last_uid);
            $result['more'] = count($uids) > $batch;

            foreach (array_slice($uids, 0, $batch) as $uid) {
                try {
                    $copied = $this->copy($account, $client, $uid, $state['uidvalidity']);
                } catch (MailSyncException $e) {
                    // One unreadable message is passed over so it cannot block the mailbox;
                    // a broken connection fails the next command and stops the run.
                    if ($e->reason !== 'protocol') {
                        throw $e;
                    }
                    $copied = false;
                }
                $copied ? $result['copied']++ : $result['skipped']++;
                // The cursor moves after each message, so a failure resumes here.
                MailAccount::query()->whereKey($account->getKey())->update(['last_uid' => $uid, 'lease_until' => now()->addSeconds(120)]);
                $account->last_uid = $uid;
            }

            MailAccount::query()->whereKey($account->getKey())->update([
                'last_synced_at' => now(),
                'last_attempt_at' => now(),
                'last_error' => null,
                'matched_count' => DB::raw('matched_count + '.(int) $result['copied']),
            ]);
        } catch (\Throwable $e) {
            $reason = $e instanceof MailSyncException ? $e->reason : 'unexpected';
            if (! $e instanceof MailSyncException) {
                report($e);
            }
            Log::warning('Email sync failed', ['workspace_id' => $account->workspace_id, 'reason' => $reason]);
            MailAccount::query()->whereKey($account->getKey())->update(['last_attempt_at' => now(), 'last_error' => $reason]);
            $account->refresh();
            $this->release($account);

            throw $e instanceof MailSyncException ? $e : new MailSyncException('unexpected');
        } finally {
            $client?->close();
        }

        $this->purge($account);
        $this->release($account);
        $account->refresh();

        return $result;
    }

    /** Connects, signs in and opens the folder without copying anything. */
    public function test(MailAccount $account): array
    {
        if (! self::available()) {
            throw new MailSyncException('disabled');
        }
        $client = $this->connector->connect($account);
        try {
            return $client->open($account->folder);
        } finally {
            $client->close();
        }
    }

    /**
     * Without cron, a visit to Today or Contacts runs a sync after the page
     * has been sent, when the last one is old enough. With cron running,
     * the scheduled command does the work and visits never trigger it.
     */
    public static function afterResponseIfStale(Workspace $workspace): void
    {
        if (! self::available() || Scheduler::isRunning() || ! self::isStale($workspace->mailAccount)) {
            return;
        }

        $accountId = $workspace->mailAccount->getKey();
        app()->terminating(function () use ($accountId) {
            // Checked again: by now another visit may have run it.
            $account = MailAccount::query()->find($accountId);
            if (! self::isStale($account)) {
                return;
            }
            try {
                app(self::class)->run($account);
            } catch (\Throwable) {
                // Recorded on the account and shown on the Portal and email page.
            }
        });
    }

    private static function isStale(?MailAccount $account): bool
    {
        $stale = now()->subMinutes((int) config('clientdesk.mail_sync.stale_minutes'));

        return (bool) $account?->enabled
            && (! $account->last_attempt_at || $account->last_attempt_at->lte($stale))
            && (! $account->lease_until || $account->lease_until->isPast());
    }

    /**
     * Removes copied email text older than the account's retention period.
     * The timeline keeps a line with the subject, so the history still shows
     * that an email was exchanged.
     */
    public function purge(MailAccount $account, int $limit = 500): int
    {
        if ($account->retention_days < 1) {
            return 0;
        }

        $old = SyncedEmail::query()
            ->where('workspace_id', $account->workspace_id)
            ->whereNull('text_removed_at')
            ->where('sent_at', '<', now()->subDays($account->retention_days))
            ->limit($limit)
            ->get();

        foreach ($old as $email) {
            DB::transaction(function () use ($email, $account) {
                Activity::query()->where('synced_email_id', $email->getKey())->update([
                    'note' => self::note($email->direction, $email->subject, '(The email text was removed after '.$account->retention_days.' days.)'),
                    'updated_at' => now(),
                ]);
                $email->forceFill(['text_removed_at' => now()])->save();
            });
        }

        return $old->count();
    }

    public static function note(string $direction, string $subject, string $text): string
    {
        $head = ($direction === 'out' ? 'Email sent: ' : 'Email received: ').$subject;

        return trim($head."\n\n".$text);
    }

    private function copy(MailAccount $account, MailboxClient $client, int $uid, int $uidvalidity): bool
    {
        $tooLarge = $client->size($uid) > (int) config('clientdesk.mail_sync.max_message_bytes');
        $message = EmailMessage::parse($tooLarge ? $client->fetchHeader($uid) : $client->fetch($uid));

        $from = $message->from();
        if (! $from) {
            return false;
        }

        $workspace = $account->workspace;
        $members = User::query()
            ->whereIn('id', $workspace->memberships()->active()->select('user_id'))
            ->get()
            ->keyBy(fn (User $user) => User::normalizeEmail($user->email));

        $sender = $members->get($from);
        if ($sender) {
            // Sent by the team: copy it to each contact it went to.
            $direction = 'out';
            $addresses = array_diff($message->recipients(), $members->keys()->all());
        } else {
            // Received: copy it only to the contact who sent it.
            $direction = 'in';
            $addresses = [$from];
        }

        $contacts = $addresses === [] ? collect() : Contact::query()
            ->where('workspace_id', $workspace->getKey())
            ->whereIn('normalized_email', $addresses)
            ->where('email_sync', true)
            ->get();

        if ($contacts->isEmpty()) {
            return false;
        }

        $key = hash('sha256', $message->messageId() ?? 'uid:'.$account->folder.':'.$uidvalidity.':'.$uid);
        if (SyncedEmail::query()->where('workspace_id', $workspace->getKey())->where('message_key', $key)->exists()) {
            return false;
        }

        $sentAt = $message->date();
        $sentAt = $sentAt && $sentAt->lte(now()) ? $sentAt : CarbonImmutable::now();
        $text = $tooLarge
            ? '(This email was larger than the size limit, so only its subject was copied.)'
            : $message->excerpt((int) config('clientdesk.mail_sync.excerpt_chars'));

        try {
            DB::transaction(function () use ($workspace, $key, $direction, $message, $from, $sentAt, $contacts, $sender, $text) {
                $email = SyncedEmail::query()->create([
                    'workspace_id' => $workspace->getKey(),
                    'message_key' => $key,
                    'direction' => $direction,
                    'subject' => mb_substr($message->subject(), 0, 250),
                    'from_address' => mb_substr($from, 0, 254),
                    'sent_at' => $sentAt,
                ]);

                foreach ($contacts as $contact) {
                    Activity::query()->create([
                        'workspace_id' => $workspace->getKey(),
                        'contact_id' => $contact->getKey(),
                        'synced_email_id' => $email->getKey(),
                        'actor_id' => $sender?->getKey(),
                        'type' => 'email',
                        'note' => self::note($direction, $email->subject, $text),
                        'occurred_at' => $sentAt,
                    ]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false; // copied by another run a moment ago
        }

        return true;
    }

    /** @param array{uidvalidity: int, uidnext: int, exists: int} $state */
    private function resetCursorIfNeeded(MailAccount $account, MailboxClient $client, array $state): void
    {
        if ($account->uidvalidity !== null && $account->uidvalidity === $state['uidvalidity']) {
            return;
        }

        // A first run, or the server renumbered the folder: start just before
        // the most recent messages. Already-copied messages are skipped by their Message-ID.
        $all = $client->uidsAfter(0);
        $recent = array_slice($all, -self::FIRST_LOOK_BACK);
        $cursor = $recent === [] ? 0 : $recent[0] - 1;

        MailAccount::query()->whereKey($account->getKey())->update(['uidvalidity' => $state['uidvalidity'], 'last_uid' => $cursor]);
        $account->uidvalidity = $state['uidvalidity'];
        $account->last_uid = $cursor;
    }

    private function claim(MailAccount $account): bool
    {
        return MailAccount::query()
            ->whereKey($account->getKey())
            ->where(fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', now()))
            ->update(['lease_until' => now()->addSeconds(120), 'last_attempt_at' => now()]) === 1;
    }

    private function release(MailAccount $account): void
    {
        MailAccount::query()->whereKey($account->getKey())->update(['lease_until' => null]);
    }
}
