<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\PortalAccounts;
use App\Http\Controllers\Portal\PortalController;
use App\Mail\PortalLinkMail;
use App\Mail\PortalMessageMail;
use App\Models\Activity;
use App\Models\Contact;
use App\Models\CrmSetting;
use App\Models\Delivery;
use App\Models\PortalAccess;
use App\Models\PortalLink;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Outbox;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** The customer portal: consent, one-time links, what customers see, and every way access ends. */
class PortalTest extends TestCase
{
    use BuildsClientDesk;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function portalOn(Workspace $ws, ?string $welcome = null): void
    {
        $settings = CrmSetting::for($ws);
        $settings->forceFill(['portal_enabled' => true, 'portal_enabled_at' => now(), 'portal_welcome' => $welcome])->save();
    }

    private function grant(Contact $contact, ?User $by = null): PortalAccess
    {
        return app(PortalAccounts::class)->grant($by ?? $contact->workspace->owner, $contact);
    }

    /** The URL from the newest portal email sent to $email. */
    private function linkFor(string $email): string
    {
        $url = null;
        Mail::assertSent(PortalLinkMail::class, function (PortalLinkMail $mail) use ($email, &$url) {
            if ($mail->hasTo($email)) {
                $url = $mail->content()->with['url'];
            }

            return true;
        });
        $this->assertNotNull($url, 'No portal link was emailed to '.$email);

        return $url;
    }

    private function signIn(Workspace $ws, string $url): void
    {
        $this->get(parse_url($url, PHP_URL_PATH))->assertRedirect(route('portal.enter', $ws->slug));
        $this->post(route('portal.enter.store', $ws->slug))->assertRedirect(route('portal.home', $ws->slug));
    }

    public function test_the_portal_is_off_until_a_manager_turns_it_on(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $manager = $this->manager($ws);

        $this->get('/portal/'.$ws->slug)->assertNotFound();
        $this->actingAs($sam)->get($this->ws($ws, '/connections'))->assertForbidden();
        $this->actingAs($sam)->put($this->ws($ws, '/connections/portal'), ['portal_enabled' => '1'])->assertForbidden();

        $this->actingAs($manager)->put($this->ws($ws, '/connections/portal'), ['portal_enabled' => '1', 'portal_welcome' => 'Questions? Call Example Studio.'])->assertRedirect();
        $this->assertTrue(CrmSetting::for($ws)->portal_enabled);

        auth()->logout();
        $this->get('/portal/'.$ws->slug)->assertOk()->assertSee('Questions? Call Example Studio.')->assertSee('Email me a sign-in link');
        $this->get('/portal/no-such-workspace')->assertNotFound();
    }

    public function test_access_needs_the_customers_agreement_and_an_enabled_portal(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');

        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/portal'), ['consent' => '1'])
            ->assertSessionHasErrors('portal');
        $this->assertSame(0, PortalAccess::query()->count());

        $this->portalOn($ws);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/portal'), [])
            ->assertSessionHasErrors('consent', null, 'portal');
        $this->assertSame(0, PortalAccess::query()->count());

        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/portal'), ['consent' => '1'])->assertRedirect();
        $access = PortalAccess::query()->sole();
        $this->assertSame('avery@example.com', $access->consented_email);
        $this->assertTrue($access->isActive());
        Mail::assertSent(PortalLinkMail::class, fn ($mail) => $mail->hasTo('avery@example.com') && $mail->link->purpose === 'invite');
        $this->assertTrue(Activity::query()->where('type', 'portal')->where('note', 'like', '%agreed to receive sign-in emails%')->exists());
    }

