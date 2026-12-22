<?php

// Demo data for the browser pass (tests/Browser/run.mjs): the built-in demo
// script plus a contact, deal and follow-up with long values, and an open
// import preview. Run after `starter:install`: php tests/Browser/seed.php
// Writes storage/app/browser-pass.json with the pages and forms to check.

use App\Actions\ClientDesk\Imports;
use App\Actions\ClientDesk\QualifyContact;
use App\Actions\ClientDesk\Reminders;
use App\Actions\ClientDesk\SaveContact;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();
Artisan::call('clientdesk:demo', ['workspace' => $workspace->slug]);

$contact = app(SaveContact::class)->handle($owner, $workspace, [
    'name' => 'Maximiliana Bartholomew-Wolfeschlegelsteinhausen Featherstonehaugh',
    'email' => 'maximiliana.bartholomew-wolfeschlegelsteinhausen@seed-library-volunteers.example.org',
    'phone' => '+44 20 7946 0958 extension 4471',
    'new_company' => 'Northern Hemisphere Community Gardening Cooperative and Seed Library',
    'notes' => 'Prefers a call after lunch. Asked about the multi-year maintenance plan for all twelve community plots.',
    'owner_id' => $owner->id,
]);
[$deal] = app(QualifyContact::class)->handle($owner, $contact, ['title' => 'Three-year maintenance plan for the twelve community garden plots and the seed library', 'amount_minor' => 123456789]);
app(Reminders::class)->schedule($owner, $contact, ['title' => 'Send the revised three-year maintenance proposal with the irrigation options', 'due_date' => now($owner->timezone ?: 'UTC')->toDateString(), 'deal_id' => $deal->id]);

$csv = tempnam(sys_get_temp_dir(), 'seed');
file_put_contents($csv, "Name,Email,Company\nCasey Placeholder,casey@example.com,Placeholder Partners\nAvery Example,AVERY@example.com,\nNo Email Here,,\n");
$import = app(Imports::class)->preview($owner, $workspace, new UploadedFile($csv, 'prospects-from-the-autumn-seed-swap-fair.csv', 'text/csv', null, true));
@unlink($csv);

$ws = '/w/'.$workspace->slug;
file_put_contents(__DIR__.'/../../storage/app/browser-pass.json', json_encode([
    'startPaths' => [$ws.'/contacts/'.$contact->id, $ws.'/deals/'.$deal->id, $ws.'/imports/'.$import->id, $ws.'/today?owner=team'],
    'errorForms' => [
        [
            'name' => 'contact without an email',
            'path' => $ws.'/contacts/create',
            'signedIn' => true,
            'removeRequired' => true,
            'fields' => ['#field-name' => 'Casey Placeholder', '#field-email' => ''],
        ],
        [
            'name' => 'deal lost without a reason',
            'path' => $ws.'/deals/'.$deal->id,
            'signedIn' => true,
            // Typing on a focused select picks the matching option, as a keyboard user would.
            'fields' => ['#field-stage_id' => 'Lost', '#field-lost_reason' => ''],
        ],
        [
            'name' => 'follow-up without a title',
            'path' => $ws.'/contacts/'.$contact->id,
            'signedIn' => true,
            'removeRequired' => true,
            'fields' => ['#field-follow_up' => ''],
        ],
    ],
    // Key screenshots of the long-value records made above, not the demo's own.
    'keyScreens' => [
        ['name' => 'contact', 'match' => '^'.preg_quote($ws.'/contacts/'.$contact->id, '/').'$', 'label' => 'Contact page'],
        ['name' => 'deal', 'match' => '^'.preg_quote($ws.'/deals/'.$deal->id, '/').'$', 'label' => 'Deal'],
        ['name' => 'deal-lost-error', 'match' => '^'.preg_quote($ws.'/deals/'.$deal->id, '/').'-error$', 'label' => 'Deal lost without a reason'],
        ['name' => 'import-preview', 'match' => '^'.preg_quote($ws.'/imports/'.$import->id, '/').'$', 'label' => 'Import preview'],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo "Seeded the ClientDesk demo.\n";
