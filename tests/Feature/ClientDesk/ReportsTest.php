<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\MoveDeal;
use App\Support\ClientDesk\Pipelines;
use App\Support\ClientDesk\Totals;
use Carbon\CarbonImmutable;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** A07-05: reports and export. Won sales stay separate from open value and losses. */
class ReportsTest extends TestCase
{
    use BuildsClientDesk;

    private function totals($ws, ?int $owner = null): array
    {
        return Totals::for($ws, $owner, CarbonImmutable::now()->startOfMonth(), CarbonImmutable::now()->addDay()->startOfDay());
    }

    /** A07-T06: close a 500 deal in a 900 open pipeline. */
    public function test_a07_t06_closing_500_of_900_moves_it_from_open_to_won(): void
    {
        $ws = $this->crm();
        $big = $this->dealFor($this->contactFor($ws, $ws->owner, 'Avery'), 50000);
        $this->dealFor($this->contactFor($ws, $ws->owner, 'Blake'), 40000);
        $this->assertSame(90000, $this->totals($ws)['open_minor']);
        $this->assertSame(0, $this->totals($ws)['won_minor']);

        app(MoveDeal::class)->handle($ws->owner, $big, Pipelines::for($ws)->wonStage()->id);

        $t = $this->totals($ws);
        $this->assertSame(40000, $t['open_minor']);
        $this->assertSame(50000, $t['won_minor']);
        $this->assertSame(0, $t['lost_minor']);
        $this->actingAs($ws->owner)->get($this->ws($ws, '/reports'))->assertOk()->assertSee('USD 400.00')->assertSee('USD 500.00');
    }

    public function test_losses_are_counted_apart_and_by_close_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00', 'UTC'));
        $ws = $this->crm();
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner), 30000);
        app(MoveDeal::class)->handle($ws->owner, $deal, Pipelines::for($ws)->lostStage()->id, 'Budget cut');

        $march = Totals::for($ws, null, CarbonImmutable::parse('2027-03-01'), CarbonImmutable::parse('2027-04-01'));
        $april = Totals::for($ws, null, CarbonImmutable::parse('2027-04-01'), CarbonImmutable::parse('2027-05-01'));
        $this->assertSame([0, 0, 30000, 1], [$march['open_minor'], $march['won_minor'], $march['lost_minor'], $march['lost_count']]);
        $this->assertSame(0, $april['lost_count']);
    }

    public function test_the_period_uses_whole_days_in_the_workspace_time_zone(): void
    {
        // 20:00 UTC on Mar 31 is already Apr 1 in Kolkata.
        $this->travelTo(CarbonImmutable::parse('2027-03-31 20:00', 'UTC'));
        $ws = $this->crm(['timezone' => 'Asia/Kolkata']);
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner), 12300);
        app(MoveDeal::class)->handle($ws->owner, $deal, Pipelines::for($ws)->wonStage()->id);

        $this->actingAs($ws->owner)->get($this->ws($ws, '/reports?from=2027-04-01&to=2027-04-01'))->assertOk()->assertSee('USD 123.00');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/reports?from=2027-03-01&to=2027-03-31'))->assertOk()->assertDontSee('USD 123.00');
    }

    public function test_a_salesperson_sees_their_own_figures(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $this->dealFor($this->contactFor($ws, $sam), 11100);
        $this->dealFor($this->contactFor($ws, $ws->owner), 22200);

        $this->actingAs($sam)->get($this->ws($ws, '/reports?owner='.$ws->owner_user_id))->assertOk()->assertSee('USD 111.00')->assertDontSee('USD 333.00')->assertDontSee('Export deals');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/reports'))->assertOk()->assertSee('USD 333.00')->assertSee('Export deals');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/reports?owner='.$sam->id))->assertOk()->assertSee('USD 111.00');
    }

    public function test_reopening_a_won_deal_takes_it_out_of_won(): void
    {
        $ws = $this->crm();
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner), 50000);
        $pipeline = Pipelines::for($ws);
        app(MoveDeal::class)->handle($ws->owner, $deal, $pipeline->wonStage()->id);
        app(MoveDeal::class)->handle($ws->owner, $deal->refresh(), $pipeline->openStages()->first()->id);

        $t = $this->totals($ws);
        $this->assertSame([50000, 0], [$t['open_minor'], $t['won_minor']]);
    }
}