    public function test_a_sales_member_manages_portal_access_only_for_their_own_contacts(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $sam = $this->salesperson($ws);
        $mine = $this->contactFor($ws, $sam, 'Mine Example');
        $other = $this->contactFor($ws, $ws->owner, 'Other Example');

        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$other->id.'/portal'), ['consent' => '1'])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$other->id.'/updates'), ['update' => 'Hello'])->assertNotFound();
        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$mine->id.'/portal'), ['consent' => '1'])->assertRedirect();
        $this->assertSame([$mine->id], PortalAccess::query()->pluck('contact_id')->all());
    }

    public function test_a_customer_signs_in_with_a_one_time_link_and_sees_only_what_is_shared(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws, 'Welcome to the Example Studio portal.');
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $deal = $this->dealFor($contact, 250000, 'Website refresh');
        $this->grant($contact);
        app(PortalAccounts::class)->shareUpdate($ws->owner, $contact, 'The first designs are ready for you.');
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/activities'), ['type' => 'note', 'note' => 'Internal: budget is tight']);
        $otherContact = $this->contactFor($ws, $ws->owner, 'Casey Placeholder', 'casey@example.com');
        $this->dealFor($otherContact, 1000, 'Casey secret deal');
        auth()->logout();
        Mail::fake(); // only the link asked for below
        $this->travel(2)->minutes(); // past the one-link-a-minute guard after the invite

        $this->post('/portal/'.$ws->slug.'/link', ['email' => ' AVERY@example.com '])
            ->assertRedirect('/portal/'.$ws->slug)->assertSessionHas('status', PortalController::LINK_SENT);
        $url = $this->linkFor('avery@example.com');

        // The token leaves the address bar before anything is shown.
        $this->get(parse_url($url, PHP_URL_PATH))->assertRedirect(route('portal.enter', $ws->slug))->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('portal.enter', $ws->slug))->assertOk()->assertSee('Continue');
        $this->assertNull(PortalLink::query()->latest('id')->first()->used_at, 'Opening the link must not use it up.');
        $this->post(route('portal.enter.store', $ws->slug))->assertRedirect(route('portal.home', $ws->slug));

        $this->get(route('portal.home', $ws->slug))->assertOk()
            ->assertSee('Hello, Avery Example')
            ->assertSee('Welcome to the Example Studio portal.')
            ->assertSee('Website refresh')
            ->assertSee('The first designs are ready for you.')
            ->assertDontSee('Internal: budget is tight')
            ->assertDontSee('Casey')
            ->assertDontSee('Gave portal access');
        $this->assertNotNull(PortalAccess::query()->sole()->last_seen_at);
        $this->assertSame($deal->contact_id, $contact->id);
    }

    public function test_a_link_works_once_and_not_after_it_expires(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $url = $this->linkFor('avery@example.com');

        $this->signIn($ws, $url);
        $this->post(route('portal.leave', $ws->slug))->assertRedirect();
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));

        // Used once: the same link now shows the expired page and cannot open a session.
        $this->get(parse_url($url, PHP_URL_PATH));
        $this->get(route('portal.enter', $ws->slug))->assertSee('expired or was already used');
        $this->post(route('portal.enter.store', $ws->slug))->assertRedirect(route('portal.show', $ws->slug))->assertSessionHasErrors('email');
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));

        // A fresh link that is not used in time expires.
        app(PortalAccounts::class)->resend($ws->owner, $contact);
        $fresh = $this->linkFor('avery@example.com');
        $this->travel(config('clientdesk.portal.link_minutes') + 1)->minutes();
        $this->get(parse_url($fresh, PHP_URL_PATH));
        $this->post(route('portal.enter.store', $ws->slug))->assertSessionHasErrors('email');
        $this->get(route('portal.home', $ws->slug))->assertRedirect();
    }

    public function test_two_uses_of_the_same_link_open_one_session(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $token = basename(parse_url($this->linkFor('avery@example.com'), PHP_URL_PATH));

        $portal = app(PortalAccounts::class);
        $this->assertNotNull($portal->consume($ws, $token));
        $this->assertNull($portal->consume($ws, $token));
        // A link from one workspace never opens another.
        $other = $this->crm();
        $this->portalOn($other);
        $this->assertNull($portal->consume($other, $token));
    }

    public function test_asking_for_a_link_reveals_nothing_about_the_address(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $this->contactFor($ws, $ws->owner, 'Casey Placeholder', 'casey@example.com'); // a contact without access

        foreach (['nobody@example.com', 'casey@example.com'] as $email) {
            $this->post('/portal/'.$ws->slug.'/link', ['email' => $email])
                ->assertRedirect('/portal/'.$ws->slug)->assertSessionHas('status', PortalController::LINK_SENT);
        }
        Mail::assertNothingSent();
        $this->assertSame(0, PortalLink::query()->count());
    }

    public function test_repeated_requests_send_one_link_a_minute(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->travel(2)->minutes();

        $this->post('/portal/'.$ws->slug.'/link', ['email' => 'avery@example.com']);
        $this->post('/portal/'.$ws->slug.'/link', ['email' => 'avery@example.com']);
        $this->assertSame(2, PortalLink::query()->count(), 'The invite plus one requested link.');
    }

    public function test_removing_access_ends_the_session_at_once_and_old_links_stay_dead(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $url = $this->linkFor('avery@example.com');
        app(PortalAccounts::class)->resend($ws->owner, $contact);
        $unused = PortalLink::query()->latest('id')->first();
        $this->signIn($ws, $url);

        app(PortalAccounts::class)->revoke($ws->owner, $contact);
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));
        $this->assertNull($unused->fresh()->token_encrypted);

        // Granting again raises the version: links from before the removal stay dead.
        $this->grant($contact);
        $this->assertSame(3, PortalAccess::query()->sole()->version);
        $this->assertNull(app(PortalAccounts::class)->consume($ws, basename(parse_url($url, PHP_URL_PATH))));
    }

    public function test_turning_the_portal_off_signs_customers_out(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->signIn($ws, $this->linkFor('avery@example.com'));

        $this->travel(1)->minutes();
        $this->actingAs($ws->owner)->put($this->ws($ws, '/connections/portal'), ['portal_enabled' => '0'])->assertRedirect();
        $this->get(route('portal.home', $ws->slug))->assertNotFound();

        $this->actingAs($ws->owner)->put($this->ws($ws, '/connections/portal'), ['portal_enabled' => '1'])->assertRedirect();
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));
    }

    public function test_changing_the_contacts_email_ends_access(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->signIn($ws, $this->linkFor('avery@example.com'));

        // A case-only edit keeps the same address and the access.
        $this->actingAs($ws->owner)->put($this->ws($ws, '/contacts/'.$contact->id), ['name' => 'Avery Example', 'email' => 'Avery@Example.com'])->assertRedirect();
        $this->assertTrue(PortalAccess::query()->sole()->isActive());

        $this->actingAs($ws->owner)->put($this->ws($ws, '/contacts/'.$contact->id), ['name' => 'Avery Example', 'email' => 'avery.new@example.com'])->assertRedirect();
        $access = PortalAccess::query()->sole();
        $this->assertFalse($access->isActive());
        $this->assertSame('email_changed', $access->revoked_reason);
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));

        // The old address can no longer ask for links.
        auth()->logout();
        Mail::fake();
        $this->post('/portal/'.$ws->slug.'/link', ['email' => 'avery@example.com']);
        $this->post('/portal/'.$ws->slug.'/link', ['email' => 'avery.new@example.com']);
        Mail::assertNothingSent();
    }

    public function test_an_idle_session_ends(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->signIn($ws, $this->linkFor('avery@example.com'));
        $this->get(route('portal.home', $ws->slug))->assertOk();

        $this->travel(config('clientdesk.portal.idle_minutes') + 1)->minutes();
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));
    }

    public function test_a_portal_session_is_for_one_workspace_only(): void
    {
        $a = $this->crm();
        $b = $this->crm();
        $this->portalOn($a);
        $this->portalOn($b);
        $contact = $this->contactFor($a, $a->owner, 'Avery Example', 'avery@example.com');
        $this->contactFor($b, $b->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->signIn($a, $this->linkFor('avery@example.com'));

        $this->get(route('portal.home', $a->slug))->assertOk();
        $this->get(route('portal.home', $b->slug))->assertRedirect(route('portal.show', $b->slug));
        $this->post(route('portal.messages', $b->slug), ['message' => 'Hello'])->assertRedirect(route('portal.show', $b->slug));
        $this->assertSame(0, Activity::query()->where('type', 'customer_message')->count());
    }

    public function test_a_customer_message_reaches_the_timeline_and_the_owner(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam, 'Avery Example', 'avery@example.com');
        $this->grant($contact, $sam);
        $this->signIn($ws, $this->linkFor('avery@example.com'));

        $this->post(route('portal.messages', $ws->slug), ['message' => ''])->assertSessionHasErrors('message');
        $this->post(route('portal.messages', $ws->slug), ['message' => 'Can we move the call to Friday?'])->assertRedirect(route('portal.home', $ws->slug));

        $message = Activity::query()->where('type', 'customer_message')->sole();
        $this->assertSame($contact->id, $message->contact_id);
        $this->assertNull($message->actor_id);
        $this->assertNotNull($message->shared_at);
        Mail::assertSent(PortalMessageMail::class, fn ($mail) => $mail->hasTo($sam->email) && str_contains($mail->content()->with['message'], 'Friday'));
        $this->get(route('portal.home', $ws->slug))->assertSee('Can we move the call to Friday?');

        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$contact->id))->assertOk()
            ->assertSee('Message from the customer')->assertSee('Avery Example (customer)')->assertSee('Visible in the portal');
    }

    public function test_the_owner_is_not_emailed_after_leaving_the_workspace(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam, 'Avery Example', 'avery@example.com');
        $access = $this->grant($contact, $sam);
        $ws->memberships()->where('user_id', $sam->id)->update(['revoked_at' => now()]);
        Mail::fake();

        app(PortalAccounts::class)->customerMessage($access->fresh(), 'Hello?');
        Mail::assertNotSent(PortalMessageMail::class);
        $this->assertSame(1, Activity::query()->where('type', 'customer_message')->count());
    }

    public function test_a_customer_can_close_their_own_access(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $this->signIn($ws, $this->linkFor('avery@example.com'));

        $this->post(route('portal.close', $ws->slug), [])->assertSessionHasErrors('confirm', null, 'close');
        $this->assertTrue(PortalAccess::query()->sole()->isActive());

        $this->post(route('portal.close', $ws->slug), ['confirm' => '1'])->assertRedirect(route('portal.show', $ws->slug));
        $access = PortalAccess::query()->sole();
        $this->assertSame('customer', $access->revoked_reason);
        $this->get(route('portal.home', $ws->slug))->assertRedirect(route('portal.show', $ws->slug));
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/'.$contact->id))->assertSee('The customer closed their access')->assertSee('Give portal access');
    }

    public function test_a_link_email_for_access_removed_before_sending_is_not_sent(): void
    {
        $ws = $this->crm();
        $this->portalOn($ws);
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->grant($contact);
        $delivery = Delivery::query()->where('kind', 'portal_link')->sole();
        app(PortalAccounts::class)->revoke($ws->owner, $contact);

        $this->assertNull(Outbox::build($delivery->fresh()));
    }

    public function test_the_contact_page_shows_the_portal_card_and_the_settings_page_lists_access(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner, 'Avery Example', 'avery@example.com');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/'.$contact->id))->assertOk()->assertSee('The customer portal is off');

        $this->portalOn($ws);
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/'.$contact->id))->assertSee('Give portal access');
        $this->grant($contact);
        $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/'.$contact->id))->assertSee('Share update')->assertSee('Remove portal access');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/connections'))->assertOk()->assertSee('1 customer with access');

        $this->actingAs($ws->owner)->delete($this->ws($ws, '/contacts/'.$contact->id.'/portal'))->assertRedirect();
        $this->assertFalse(PortalAccess::query()->sole()->isActive());
    }
}
