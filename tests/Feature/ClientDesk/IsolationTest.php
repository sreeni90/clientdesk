<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\Reminders;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\Deal;
use App\Models\PortalAccess;
use App\Support\ClientDesk\Pipelines;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/**
 * S-T02 for ClientDesk records: an id from another workspace, used through
 * the attacker's own workspace address, is a 404 and changes nothing.
 */
class IsolationTest extends TestCase
{
    use BuildsClientDesk;

    public function test_records_of_another_workspace_are_not_found_and_unchanged(): void
    {
        $victim = $this->crm();
        $attacker = $this->crm();
        $contact = $this->contactFor($victim, $victim->owner, 'Victim Lead', 'victim@example.com');
        $deal = $this->dealFor($this->contactFor($victim, $victim->owner, 'Victim Deal Lead'), 9900);
        $reminder = app(Reminders::class)->schedule($victim->owner, $contact, ['title' => 'Victim call', 'due_date' => now()->toDateString()]);
        $stage = Pipelines::for($victim)->openStages()->first();
        $company = new Company(['name' => 'Victim Co']);
        $company->workspace_id = $victim->id;
        $company->save();
        $logs = ActivityLog::query()->where('workspace_id', $victim->id)->count();
        $as = $this->actingAs($attacker->owner);
        $w = fn ($p) => $this->ws($attacker, $p);

        $as->get($w('/contacts/'.$contact->id))->assertNotFound();
        $as->get($w('/contacts/'.$contact->id.'/edit'))->assertNotFound();
        $as->put($w('/contacts/'.$contact->id), ['name' => 'Owned', 'email' => 'owned@example.com'])->assertNotFound();
        $as->withSession(['auth.password_confirmed_at' => time()])->delete($w('/contacts/'.$contact->id), ['confirm' => 1])->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/qualify'))->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/state'), ['state' => 'contacted'])->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/activities'), ['type' => 'note', 'note' => 'x'])->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/reminders'), ['follow_up' => 'x', 'due_date' => now()->toDateString()])->assertNotFound();
        $as->get($w('/deals/'.$deal->id))->assertNotFound();
        $as->put($w('/deals/'.$deal->id), ['title' => 'Owned'])->assertNotFound();
        $as->patch($w('/deals/'.$deal->id.'/stage'), ['stage_id' => Pipelines::for($victim)->wonStage()->id])->assertNotFound();
        $as->post($w('/deals'), ['contact_id' => $contact->id, 'title' => 'Owned'])->assertNotFound();
        $as->post($w('/reminders/'.$reminder->id.'/complete'))->assertNotFound();
        $as->patch($w('/reminders/'.$reminder->id), ['due_date' => now()->toDateString()])->assertNotFound();
        $as->put($w('/pipeline/stages/'.$stage->id), ['label' => 'Owned'])->assertNotFound();
        $as->delete($w('/pipeline/stages/'.$stage->id))->assertNotFound();
        $as->get($w('/companies/'.$company->id.'/edit'))->assertNotFound();
        $as->put($w('/companies/'.$company->id), ['name' => 'Owned'])->assertNotFound();
        CrmSetting::for($attacker)->forceFill(['portal_enabled' => true])->save();
        $as->post($w('/contacts/'.$contact->id.'/portal'), ['consent' => '1'])->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/portal/link'))->assertNotFound();
        $as->delete($w('/contacts/'.$contact->id.'/portal'))->assertNotFound();
        $as->post($w('/contacts/'.$contact->id.'/updates'), ['update' => 'x'])->assertNotFound();
        $as->put($w('/contacts/'.$contact->id.'/email-sync'), ['email_sync' => '0'])->assertNotFound();
        $as->get($this->ws($victim, '/connections'))->assertNotFound();
        // The victim's own address is not reachable without a membership either.
        $as->get($this->ws($victim, '/contacts'))->assertNotFound();
        $as->get($this->ws($victim, '/contacts/export'))->assertNotFound();

        $this->assertSame('Victim Lead', $contact->refresh()->name);
        $this->assertSame('new', $contact->lead_state);
        $this->assertTrue($contact->email_sync);
        $this->assertSame(0, PortalAccess::query()->count());
        $this->assertTrue($deal->refresh()->stage->isOpen());
        $this->assertNull($reminder->refresh()->completed_at);
        $this->assertSame('Victim Co', $company->refresh()->name);
        $this->assertSame($stage->label, $stage->refresh()->label);
        $this->assertSame(0, Contact::query()->where('workspace_id', $attacker->id)->count());
        $this->assertSame(0, Deal::query()->where('workspace_id', $attacker->id)->count());
        $this->assertSame($logs, ActivityLog::query()->where('workspace_id', $victim->id)->count());

        $export = $this->actingAs($attacker->owner)->get($w('/contacts/export'))->streamedContent();
        $this->assertStringNotContainsString('victim@example.com', $export);
    }
}
