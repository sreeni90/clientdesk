<?php

use App\Actions\ClientDesk\Imports;
use App\Actions\ClientDesk\PortalAccounts;
use App\Models\Invitation;
use App\Models\MailAccount;
use App\Support\ClientDesk\Mail\MailSyncException;
use App\Support\ClientDesk\MailSync;
use App\Support\Outbox;
use App\Support\Scheduler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('deliveries:retry {--limit=}', function () {
    $count = Outbox::retryDue($this->option('limit') ? (int) $this->option('limit') : null);
    $this->info("Processed {$count} due deliveries.");
})->purpose('Retry outbox emails that are due, in a bounded batch');

Artisan::command('starter:heartbeat', function () {
    Scheduler::beat();
})->purpose('Record that the scheduler ran');

Artisan::command('invitations:purge {--days=30}', function () {
    // Access control never waits for this job: expiry is checked on every request.
    $count = Invitation::query()
        ->where(fn ($q) => $q->where('expires_at', '<', now()->subDays((int) $this->option('days')))
            ->orWhere('revoked_at', '<', now()->subDays((int) $this->option('days'))))
        ->whereNull('accepted_at')
        ->delete();
    $this->info("Removed {$count} expired or revoked invitations.");
})->purpose('Remove old expired and revoked invitations');

Artisan::command('clientdesk:prune-imports', function () {
    // Previews also expire on every request that touches them; this only clears the files sooner.
    $count = app(Imports::class)->prune(500);
    $this->info("Expired {$count} import previews.");
})->purpose('Expire old import previews and delete their temporary files');

Artisan::command('clientdesk:sync-mail', function () {
    $sync = app(MailSync::class);
    if (! MailSync::available()) {
        $this->info('Email sync is switched off for this installation.');

        return;
    }
    foreach (MailAccount::query()->get() as $account) {
        // Retention applies even to a mailbox whose sync is turned off.
        $sync->purge($account);
        if (! $account->enabled) {
            continue;
        }
        try {
            $result = $sync->run($account);
            $this->info($result === null
                ? "Workspace {$account->workspace_id}: a sync is already running."
                : "Workspace {$account->workspace_id}: {$result['copied']} copied, {$result['skipped']} passed over.");
        } catch (MailSyncException $e) {
            $this->warn("Workspace {$account->workspace_id}: {$e->reason}");
        }
    }
})->purpose('Copy new emails with contacts into their timelines');

Artisan::command('clientdesk:prune-portal-links', function () {
    // Links are checked on every use; this only clears old rows.
    $count = app(PortalAccounts::class)->prune();
    $this->info("Removed {$count} old portal sign-in links.");
})->purpose('Remove used and expired portal sign-in links');

Schedule::command('starter:heartbeat')->everyMinute();
Schedule::command('deliveries:retry')->everyMinute()->withoutOverlapping(10);
Schedule::command('invitations:purge')->daily();
Schedule::command('clientdesk:prune-imports')->hourly();
Schedule::command('clientdesk:prune-portal-links')->hourly();
Schedule::command('clientdesk:sync-mail')->everyFiveMinutes()->withoutOverlapping(10);
