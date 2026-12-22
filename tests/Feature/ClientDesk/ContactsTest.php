<?php

namespace Tests\Feature\ClientDesk;

use App\Models\Activity;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** A07-01: contact and company records; each salesperson sees the right customers. */
class ContactsTest extends TestCase
{
    use BuildsClientDesk;

    public function test_a_salesperson_adds_a_contact_they_own(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts'), [
            'name' => 'Avery Example', 'email' => '  Avery@Example.COM ', 'phone' => '+1 555 0100', 'new_company' => 'Example Studio',
        ])->assertRedirect();

        $contact = Contact::query()->sole();
        $this->assertSame($sam->id, $contact->owner_id);
        $this->assertSame('avery@example.com', $contact->normalized_email);
        $this->assertSame('Avery@Example.COM', $contact->email);
        $this->assertSame('new', $contact->lead_state);
        $this->assertSame('Example Studio', $contact->company->name);
    }

    public function test_an_email_differing_only_in_case_is_a_duplicate(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');

        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'Avery Again', 'email' => 'AVERY@example.com'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, Contact::query()->count());
    }

    public function test_the_same_email_may_exist_in_another_workspace(): void
    {
        $a = $this->crm();
        $b = $this->crm();
        $this->contactFor($a, $a->owner, 'Avery Example', 'avery@example.com');

        $this->actingAs($b->owner)->post($this->ws($b, '/contacts'), ['name' => 'Avery Example', 'email' => 'avery@example.com'])->assertRedirect();
        $this->assertSame(2, Contact::query()->count());
    }

    public function test_a_salesperson_sees_only_assigned_contacts(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $mine = $this->contactFor($ws, $sam, 'Mine Example');
        $other = $this->contactFor($ws, $ws->owner, 'Other Example');

        $this->actingAs($sam)->get($this->ws($ws, '/contacts'))->assertOk()->assertSee('Mine Example')->assertDontSee('Other Example');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts'))->assertOk()->assertSee('Mine Example')->assertSee('Other Example');
        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$mine->id))->assertOk();
        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$other->id))->assertNotFound();
    }

    /** A07-T05: an unassigned contact and its notes are out of reach for a sales member. */
    public function test_a07_t05_unassigned_contact_and_its_notes_are_inaccessible(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $other = $this->contactFor($ws, $ws->owner, 'Other Example');
        $deal = $this->dealFor($other, 50000);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$other->id.'/activities'), ['type' => 'note', 'note' => 'Secret pricing note'])->assertRedirect();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$other->id.'/reminders'), ['follow_up' => 'Hidden call', 'due_date' => now()->toDateString()])->assertRedirect();

        $base = '/contacts/'.$other->id;
        foreach (['GET' => [$base, $base.'/edit', '/deals/'.$deal->id, '/deals/'.$deal->id.'/edit', '/deals/create?contact='.$other->id]] as $method => $paths) {
            foreach ($paths as $path) {
                $this->actingAs($sam)->get($this->ws($ws, $path))->assertNotFound();
            }
        }
        $this->actingAs($sam)->put($this->ws($ws, $base), ['name' => 'Taken', 'email' => 'taken@example.com'])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, $base.'/activities'), ['type' => 'note', 'note' => 'x'])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, $base.'/reminders'), ['follow_up' => 'x', 'due_date' => now()->toDateString()])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, $base.'/qualify'))->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, $base.'/state'), ['state' => 'contacted'])->assertNotFound();
        $this->actingAs($sam)->patch($this->ws($ws, '/deals/'.$deal->id.'/stage'), ['stage_id' => $deal->stage_id])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, '/deals'), ['contact_id' => $other->id, 'title' => 'Mine now'])->assertNotFound();

        foreach (['/today', '/pipeline', '/contacts', '/reports'] as $screen) {
            $this->actingAs($sam)->get($this->ws($ws, $screen))->assertOk()->assertDontSee('Secret pricing note')->assertDontSee('Hidden call')->assertDontSee('Other Example');
        }
        $this->assertSame('Other Example', $other->refresh()->name);
        $this->assertSame(2, Activity::query()->where('contact_id', $other->id)->count()); // qualified + note, nothing added
    }

    public function test_a_salesperson_cannot_give_a_contact_to_someone_else(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $kim = $this->salesperson($ws);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts'), ['name' => 'Avery', 'email' => 'avery@example.com', 'owner_id' => $kim->id])->assertRedirect();
        $this->assertSame($sam->id, Contact::query()->sole()->owner_id);
    }

    public function test_a_manager_assigns_only_active_members(): void
    {
        $ws = $this->crm();
        $stranger = User::factory()->create();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, null, 'Unassigned Lead');

        $this->actingAs($ws->owner)->put($this->ws($ws, '/contacts/'.$contact->id), ['name' => 'Unassigned Lead', 'email' => $contact->email, 'owner_id' => $stranger->id])
            ->assertSessionHasErrors('owner_id');
        $this->actingAs($ws->owner)->put($this->ws($ws, '/contacts/'.$contact->id), ['name' => 'Unassigned Lead', 'email' => $contact->email, 'owner_id' => $sam->id])
            ->assertRedirect();
        $this->assertSame($sam->id, $contact->refresh()->owner_id);
        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$contact->id))->assertOk();
    }

    public function test_a_removed_member_loses_their_contacts_at_once(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam);
        $ws->memberships()->where('user_id', $sam->id)->update(['revoked_at' => now()]);

        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$contact->id))->assertNotFound();
    }

    public function test_companies_with_the_same_name_are_never_merged(): void
    {
        $ws = $this->crm();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'A', 'email' => 'a@example.com', 'new_company' => 'Acme Ltd'])->assertRedirect();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'B', 'email' => 'b@example.com', 'new_company' => 'Acme Ltd'])->assertRedirect();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/companies'), ['name' => 'Acme Ltd.', 'website' => 'https://acme.example'])->assertRedirect();

        $this->assertSame(3, Company::query()->where('workspace_id', $ws->id)->count());
    }

    public function test_a_company_from_another_workspace_cannot_be_linked(): void
    {
        $ws = $this->crm();
        $other = $this->crm();
        $foreign = new Company(['name' => 'Elsewhere']);
        $foreign->workspace_id = $other->id;
        $foreign->save();

        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'A', 'email' => 'a@example.com', 'company_id' => $foreign->id])
            ->assertSessionHasErrors('company_id');
    }

    public function test_a_salesperson_sees_companies_of_their_contacts_only(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'A', 'email' => 'a@example.com', 'new_company' => 'Shared Co', 'owner_id' => $sam->id]);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts'), ['name' => 'B', 'email' => 'b@example.com', 'new_company' => 'Private Co']);

        $this->actingAs($sam)->get($this->ws($ws, '/companies'))->assertOk()->assertSee('Shared Co')->assertDontSee('Private Co');
        $private = Company::query()->where('name', 'Private Co')->sole();
        $this->actingAs($sam)->get($this->ws($ws, '/companies/'.$private->id.'/edit'))->assertNotFound();
    }

    public function test_only_the_owner_exports_and_the_file_is_spreadsheet_safe(): void
    {
        $ws = $this->crm();
        $manager = $this->manager($ws);
        $this->contactFor($ws, $ws->owner, '=HYPERLINK("http://x.example")', 'formula@example.com');

        $this->actingAs($manager)->get($this->ws($ws, '/contacts/export'))->assertForbidden();
        $this->actingAs($this->salesperson($ws))->get($this->ws($ws, '/deals/export'))->assertForbidden();

        $response = $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/export'))->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('imports/', $csv);
        $this->assertTrue(ActivityLog::query()->where('event', 'contacts.exported')->where('actor_id', $ws->owner_user_id)->exists());

        $this->actingAs($ws->owner)->get($this->ws($ws, '/deals/export'))->assertOk();
        $this->assertTrue(ActivityLog::query()->where('event', 'deals.exported')->exists());
    }

    public function test_only_the_owner_removes_a_contact_for_good(): void
    {
        $ws = $this->crm();
        $manager = $this->manager($ws);
        $contact = $this->contactFor($ws, $manager);
        $this->dealFor($contact, 1000);

        $this->actingAs($manager)->withSession(['auth.password_confirmed_at' => time()])
            ->delete($this->ws($ws, '/contacts/'.$contact->id), ['confirm' => '1'])->assertNotFound();
        $this->actingAs($ws->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete($this->ws($ws, '/contacts/'.$contact->id), [])->assertSessionHasErrors('confirm');
        $this->actingAs($ws->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete($this->ws($ws, '/contacts/'.$contact->id), ['confirm' => '1'])->assertRedirect();

        $this->assertNull(Contact::query()->find($contact->id));
        $this->assertSame(0, $ws->deals()->count());
        $this->assertSame(0, Activity::query()->where('contact_id', $contact->id)->count());
    }

    public function test_lead_status_follows_the_allowed_moves(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner);
        $url = $this->ws($ws, '/contacts/'.$contact->id.'/state');

        $this->actingAs($ws->owner)->post($url, ['state' => 'contacted'])->assertRedirect();
        $this->assertSame('contacted', $contact->refresh()->lead_state);
        $this->actingAs($ws->owner)->post($url, ['state' => 'disqualified'])->assertRedirect();
        $this->actingAs($ws->owner)->post($url, ['state' => 'contacted'])->assertRedirect();
        $this->assertSame('contacted', $contact->refresh()->lead_state);
        $this->actingAs($ws->owner)->post($url, ['state' => 'qualified'])->assertSessionHasErrors('state');
        $this->assertSame(3, Activity::query()->where('contact_id', $contact->id)->where('type', 'state')->count());

        $this->dealFor($contact->refresh());
        $this->actingAs($ws->owner)->post($url, ['state' => 'disqualified'])->assertSessionHasErrors('state');
        $this->assertSame('qualified', $contact->refresh()->lead_state);
    }
}
