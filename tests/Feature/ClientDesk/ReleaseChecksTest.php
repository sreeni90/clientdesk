<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\PortalAccounts;
use App\Actions\ClientDesk\Reminders;
use App\Enums\Role;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\Deal;
use App\Models\Import;
use App\Models\MailAccount;
use App\Models\Membership;
use App\Models\SyncedEmail;
use App\Support\Backup;
use App\Support\ClientDesk\Pipelines;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** Shared release cases S-T03, S-T04, S-T06, S-T07 and S-T09 on ClientDesk's own data. */
class ReleaseChecksTest extends TestCase
{
    use BuildsClientDesk;

    /** S-T04: hidden fields cannot set state, ownership, keys or workspace. */
    public function test_s_t04_extra_fields_are_ignored(): void
    {
        $ws = $this->crm();
        $other = $this->crm();
        $sam = $this->salesperson($ws);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts'), [
            'name' => 'Avery', 'email' => 'avery@example.com',
            'workspace_id' => $other->id, 'lead_state' => 'qualified', 'normalized_email' => 'x@example.com',
            'owner_id' => $ws->owner_user_id, 'role' => 'manager', 'id' => 999,
        ])->assertRedirect();
        $contact = Contact::query()->sole();
        $this->assertSame([$ws->id, 'new', 'avery@example.com', $sam->id], [$contact->workspace_id, $contact->lead_state, $contact->normalized_email, $contact->owner_id]);
        $this->assertSame(Role::Member->value, Membership::query()->where('user_id', $sam->id)->value('role'));

        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/qualify'), [
            'deal_title' => 'Deal', 'stage_id' => Pipelines::for($ws)->wonStage()->id, 'conversion_key' => 'forged', 'closed_at' => now(), 'workspace_id' => $other->id,
        ])->assertRedirect();
        $deal = Deal::query()->sole();
        $this->assertSame(['contact:'.$contact->id, $ws->id, null], [$deal->conversion_key, $deal->workspace_id, $deal->closed_at]);
        $this->assertTrue($deal->stage->isOpen());

        $this->actingAs($sam)->put($this->ws($ws, '/deals/'.$deal->id), ['title' => 'Deal', 'amount' => '5', 'stage_id' => Pipelines::for($ws)->wonStage()->id, 'lost_reason' => 'x'])->assertRedirect();
        $this->assertTrue($deal->refresh()->stage->isOpen());

        $this->actingAs($sam)->post($this->ws($ws, '/companies'), ['name' => 'Co', 'workspace_id' => $other->id, 'owner_id' => $ws->owner_user_id])->assertRedirect();
        $company = Company::query()->sole();
        $this->assertSame([$ws->id, $sam->id], [$company->workspace_id, $company->owner_id]);
    }

    /** S-T03: a removed member's open screen fails on the next request. */
    public function test_s_t03_a_removed_member_cannot_act_from_an_open_screen(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam);
        $reminder = app(Reminders::class)->schedule($sam, $contact, ['title' => 'Call', 'due_date' => now()->toDateString()]);
        $this->actingAs($sam)->get($this->ws($ws, '/today'))->assertOk();

        $ws->memberships()->where('user_id', $sam->id)->update(['revoked_at' => now()]);

        $this->actingAs($sam)->post($this->ws($ws, '/reminders/'.$reminder->id.'/complete'))->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/qualify'))->assertNotFound();
        $this->assertNull($reminder->refresh()->completed_at);
        $this->assertSame(0, Deal::query()->count());
    }

    /** S-T07: the import takes CSV only and keeps the upload outside the public folder. */
    public function test_s_t07_only_csv_is_accepted_and_the_upload_is_private(): void
    {
        $ws = $this->crm();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv("<?php echo 1;\n", 'contacts.php')])->assertSessionHasErrors('file');
        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv("\x89PNG\r\n\x1a\n\0\0", 'contacts.csv')])->assertSessionHasErrors('file');

        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv("name,email\nA,a@example.com\n")])->assertRedirect();
        $path = Import::query()->sole()->source_path;
        $this->assertMatchesRegularExpression('#^workspaces/\d+/imports/[A-Za-z0-9]{40}\.csv$#', $path);
        $this->assertStringNotContainsString('contacts', $path, 'The stored name never comes from the upload.');
        $this->assertFileDoesNotExist(public_path($path));
        $this->get('/storage/'.$path)->assertNotFound();
    }

    /** S-T09: ClientDesk tables are in the backup and come back with the same counts. */
    public function test_s_t09_crm_data_survives_backup_and_restore(): void
    {
        $default = config('database.default');
        if ($default === 'sqlite') {
            $file = $this->privateRoot.'/restore.sqlite';
            touch($file);
            config(['database.connections.restore_target' => array_merge(config('database.connections.sqlite'), ['database' => $file])]);
        } elseif ($database = getenv('RESTORE_TEST_DB_DATABASE')) {
            config(['database.connections.restore_target' => array_merge(config('database.connections.'.$default), ['database' => $database])]);
            Schema::connection('restore_target')->dropAllTables();
        } else {
            $this->markTestSkipped('Set RESTORE_TEST_DB_DATABASE to an empty database on the same server.');
        }

        $ws = $this->crm();
        $this->artisan('clientdesk:demo', ['workspace' => $ws->slug])->assertSuccessful();
        // 0.2.0 tables: portal settings and access, and a mailbox with one copied email.
        Mail::fake();
        CrmSetting::for($ws)->forceFill(['portal_enabled' => true])->save();
        $contact = $ws->contacts()->firstOrFail();
        app(PortalAccounts::class)->grant($ws->owner, $contact);
        $account = new MailAccount;
        $account->forceFill(['host' => 'imap.example.com', 'username' => 'sales@example.com', 'password_encrypted' => 'app-password-1']);
        $account->workspace_id = $ws->id;
        $account->save();
        SyncedEmail::query()->create(['workspace_id' => $ws->id, 'message_key' => str_repeat('a', 64), 'direction' => 'in', 'subject' => 'Hello', 'from_address' => $contact->normalized_email, 'sent_at' => now()]);

        $zip = $this->privateRoot.'/crm-backup.zip';
        $result = Backup::create($zip, 'backup-pass-123');
        foreach (['companies', 'contacts', 'pipelines', 'stages', 'deals', 'activities', 'reminders', 'imports', 'crm_settings', 'portal_accesses', 'portal_links', 'mail_accounts', 'synced_emails'] as $table) {
            $this->assertGreaterThan(0, $result['manifest']['tables'][$table] ?? 0, "$table is in the backup");
        }

        try {
            $restored = Backup::restore($zip, 'backup-pass-123', 'restore_target');
            $this->assertSame($result['manifest']['tables'], $restored['counts']);
            $this->assertSame(50000, (int) DB::connection('restore_target')->table('deals')->where('title', 'Website refresh')->value('amount_minor'));
            // The same APP_KEY reads the encrypted mailbox password after restore.
            $this->assertSame('app-password-1', decrypt(DB::connection('restore_target')->table('mail_accounts')->value('password_encrypted'), false));
        } finally {
            if ($default !== 'sqlite') {
                Schema::connection('restore_target')->dropAllTables();
            }
            DB::purge('restore_target');
        }
    }
}
