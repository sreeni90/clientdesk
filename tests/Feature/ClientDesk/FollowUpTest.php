<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\Reminders;
use App\Models\Activity;
use App\Models\Reminder;
use App\Support\Scheduler;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** A07-04: notes and follow-ups. Today and overdue respect the owner's time zone. */
class FollowUpTest extends TestCase
{
    use BuildsClientDesk;

    private function book($ws, $owner, string $title, string $localDate, string $time = '09:00'): Reminder
    {
        return app(Reminders::class)->schedule($ws->owner, $this->contactFor($ws, $owner, $title.' Contact'), [
            'title' => $title, 'due_date' => $localDate, 'due_time' => $time, 'owner_id' => $owner->id,
        ]);
    }

    public function test_a_follow_up_is_stored_in_utc_from_the_owners_wall_clock(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws, ['timezone' => 'Asia/Kolkata']);
        $contact = $this->contactFor($ws, $sam);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/reminders'), ['follow_up' => 'Call back', 'due_date' => '2027-01-08', 'due_time' => '10:00'])
            ->assertRedirect();
        $this->assertSame('2027-01-08 04:30:00', Reminder::query()->sole()->due_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_impossible_dates_are_refused(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/reminders'), ['follow_up' => 'x', 'due_date' => '2027-02-30'])
            ->assertSessionHasErrors('due_date');
        $this->assertSame(0, Reminder::query()->count());
    }

    public function test_today_and_overdue_follow_each_owners_time_zone(): void
    {
        // 10:00 UTC on Jan 8 is midnight starting Jan 9 in Kiritimati (UTC+14) and 23:00 on Jan 7 in Pago Pago (UTC-11).
        $this->travelTo(CarbonImmutable::parse('2027-01-08 10:00:00', 'UTC'));
        $ws = $this->crm();
        $east = $this->salesperson($ws, ['timezone' => 'Pacific/Kiritimati', 'name' => 'East Seller']);
        $west = $this->salesperson($ws, ['timezone' => 'Pacific/Pago_Pago', 'name' => 'West Seller']);

        $this->book($ws, $east, 'East today', '2027-01-09');
        $this->book($ws, $east, 'East overdue', '2027-01-08');
        $this->book($ws, $west, 'West today', '2027-01-07', '23:30');
        $this->book($ws, $west, 'West tomorrow', '2027-01-08');

        $groups = Reminders::today($ws, $ws->owner, null);
        $titles = fn ($user, $key) => array_map(fn ($r) => $r->title, $groups[$user->id][$key]);
        $this->assertSame(['East today'], $titles($east, 'today'));
        $this->assertSame(['East overdue'], $titles($east, 'overdue'));
        $this->assertSame(['West today'], $titles($west, 'today'));
        $this->assertSame([], $titles($west, 'overdue'));

        $this->actingAs($west)->get($this->ws($ws, '/today'))->assertOk()->assertSee('West today')->assertDontSee('West tomorrow')->assertDontSee('East today');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/today?owner=team'))->assertOk()
            ->assertSeeInOrder(['East Seller', 'Overdue', 'East overdue', 'Due today', 'East today', 'West Seller', 'West today'])
            ->assertDontSee('West tomorrow');
    }

    public function test_a_salesperson_cannot_pick_the_team_filter(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $this->book($ws, $ws->owner, 'Owner call', now()->toDateString());

        $this->actingAs($sam)->get($this->ws($ws, '/today?owner=team'))->assertOk()->assertDontSee('Owner call');
        $this->actingAs($sam)->get($this->ws($ws, '/today?owner='.$ws->owner_user_id))->assertOk()->assertDontSee('Owner call');
    }

    public function test_marking_done_is_recorded_once(): void
    {
        $ws = $this->crm();
        $reminder = $this->book($ws, $ws->owner, 'Send proposal', now()->toDateString());
        $url = $this->ws($ws, '/reminders/'.$reminder->id.'/complete');

        $this->actingAs($ws->owner)->post($url)->assertRedirect();
        $this->actingAs($ws->owner)->post($url)->assertRedirect();

        $this->assertNotNull($reminder->refresh()->completed_at);
        $this->assertSame(1, Activity::query()->where('type', 'follow_up')->count());
        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertDontSee('Send proposal');
    }

    public function test_rescheduling_moves_a_follow_up_out_of_today(): void
    {
        $ws = $this->crm();
        $reminder = $this->book($ws, $ws->owner, 'Chase invoice', now()->subDays(3)->toDateString());

        $this->actingAs($ws->owner)->patch($this->ws($ws, '/reminders/'.$reminder->id), ['due_date' => now()->addDays(2)->toDateString(), 'due_time' => '14:00'])->assertRedirect();
        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertDontSee('Chase invoice');

        $this->actingAs($ws->owner)->patch($this->ws($ws, '/reminders/'.$reminder->id), ['due_date' => 'soon'])
            ->assertSessionHasErrorsIn('reminder'.$reminder->id, 'due_date');
    }

    public function test_someone_elses_follow_up_cannot_be_touched(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $reminder = $this->book($ws, $ws->owner, 'Owner only', now()->toDateString());

        $this->actingAs($sam)->post($this->ws($ws, '/reminders/'.$reminder->id.'/complete'))->assertNotFound();
        $this->actingAs($sam)->patch($this->ws($ws, '/reminders/'.$reminder->id), ['due_date' => now()->toDateString()])->assertNotFound();
        $this->assertNull($reminder->refresh()->completed_at);
    }

    public function test_notes_go_on_the_timeline(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/activities'), ['type' => 'call', 'note' => 'Asked for a quote by Friday'])->assertRedirect();
        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/activities'), ['type' => 'hack', 'note' => 'x'])->assertSessionHasErrors('type');
        $this->actingAs($sam)->get($this->ws($ws, '/contacts/'.$contact->id))->assertOk()->assertSee('Asked for a quote by Friday');
    }

    public function test_the_today_screen_works_without_cron(): void
    {
        $ws = $this->crm();
        $this->book($ws, $ws->owner, 'Due without cron', now()->toDateString());
        $this->assertFalse(Scheduler::isRunning());

        $this->actingAs($ws->owner)->get($this->ws($ws, '/today'))->assertOk()->assertSee('Due without cron');
    }
}
