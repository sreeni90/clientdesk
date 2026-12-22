<?php

namespace App\Console\Commands;

use App\Actions\ClientDesk\Imports;
use App\Actions\ClientDesk\MoveDeal;
use App\Actions\ClientDesk\QualifyContact;
use App\Actions\ClientDesk\Reminders;
use App\Models\Workspace;
use App\Support\ClientDesk\Money;
use App\Support\ClientDesk\Pipelines;
use App\Support\ClientDesk\Totals;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * The handbook's demo script on synthetic data: import three contacts with
 * one duplicate, qualify one into a deal, book and finish a follow-up, close
 * the deal as won and print the two totals.
 */
class DemoCommand extends Command
{
    protected $signature = 'clientdesk:demo {workspace : Workspace slug}';

    protected $description = 'Run the ClientDesk demo script on synthetic contacts in a workspace';

    public function handle(Imports $imports, QualifyContact $qualify, Reminders $reminders, MoveDeal $move): int
    {
        $workspace = Workspace::query()->where('slug', $this->argument('workspace'))->first();
        if (! $workspace) {
            $this->error('No workspace with that slug.');

            return self::FAILURE;
        }
        if ($workspace->contacts()->exists()) {
            $this->error('This workspace already has contacts. The demo only fills an empty workspace.');

            return self::FAILURE;
        }

        $owner = $workspace->owner;
        $pipeline = Pipelines::for($workspace);
        $csv = "Name,Email,Company,Phone\n"
            ."Avery Example,avery@example.com,Example Studio,+1 555 0100\n"
            ."Blake Sample,blake@example.net,Sample Works,\n"
            ."Avery Example,AVERY@Example.com,Example Studio,\n";
        $path = tempnam(sys_get_temp_dir(), 'cd-demo');
        file_put_contents($path, $csv);

        $import = $imports->preview($owner, $workspace, new UploadedFile($path, 'demo-contacts.csv', 'text/csv', null, true), $owner->id);
        $c = $import->preview_json['counts'];
        $this->line("Preview: {$c['insert']} to add, {$c['skip']} duplicate, {$c['reject']} rejected.");
        $import = $imports->apply($owner, $workspace, $import->id, $import->previewToken());
        @unlink($path);
        $r = $import->result_json['counts'];
        $this->line("Imported: {$r['inserted']} added, {$r['skipped']} skipped, {$r['rejected']} rejected.");

        $avery = $workspace->contacts()->where('normalized_email', 'avery@example.com')->firstOrFail();
        $blake = $workspace->contacts()->where('normalized_email', 'blake@example.net')->firstOrFail();

        [$deal] = $qualify->handle($owner, $avery, ['title' => 'Website refresh', 'amount_minor' => Money::parse('500', $pipeline->currency)]);
        [$open] = $qualify->handle($owner, $blake, ['title' => 'Support retainer', 'amount_minor' => Money::parse('400', $pipeline->currency)]);
        $this->line('Qualified two leads. Open value: '.$this->total($workspace, $pipeline->currency, 'open_minor').'.');

        $friday = CarbonImmutable::now($owner->timezone ?: 'UTC')->next(CarbonImmutable::FRIDAY)->toDateString();
        $reminder = $reminders->schedule($owner, $avery, ['title' => 'Send the proposal', 'due_date' => $friday, 'due_time' => '10:00', 'deal_id' => $deal->id]);
        $reminders->complete($owner, $reminder);
        $reminders->schedule($owner, $blake, ['title' => 'Call about the retainer', 'due_date' => CarbonImmutable::now($owner->timezone ?: 'UTC')->toDateString()]);
        $this->line('Booked a Friday follow-up and marked it done; one more is due today.');

        $move->handle($owner, $deal, $pipeline->wonStage()->id);
        $this->info('Closed "Website refresh" as won. Open value: '.$this->total($workspace, $pipeline->currency, 'open_minor')
            .'. Won this month: '.$this->total($workspace, $pipeline->currency, 'won_minor').'.');

        return self::SUCCESS;
    }

    private function total(Workspace $workspace, string $currency, string $key): string
    {
        $tz = $workspace->timezone ?: 'UTC';
        $totals = Totals::for($workspace, null, CarbonImmutable::now($tz)->startOfMonth(), CarbonImmutable::now($tz)->addDay()->startOfDay());

        return Money::display($totals[$key], $currency);
    }
}
