<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\Reminders;
use App\Models\Import;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** Every ClientDesk screen renders for a manager and for a sales member, with long values. */
class ScreensTest extends TestCase
{
    use BuildsClientDesk;

    public function test_every_screen_renders_for_each_role(): void
    {
        $ws = $this->crm(['name' => 'Northern Hemisphere Community Gardening Cooperative']);
        $sam = $this->salesperson($ws, ['name' => 'Maximiliana Bartholomew-Wolfeschlegelsteinhausen']);
        $long = 'Wolfeschlegelsteinhausenbergerdorff Consolidated International Holdings';
        $contact = $this->contactFor($ws, $sam, $long, 'a.very.long.address.that.must.wrap.nicely@subdomain.example.com');
        $deal = $this->dealFor($contact, 123456, $long);
        app(Reminders::class)->schedule($ws->owner, $contact, ['title' => 'Call '.$long, 'due_date' => now()->toDateString(), 'owner_id' => $sam->id]);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv("name,email\nAvery,avery@example.com\n")]);
        $import = Import::query()->sole();

        $shared = ['/today', '/contacts', '/contacts/create', '/contacts/'.$contact->id, '/contacts/'.$contact->id.'/edit', '/companies',
            '/pipeline', '/deals/'.$deal->id, '/deals/'.$deal->id.'/edit', '/deals/create?contact='.$contact->id, '/reports'];
        foreach ([$ws->owner, $sam] as $user) {
            foreach ($shared as $path) {
                $this->actingAs($user)->get($this->ws($ws, $path))->assertOk();
            }
        }
        foreach (['/imports/new', '/imports/'.$import->id, '/pipeline/settings', '/today?owner=team'] as $path) {
            $this->actingAs($ws->owner)->get($this->ws($ws, $path))->assertOk();
        }

        $this->actingAs($sam)->get($this->ws($ws, '/today'))->assertSee('Call '.$long)->assertSee('Today')->assertSee('Contacts');
        $this->actingAs($sam)->get($this->ws($ws, '/contacts'))->assertDontSee('Import CSV')->assertDontSee('Export CSV');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts'))->assertSee('Import CSV')->assertSee('Export CSV');
    }

    public function test_the_contact_page_escapes_what_people_type(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner, '<script>alert(1)</script>');
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/activities'), ['type' => 'note', 'note' => '<img src=x onerror=alert(2)>']);

        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/'.$contact->id))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('<img src=x', false)
            ->assertSee('&lt;script&gt;', false);
    }
}
