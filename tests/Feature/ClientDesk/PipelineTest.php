<?php

namespace Tests\Feature\ClientDesk;

use App\Actions\ClientDesk\QualifyContact;
use App\Models\Activity;
use App\Models\Deal;
use App\Models\Stage;
use App\Support\ClientDesk\Pipelines;
use Illuminate\Database\UniqueConstraintViolationException;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** A07-03: pipeline and conversion. Retrying qualification creates no extra deal. */
class PipelineTest extends TestCase
{
    use BuildsClientDesk;

    public function test_a_new_workspace_gets_one_pipeline_with_one_won_and_one_lost_stage(): void
    {
        $ws = $this->crm();
        $pipeline = Pipelines::for($ws);

        $this->assertSame($pipeline->id, Pipelines::for($ws)->id);
        $this->assertSame(1, $pipeline->stages()->where('kind', 'won')->count());
        $this->assertSame(1, $pipeline->stages()->where('kind', 'lost')->count());
        $this->assertSame(3, $pipeline->openStages()->count());

        $this->expectException(UniqueConstraintViolationException::class);
        Pipelines::addStage($pipeline, 'Second win', Stage::WON, 5);
    }

    public function test_qualifying_creates_an_open_deal_and_a_conversion_entry_together(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam);

        $this->actingAs($sam)->post($this->ws($ws, '/contacts/'.$contact->id.'/qualify'), ['deal_title' => 'Website refresh', 'deal_amount' => '1,250.50'])
            ->assertRedirect();

