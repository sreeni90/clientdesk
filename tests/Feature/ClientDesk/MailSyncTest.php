<?php

namespace Tests\Feature\ClientDesk;

use App\Models\Activity;
use App\Models\MailAccount;
use App\Models\SyncedEmail;
use App\Support\ClientDesk\Mail\HostGuard;
use App\Support\ClientDesk\Mail\MailSyncException;
use App\Support\ClientDesk\MailSync;
use App\Support\Scheduler;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsClientDesk;
use Tests\Concerns\FakesMailbox;
use Tests\TestCase;

/** Email sync: what is copied, what is never stored, and how runs resume. */
class MailSyncTest extends TestCase
{
    use BuildsClientDesk;
    use FakesMailbox;

    private function sync(MailAccount $account): ?array
    {
        return app(MailSync::class)->run($account->fresh());
    }

    public function test_an_email_from_a_team_member_is_copied_to_each_contact_it_went_to(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws, ['email' => 'sam@studio.example']);
        $avery = $this->contactFor($ws, $sam, 'Avery Example', 'avery@example.com');
        $casey = $this->contactFor($ws, $sam, 'Casey Placeholder', 'casey@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('Sam <SAM@studio.example>', 'Avery <Avery@Example.com>, "Lee, Not A Contact" <lee@elsewhere.example>',
            'Proposal for the website', "Hi Avery,\n\nThe proposal is attached.\n\n> earlier quoted text\n\n-- \nSam, Example Studio", ['Cc' => 'casey@example.com']));

        $result = $this->sync($account);

        $this->assertSame(['copied' => 1, 'skipped' => 0, 'more' => false], $result);
        $email = SyncedEmail::query()->sole();
        $this->assertSame('out', $email->direction);
        $this->assertSame('sam@studio.example', $email->from_address);
        $activities = Activity::query()->where('type', 'email')->orderBy('contact_id')->get();
        $this->assertEqualsCanonicalizing([$avery->id, $casey->id], $activities->pluck('contact_id')->all());
        $note = $activities->first()->note;
        $this->assertStringStartsWith('Email sent: Proposal for the website', $note);
        $this->assertStringContainsString('The proposal is attached.', $note);
        $this->assertStringNotContainsString('earlier quoted text', $note);
        $this->assertStringNotContainsString('Example Studio', $note);
        $this->assertSame($sam->id, $activities->first()->actor_id);
        $this->assertSame('2026-12-21 10:15:00', $activities->first()->occurred_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, $account->fresh()->matched_count);
        $this->assertSame(1, $account->fresh()->last_uid);
    }

    public function test_an_email_from_a_contact_is_copied_to_that_contact_only(): void
    {
        $ws = $this->crm();
        $avery = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $casey = $this->contactFor($ws, $ws->owner, 'Casey Placeholder', 'casey@example.com');
        $account = $this->mailAccount($ws);
        $this->fakeMailbox()->add($this->email('=?UTF-8?B?QXZlcnkgw4l4YW1wbGU=?= <avery@example.com>', 'sales@example.com', '=?UTF-8?Q?Re:_Caf=C3=A9_menu?=', 'Looks good to me.', ['Cc' => 'casey@example.com']));

        $this->sync($account);

        $activity = Activity::query()->where('type', 'email')->sole();
        $this->assertSame($avery->id, $activity->contact_id);
        $this->assertNull($activity->actor_id);
        $this->assertSame('Email sync', $activity->actorLabel());
        $this->assertStringStartsWith('Email received: Re: Café menu', $activity->note);
        $this->assertSame(0, Activity::query()->where('contact_id', $casey->id)->where('type', 'email')->count());
    }

    public function test_mail_that_matches_no_contact_is_read_past_and_stored_nowhere(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('newsletter@shop.example', 'sales@example.com', 'Big sale', 'Buy now'));
        // A stranger who only names a contact in the display name is not that contact.
        $box->add($this->email('"avery@example.com" <stranger@elsewhere.example>', 'sales@example.com', 'Hello', 'Hi'));
        $box->add($this->email('stranger@elsewhere.example', 'avery@example.com', 'Copied to a contact', 'Hi'));

        $this->assertSame(['copied' => 0, 'skipped' => 3, 'more' => false], $this->sync($account));
        $this->assertSame(0, SyncedEmail::query()->count());
        $this->assertSame(0, Activity::query()->where('type', 'email')->count());
        $this->assertSame(3, $account->fresh()->last_uid);
    }

    public function test_a_contact_who_opted_out_is_not_copied(): void
    {
        $ws = $this->crm();
        $avery = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $this->fakeMailbox()->add($this->email('avery@example.com', 'sales@example.com', 'Please stop tracking me', 'Thanks'));

        $this->actingAs($ws->owner)->put($this->ws($ws, '/contacts/'.$avery->id.'/email-sync'), ['email_sync' => '0'])->assertRedirect();
        $this->assertFalse($avery->fresh()->email_sync);
        $this->sync($account);

        $this->assertSame(0, SyncedEmail::query()->count());
    }

    public function test_the_same_message_is_copied_once_and_a_later_run_resumes(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $raw = $this->email('avery@example.com', 'sales@example.com', 'Question', 'When can we talk?');
        $box->add($raw);
        $box->add($raw); // the same Message-ID in the folder twice

        $this->assertSame(1, $this->sync($account)['copied']);
        $this->assertSame(['copied' => 0, 'skipped' => 0, 'more' => false], $this->sync($account));

        $box->add($this->email('avery@example.com', 'sales@example.com', 'Follow-up', 'Any news?'));
        $this->assertSame(1, $this->sync($account)['copied']);
        $this->assertSame(2, SyncedEmail::query()->count());
        $this->assertSame(3, $box->fetches, 'Each message is read once.');
    }

    public function test_a_run_reads_a_bounded_batch(): void
    {
        config(['clientdesk.mail_sync.batch_size' => 2]);
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        foreach (range(1, 5) as $i) {
            $box->add($this->email('avery@example.com', 'sales@example.com', 'Note '.$i, 'Text '.$i));
        }

        $this->assertSame(['copied' => 2, 'skipped' => 0, 'more' => true], $this->sync($account));
        $this->assertSame(['copied' => 2, 'skipped' => 0, 'more' => true], $this->sync($account));
        $this->assertSame(['copied' => 1, 'skipped' => 0, 'more' => false], $this->sync($account));
        $this->assertSame(5, SyncedEmail::query()->count());
    }

    public function test_the_first_run_looks_back_only_at_recent_messages(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('avery@example.com', 'sales@example.com', 'Ancient', 'Old'), 10);
        foreach (range(1, MailSync::FIRST_LOOK_BACK) as $i) {
            $box->add($this->email('noise'.$i.'@shop.example', 'sales@example.com', 'Noise '.$i, 'x'), 100 + $i);
        }
        config(['clientdesk.mail_sync.batch_size' => 500]);

        $this->sync($account);
        $this->assertSame(0, SyncedEmail::query()->count(), 'The message older than the look-back is left alone.');
        $this->assertSame(100 + MailSync::FIRST_LOOK_BACK, $account->fresh()->last_uid);
    }

    public function test_a_renumbered_folder_is_read_again_without_duplicates(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('avery@example.com', 'sales@example.com', 'One', '1'));
        $this->sync($account);

        // The server rebuilt the folder: new UIDVALIDITY, same message under a new UID, plus a new one.
        $box->uidvalidity = 2;
        $old = $box->messages[1];
        $box->messages = [];
        $box->add($old, 1);
        $box->add($this->email('avery@example.com', 'sales@example.com', 'Two', '2'), 2);

        $this->assertSame(1, $this->sync($account)['copied']);
        $this->assertSame(2, SyncedEmail::query()->count());
        $this->assertSame(2, $account->fresh()->uidvalidity);
    }

    public function test_a_message_over_the_size_limit_is_logged_by_subject_only(): void
    {
        config(['clientdesk.mail_sync.max_message_bytes' => 500]);
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('avery@example.com', 'sales@example.com', 'Huge scan', str_repeat('A secret line. ', 100)));

        $this->sync($account);

        $note = Activity::query()->where('type', 'email')->sole()->note;
        $this->assertStringContainsString('Huge scan', $note);
        $this->assertStringContainsString('only its subject was copied', $note);
        $this->assertStringNotContainsString('secret', $note);
        $this->assertSame(0, $box->fetches);
        $this->assertSame(1, $box->headerFetches);
    }

    public function test_two_runs_never_overlap(): void
    {
        $ws = $this->crm();
        $account = $this->mailAccount($ws);
        $this->fakeMailbox();
        MailAccount::query()->whereKey($account->id)->update(['lease_until' => now()->addMinute()]);

        $this->assertNull($this->sync($account));
        $this->assertSame(0, $this->mailbox->connections);

        // An expired lease (a run that died) does not block the next one.
        $this->travel(2)->minutes();
        $this->assertNotNull($this->sync($account));
        $this->assertNull($account->fresh()->lease_until);
    }

    public function test_a_failure_is_recorded_and_releases_the_lease(): void
    {
        $ws = $this->crm();
        $account = $this->mailAccount($ws);
        $this->fakeMailbox()->failWith = 'login_failed';

        try {
            $this->sync($account);
            $this->fail('The sync should fail.');
        } catch (MailSyncException $e) {
            $this->assertSame('login_failed', $e->reason);
        }

        $account->refresh();
        $this->assertSame('login_failed', $account->last_error);
        $this->assertNull($account->lease_until);
        $this->assertNull($account->last_synced_at);
        $this->actingAs($ws->owner)->get($this->ws($ws, '/connections'))->assertOk()
            ->assertSee('refused the username or password')->assertDontSee('app-password-1');
    }

    public function test_copied_text_is_removed_after_the_retention_period(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws, ['retention_days' => 30]);
        $this->fakeMailbox()->add($this->email('avery@example.com', 'sales@example.com', 'Budget', 'Our budget is 40k.', ['Date' => now()->subDays(10)->toRfc2822String()]));
        $this->sync($account);
        $this->assertStringContainsString('40k', Activity::query()->where('type', 'email')->sole()->note);

        $this->travel(21)->days();
        $this->artisan('clientdesk:sync-mail')->assertSuccessful();

        $note = Activity::query()->where('type', 'email')->sole()->note;
        $this->assertStringContainsString('Email received: Budget', $note);
        $this->assertStringContainsString('removed after 30 days', $note);
        $this->assertStringNotContainsString('40k', $note);
        $this->assertNotNull(SyncedEmail::query()->sole()->text_removed_at);
    }

    public function test_without_cron_opening_today_syncs_after_the_page_is_sent(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        $box->add($this->email('avery@example.com', 'sales@example.com', 'Hello', 'Hi'));

        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertOk();
        $this->assertSame(1, SyncedEmail::query()->count());

        // Not again until it is stale.
        $box->add($this->email('avery@example.com', 'sales@example.com', 'Again', 'Hi'));
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts'))->assertOk();
        $this->assertSame(1, $box->connections);
        $this->travel(config('clientdesk.mail_sync.stale_minutes') + 1)->minutes();
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts'))->assertOk();
        $this->assertSame(2, SyncedEmail::query()->count());
    }

    public function test_with_cron_running_page_visits_do_not_sync(): void
    {
        $ws = $this->crm();
        $this->mailAccount($ws);
        $box = $this->fakeMailbox();
        Scheduler::beat();

        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertOk();
        $this->assertSame(0, $box->connections);
    }

    public function test_a_failing_background_sync_never_breaks_the_page(): void
    {
        $ws = $this->crm();
        $account = $this->mailAccount($ws);
        $this->fakeMailbox()->failWith = 'connect_failed';

        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertOk();
        $this->assertSame('connect_failed', $account->fresh()->last_error);
    }

    public function test_only_managers_set_up_sync_and_the_password_is_kept_encrypted(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $manager = $this->manager($ws);
        $form = ['host' => 'imap.example.com', 'port' => 993, 'security' => 'ssl', 'username' => 'sales@example.com', 'password' => 'app-password-1', 'folder' => 'INBOX', 'retention_days' => 365, 'enabled' => '1'];

        $this->actingAs($sam)->put($this->ws($ws, '/connections/mail'), $form)->assertForbidden();
        $this->actingAs($sam)->post($this->ws($ws, '/connections/mail/sync'))->assertForbidden();

        $this->actingAs($manager)->put($this->ws($ws, '/connections/mail'), [...$form, 'password' => ''])->assertSessionHasErrors('password', null, 'mail');
        $this->actingAs($manager)->put($this->ws($ws, '/connections/mail'), $form)->assertRedirect();
        $raw = DB::table('mail_accounts')->value('password_encrypted');
        $this->assertNotSame('app-password-1', $raw);
        $this->assertStringNotContainsString('app-password-1', $raw);

        // An empty password on edit keeps the saved one.
        $this->actingAs($manager)->put($this->ws($ws, '/connections/mail'), [...$form, 'password' => '', 'retention_days' => 90])->assertRedirect();
        $account = MailAccount::query()->sole();
        $this->assertSame('app-password-1', $account->password_encrypted);
        $this->assertSame(90, $account->retention_days);
        $this->actingAs($manager)->get($this->ws($ws, '/connections'))->assertOk()->assertDontSee('app-password-1');

        $this->actingAs($manager)->delete($this->ws($ws, '/connections/mail'))->assertRedirect();
        $this->assertSame(0, MailAccount::query()->count());
    }

    public function test_sync_now_and_test_connection_report_back(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->mailAccount($ws);
        $this->fakeMailbox()->add($this->email('avery@example.com', 'sales@example.com', 'Hello', 'Hi'));

        $this->actingAs($ws->owner)->post($this->ws($ws, '/connections/mail/test'))->assertSessionHas('status', 'Connected. The folder holds 1 message.');
        $this->assertSame(0, SyncedEmail::query()->count(), 'A test copies nothing.');
        $this->actingAs($ws->owner)->post($this->ws($ws, '/connections/mail/sync'))->assertSessionHas('status', 'Sync done: 1 email copied to timelines.');

        $this->mailbox->failWith = 'folder_missing';
        $this->actingAs($ws->owner)->post($this->ws($ws, '/connections/mail/test'))->assertSessionHasErrors('host', null, 'mail');
    }

    public function test_changing_the_mailbox_starts_from_a_new_position(): void
    {
        $ws = $this->crm();
        $account = $this->mailAccount($ws);
        MailAccount::query()->whereKey($account->id)->update(['uidvalidity' => 5, 'last_uid' => 900]);
        $form = ['host' => 'imap.other.example', 'port' => 993, 'security' => 'ssl', 'username' => 'sales@example.com', 'password' => '', 'folder' => 'INBOX', 'retention_days' => 365, 'enabled' => '1'];

        $this->actingAs($ws->owner)->put($this->ws($ws, '/connections/mail'), $form)->assertRedirect();
        $account->refresh();
        $this->assertNull($account->uidvalidity);
        $this->assertSame(0, $account->last_uid);
    }

    public function test_one_workspace_never_copies_into_another(): void
    {
        $a = $this->crm();
        $b = $this->crm();
        $this->contactFor($b, $b->owner, 'Avery Example', 'avery@example.com');
        $account = $this->mailAccount($a);
        $this->fakeMailbox()->add($this->email('avery@example.com', 'sales@example.com', 'Hello', 'Hi'));

        $this->sync($account);
        $this->assertSame(0, Activity::query()->where('type', 'email')->count());
        $this->assertSame(0, SyncedEmail::query()->count());
    }

    public function test_an_installation_can_switch_sync_off(): void
    {
        config(['clientdesk.mail_sync.enabled' => false]);
        $ws = $this->crm();
        $account = $this->mailAccount($ws);
        $this->fakeMailbox();

        $this->expectException(MailSyncException::class);
        $this->sync($account);
    }

    public function test_mail_servers_on_private_addresses_are_refused_unless_allowed(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '192.168.1.10', '169.254.169.254', '::1'] as $host) {
            try {
                HostGuard::check($host);
                $this->fail("$host should be refused");
            } catch (MailSyncException $e) {
                $this->assertSame('private_host', $e->reason);
            }
        }

        HostGuard::check('93.184.215.14');
        config(['clientdesk.mail_sync.allow_private_hosts' => true]);
        HostGuard::check('127.0.0.1');
        $this->assertTrue(true);
    }
}
