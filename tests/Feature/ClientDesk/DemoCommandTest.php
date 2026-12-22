<?php

namespace Tests\Feature\ClientDesk;

use App\Models\Workspace;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** The handbook demo script, end to end on synthetic data. */
class DemoCommandTest extends TestCase
{
    use BuildsClientDesk;

    public function test_the_demo_reconciles_open_and_won_totals(): void
    {
        $ws = Workspace::factory()->create();

        $this->artisan('clientdesk:demo', ['workspace' => $ws->slug])
            ->expectsOutput('Preview: 2 to add, 1 duplicate, 0 rejected.')
            ->expectsOutput('Imported: 2 added, 1 skipped, 0 rejected.')
            ->expectsOutput('Qualified two leads. Open value: USD 900.00.')
            ->expectsOutput('Closed "Website refresh" as won. Open value: USD 400.00. Won this month: USD 500.00.')
            ->assertSuccessful();

        $this->assertSame(2, $ws->contacts()->count());
        $this->assertSame(1, $ws->reminders()->whereNotNull('completed_at')->count());
        $this->artisan('clientdesk:demo', ['workspace' => $ws->slug])->assertFailed();
    }
}