        $deal = Deal::query()->sole();
        $this->assertSame(125050, $deal->amount_minor);
        $this->assertSame($sam->id, $deal->owner_id);
        $this->assertSame('open', $deal->stage->kind);
        $this->assertSame('contact:'.$contact->id, $deal->conversion_key);
        $this->assertSame('qualified', $contact->refresh()->lead_state);
        $this->assertSame(1, Activity::query()->where('type', 'qualified')->where('deal_id', $deal->id)->count());
    }

    /** A07-T03: replaying the qualification gives one deal and one conversion entry. */
    public function test_a07_t03_replaying_qualification_creates_nothing_more(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner);
        $url = $this->ws($ws, '/contacts/'.$contact->id.'/qualify');

        $this->actingAs($ws->owner)->post($url, ['deal_title' => 'First'])->assertRedirect();
        $this->actingAs($ws->owner)->post($url, ['deal_title' => 'Second'])->assertRedirect()
            ->assertSessionHas('status', 'This lead was already qualified. Here is its deal.');
        [$again, $created] = app(QualifyContact::class)->handle($ws->owner, $contact->refresh());

        $this->assertFalse($created);
        $this->assertSame(1, Deal::query()->count());
        $this->assertSame('First', $again->title);
        $this->assertSame(1, Activity::query()->where('type', 'qualified')->count());
    }

    public function test_a_disqualified_lead_cannot_be_qualified(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner);
        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/state'), ['state' => 'disqualified']);

        $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/qualify'))->assertSessionHasErrors('state');
        $this->assertSame(0, Deal::query()->count());
    }

    public function test_a_bad_amount_is_refused(): void
    {
        $ws = $this->crm();
        $contact = $this->contactFor($ws, $ws->owner);

        foreach (['12.345', '-5', 'ten', '1e5'] as $amount) {
            $this->actingAs($ws->owner)->post($this->ws($ws, '/contacts/'.$contact->id.'/qualify'), ['deal_amount' => $amount])->assertSessionHasErrors('deal_amount');
        }
        $this->assertSame(0, Deal::query()->count());
        $this->assertSame('new', $contact->refresh()->lead_state);
    }

    /** A07-T04: a loss with no reason leaves the deal in its open stage. */
    public function test_a07_t04_losing_without_a_reason_keeps_the_deal_open(): void
    {
        $ws = $this->crm();
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner), 50000);
        $lost = Pipelines::for($ws)->lostStage();
        $url = $this->ws($ws, '/deals/'.$deal->id.'/stage');

        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $lost->id])->assertSessionHasErrors('lost_reason');
        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $lost->id, 'lost_reason' => '  '])->assertSessionHasErrors('lost_reason');
        $deal->refresh();
        $this->assertTrue($deal->stage->isOpen());
        $this->assertNull($deal->closed_at);

        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $lost->id, 'lost_reason' => 'Chose a cheaper agency'])->assertRedirect();
        $deal->refresh();
        $this->assertSame('lost', $deal->stage->kind);
        $this->assertSame('Chose a cheaper agency', $deal->lost_reason);
        $this->assertNotNull($deal->closed_at);
    }

    public function test_reopening_restores_an_open_stage_and_records_the_prior_outcome(): void
    {
        $ws = $this->crm();
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner), 50000);
        $pipeline = Pipelines::for($ws);
        $url = $this->ws($ws, '/deals/'.$deal->id.'/stage');

        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $pipeline->wonStage()->id])->assertRedirect();
        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $pipeline->lostStage()->id, 'lost_reason' => 'Changed mind'])->assertSessionHasErrors('stage_id');
        $second = $pipeline->openStages()->skip(1)->first();
        $this->actingAs($ws->owner)->patch($url, ['stage_id' => $second->id])->assertRedirect();

        $deal->refresh();
        $this->assertSame($second->id, $deal->stage_id);
        $this->assertSame('won', $deal->previous_outcome);
        $this->assertNull($deal->closed_at);
        $this->assertSame(1, Activity::query()->where('deal_id', $deal->id)->where('type', 'reopened')->count());
    }

    public function test_a_stage_from_another_workspace_is_refused(): void
    {
        $ws = $this->crm();
        $other = $this->crm();
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner));

        $this->actingAs($ws->owner)->patch($this->ws($ws, '/deals/'.$deal->id.'/stage'), ['stage_id' => Pipelines::for($other)->wonStage()->id])
            ->assertSessionHasErrors('stage_id');
        $this->assertTrue($deal->refresh()->stage->isOpen());
    }

    public function test_a_salesperson_works_their_own_deals_only(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $mine = $this->dealFor($this->contactFor($ws, $sam, 'Sam Lead'), 100, 'Sam deal');
        $theirs = $this->dealFor($this->contactFor($ws, $ws->owner, 'Owner Lead'), 100, 'Owner deal');

        $this->actingAs($sam)->get($this->ws($ws, '/pipeline'))->assertOk()->assertSee('Sam deal')->assertDontSee('Owner deal');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/pipeline'))->assertOk()->assertSee('Sam deal')->assertSee('Owner deal');
        $this->actingAs($sam)->patch($this->ws($ws, '/deals/'.$mine->id.'/stage'), ['stage_id' => Pipelines::for($ws)->wonStage()->id])->assertRedirect();
        $this->actingAs($sam)->patch($this->ws($ws, '/deals/'.$theirs->id.'/stage'), ['stage_id' => Pipelines::for($ws)->wonStage()->id])->assertNotFound();
        $this->actingAs($sam)->put($this->ws($ws, '/deals/'.$mine->id), ['title' => 'Sam deal', 'amount' => '10', 'owner_id' => $ws->owner_user_id])->assertRedirect();
        $this->assertSame($sam->id, $mine->refresh()->owner_id, 'A sales member cannot hand a deal away.');
    }

    public function test_a_deal_can_be_added_by_hand_with_an_owner(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $contact = $this->contactFor($ws, $sam);

        $this->actingAs($ws->owner)->post($this->ws($ws, '/deals'), ['contact_id' => $contact->id, 'title' => 'Second project', 'amount' => '900', 'owner_id' => $sam->id])->assertRedirect();
        $deal = Deal::query()->sole();
        $this->assertSame(90000, $deal->amount_minor);
        $this->assertSame($sam->id, $deal->owner_id);
        $this->assertNull($deal->conversion_key);
        $this->actingAs($ws->owner)->get($this->ws($ws, '/deals/create'))->assertRedirect($this->ws($ws, '/contacts'));
    }

    public function test_only_managers_configure_stages_and_outcomes_stay(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $pipeline = Pipelines::for($ws);
        $base = $this->ws($ws, '/pipeline');

        $this->actingAs($sam)->get($base.'/settings')->assertForbidden();
        $this->actingAs($sam)->post($base.'/stages', ['label' => 'Demo'])->assertForbidden();

        $this->actingAs($ws->owner)->post($base.'/stages', ['label' => 'Demo booked'])->assertRedirect();
        $demo = $pipeline->openStages()->where('label', 'Demo booked')->sole();
        $this->actingAs($ws->owner)->post($base.'/stages/'.$demo->id.'/move', ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['Qualified', 'Proposal sent', 'Demo booked', 'Negotiation'], $pipeline->openStages()->pluck('label')->all());

        $this->actingAs($ws->owner)->delete($base.'/stages/'.$pipeline->wonStage()->id)->assertSessionHasErrors('stage');
        $deal = $this->dealFor($this->contactFor($ws, $ws->owner));
        $this->actingAs($ws->owner)->delete($base.'/stages/'.$deal->stage_id)->assertSessionHasErrors('stage');
        $this->actingAs($ws->owner)->delete($base.'/stages/'.$demo->id)->assertRedirect();
        $this->actingAs($ws->owner)->put($base.'/stages/'.$pipeline->wonStage()->id, ['label' => 'Signed'])->assertRedirect();
        $this->assertSame('Signed', $pipeline->wonStage()->label);
    }

    public function test_the_currency_locks_once_a_deal_has_an_amount(): void
    {
        $ws = $this->crm();
        $url = $this->ws($ws, '/pipeline/settings');

        $this->actingAs($ws->owner)->put($url, ['name' => 'Sales', 'currency' => 'INR'])->assertRedirect();
        $this->assertSame('INR', Pipelines::for($ws)->currency);
        $this->dealFor($this->contactFor($ws, $ws->owner), 1000);
        $this->actingAs($ws->owner)->put($url, ['name' => 'Sales', 'currency' => 'EUR'])->assertSessionHasErrors('currency');
        $this->assertSame('INR', Pipelines::for($ws)->currency);
    }
}
