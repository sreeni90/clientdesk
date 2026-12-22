<?php

namespace Tests\Feature\ClientDesk;

use App\Models\Contact;
use App\Models\Import;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsClientDesk;
use Tests\TestCase;

/** A07-02: CSV preview and confirmation. Skipped, rejected and inserted counts add up to the input. */
class ImportTest extends TestCase
{
    use BuildsClientDesk;

    private const SAMPLE = "Name,Email,Company,Phone\n"
        ."Avery Example,avery@example.com,Example Studio,+1 555 0100\n"
        ."Blake Sample,blake@example.net,,\n"
        ."Avery Again,AVERY@Example.com,,\n"
        ."No Email,,,\n"
        ."Bad Email,not-an-email,,\n"
        ."Existing Person,existing@example.org,,\n";

    private function preview($ws, string $csv = self::SAMPLE, ?int $assignTo = null): Import
    {
        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), array_filter(['file' => $this->csv($csv), 'assign_to_id' => $assignTo]))
            ->assertRedirect();

        return Import::query()->latest('id')->firstOrFail();
    }

    private function apply($ws, Import $import, array $extra = [])
    {
        return $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/'.$import->id.'/apply'), ['token' => $import->previewToken()] + $extra);
    }

    public function test_the_preview_maps_columns_and_explains_every_row(): void
    {
        $ws = $this->crm();
        $this->contactFor($ws, $ws->owner, 'Existing Person', 'Existing@Example.org');
        $import = $this->preview($ws);

        $this->assertEquals(['name' => 0, 'email' => 1, 'company' => 2, 'phone' => 3], $import->mapping_json);
        $this->assertEquals(['insert' => 2, 'skip' => 2, 'reject' => 2, 'total' => 6], $import->preview_json['counts']);
        $this->assertSame(0, Contact::query()->where('normalized_email', 'avery@example.com')->count(), 'Nothing is added at preview.');
        Storage::disk('local')->assertExists($import->source_path);

        $this->actingAs($ws->owner)->get($this->ws($ws, '/imports/'.$import->id))->assertOk()
            ->assertSee('Same email as row 2 in this file')->assertSee('A contact with this email already exists')
            ->assertSee('Email is missing')->assertSee('Email is not valid');
    }

    /** A07-T01: the same email with different casing is flagged; one record can be inserted. */
    public function test_a07_t01_email_casing_duplicates_are_flagged_and_one_is_inserted(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws, "name,email\nAvery Example,avery@example.com\nAvery Example,AVERY@EXAMPLE.COM\n");

        $rows = $import->preview_json['rows'];
        $this->assertSame('insert', $rows[0]['outcome']);
        $this->assertSame('skip', $rows[1]['outcome']);

        $this->apply($ws, $import)->assertRedirect();
        $this->assertSame(1, Contact::query()->where('normalized_email', 'avery@example.com')->count());
    }

    public function test_counts_add_up_to_the_input_and_existing_contacts_are_not_overwritten(): void
    {
        $ws = $this->crm();
        $existing = $this->contactFor($ws, $ws->owner, 'Existing Person', 'existing@example.org');
        $sam = $this->salesperson($ws);
        $import = $this->preview($ws, assignTo: $sam->id);

        $this->apply($ws, $import)->assertRedirect()->assertSessionHas('status', 'Import finished: 2 added, 2 skipped, 2 rejected.');
        $import->refresh();
        $c = $import->result_json['counts'];
        $this->assertSame(6, $c['inserted'] + $c['skipped'] + $c['rejected']);
        $this->assertSame($c['total'], count($import->result_json['rows']));
        $this->assertSame('Existing Person', $existing->refresh()->name);
        $this->assertSame([$sam->id, $sam->id], Contact::query()->whereIn('normalized_email', ['avery@example.com', 'blake@example.net'])->orderBy('id')->pluck('owner_id')->all());
        $this->assertSame('Example Studio', Contact::query()->where('normalized_email', 'avery@example.com')->sole()->company->name);
    }

    /** A07-T02: a file replaced after preview makes the confirmation fail safely. */
    public function test_a07_t02_a_replaced_file_is_refused_and_needs_a_new_preview(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        Storage::disk('local')->put($import->source_path, "Name,Email\nMallory Example,mallory@example.com\n");

        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $import->refresh();
        $this->assertSame('rejected', $import->status);
        $this->assertNull($import->source_path);
        $this->assertSame(0, Contact::query()->count());

        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $this->actingAs($ws->owner)->get($this->ws($ws, '/imports/'.$import->id))->assertOk()->assertSee('Upload the file again');
    }

    public function test_a_deleted_source_file_is_refused_too(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        Storage::disk('local')->delete($import->source_path);

        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_a_repeated_confirmation_returns_the_original_result(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        $this->apply($ws, $import)->assertRedirect();
        $first = $import->refresh()->result_json;
        $this->assertSame([], Storage::disk('local')->files('workspaces/'.$ws->id.'/imports'));

        $this->apply($ws, $import)->assertRedirect()->assertSessionHas('status', 'Import finished: 3 added, 1 skipped, 2 rejected.');
        $this->assertSame($first, $import->refresh()->result_json);
        $this->assertSame(3, Contact::query()->count());
    }

    public function test_duplicates_are_checked_again_when_applying(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        $this->contactFor($ws, $ws->owner, 'Blake Added Meanwhile', 'BLAKE@example.net');

        $this->apply($ws, $import)->assertRedirect();
        $row = collect($import->refresh()->result_json['rows'])->firstWhere('line', 3);
        $this->assertSame('skipped', $row['outcome']);
        $this->assertSame('Blake Added Meanwhile', Contact::query()->where('normalized_email', 'blake@example.net')->sole()->name);
    }

    public function test_the_confirmation_must_match_the_previewed_mapping(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        $oldToken = $import->previewToken();

        $this->actingAs($ws->owner)->put($this->ws($ws, '/imports/'.$import->id.'/mapping'), ['mapping' => ['name' => '0', 'email' => '1', 'company' => '', 'phone' => '']])->assertRedirect();
        $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/'.$import->id.'/apply'), ['token' => $oldToken])->assertSessionHasErrors('import');
        $this->assertSame(0, Contact::query()->count());

        $this->apply($ws, $import->refresh())->assertRedirect();
        $this->assertNull(Contact::query()->where('normalized_email', 'avery@example.com')->sole()->company_id);
    }

    public function test_the_token_does_not_depend_on_the_order_of_stored_json_keys(): void
    {
        // MySQL returns JSON object keys sorted its own way; the token must not change with it.
        $a = new Import(['source_digest' => str_repeat('a', 64), 'assign_to_id' => 1, 'mapping_json' => ['name' => 0, 'email' => 1, 'company' => 2]]);
        $b = new Import(['source_digest' => str_repeat('a', 64), 'assign_to_id' => 1, 'mapping_json' => ['email' => 1, 'company' => 2, 'name' => 0]]);
        $c = new Import(['source_digest' => str_repeat('a', 64), 'assign_to_id' => 1, 'mapping_json' => ['email' => 0, 'name' => 1, 'company' => 2]]);

        $this->assertSame($a->previewToken(), $b->previewToken());
        $this->assertNotSame($a->previewToken(), $c->previewToken());
    }

    public function test_rows_left_out_in_the_preview_are_skipped(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);

        $this->apply($ws, $import, ['skip' => [3]])->assertRedirect();
        $this->assertSame(['avery@example.com', 'existing@example.org'], Contact::query()->orderBy('id')->pluck('normalized_email')->all());
        $this->assertSame('Skipped by you in the preview', collect($import->refresh()->result_json['rows'])->firstWhere('line', 3)['reason']);
    }

    public function test_a_missing_email_column_blocks_the_import(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws, "Full name,Telephone\nAvery Example,555\n");

        $this->assertNotEmpty($import->preview_json['mapping_errors']);
        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_first_and_last_name_columns_are_joined(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws, "First name;Last name;E-mail\nAvery;Example;avery@example.com\n");

        $this->assertEquals(['name' => 0, 'last_name' => 1, 'email' => 2], $import->mapping_json);
        $this->apply($ws, $import)->assertRedirect();
        $this->assertSame('Avery Example', Contact::query()->sole()->name);
    }

    public function test_limits_and_encoding_are_enforced_at_preview(): void
    {
        $ws = $this->crm();
        $send = fn (string $csv) => $this->actingAs($ws->owner)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv($csv)]);

        $rows = "name,email\n";
        for ($i = 1; $i <= 501; $i++) {
            $rows .= "Person $i,p$i@example.com\n";
        }
        $send($rows)->assertSessionHasErrors(['file' => 'The file has more than 500 rows. Split it and import each part.']);
        $send("name,email\nZo\xE9,zoe@example.com\n")->assertSessionHasErrors('file');
        $send("name,email\n")->assertSessionHasErrors('file');
        $send("email,email\na@example.com,b@example.com\n")->assertSessionHasErrors('file');
        $send(str_repeat('x', 2 * 1024 * 1024 + 10))->assertSessionHasErrors('file');
        $this->assertSame(0, Import::query()->count());
    }

    public function test_exactly_500_rows_and_a_bom_are_accepted(): void
    {
        $ws = $this->crm();
        $rows = "\xEF\xBB\xBFname,email\n";
        for ($i = 1; $i <= 500; $i++) {
            $rows .= "Person $i,p$i@example.com\n";
        }
        $import = $this->preview($ws, $rows);
        $this->assertSame(500, $import->preview_json['counts']['insert']);
        $this->assertEquals(['name' => 0, 'email' => 1], $import->mapping_json);
    }

    public function test_only_managers_import(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $import = $this->preview($ws);

        $this->actingAs($sam)->get($this->ws($ws, '/imports/new'))->assertForbidden();
        $this->actingAs($sam)->post($this->ws($ws, '/imports/preview'), ['file' => $this->csv(self::SAMPLE)])->assertForbidden();
        $this->actingAs($sam)->get($this->ws($ws, '/imports/'.$import->id))->assertForbidden();
        $this->actingAs($sam)->post($this->ws($ws, '/imports/'.$import->id.'/apply'), ['token' => $import->previewToken()])->assertForbidden();
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_membership_is_rechecked_when_applying(): void
    {
        $ws = $this->crm();
        $sam = $this->salesperson($ws);
        $import = $this->preview($ws, assignTo: $sam->id);
        $ws->memberships()->where('user_id', $sam->id)->update(['revoked_at' => now()]);

        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $this->assertSame(0, Contact::query()->count());
        $this->assertSame('previewed', $import->refresh()->status);
    }

    public function test_an_expired_preview_is_purged_and_cannot_be_applied(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        $path = $import->source_path;
        $this->travel(61)->minutes();

        $this->apply($ws, $import)->assertSessionHasErrors('import');
        $import->refresh();
        $this->assertSame('expired', $import->status);
        $this->assertNull($import->preview_json);
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_the_scheduled_prune_removes_old_files(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws);
        $this->travel(2)->hours();

        $this->artisan('clientdesk:prune-imports')->assertSuccessful();
        Storage::disk('local')->assertMissing($import->source_path);
        $this->assertSame('expired', $import->refresh()->status);
    }

    public function test_an_import_from_another_workspace_is_not_found(): void
    {
        $ws = $this->crm();
        $other = $this->crm();
        $import = $this->preview($ws);

        $this->actingAs($other->owner)->get($this->ws($other, '/imports/'.$import->id))->assertNotFound();
        $this->actingAs($other->owner)->post($this->ws($other, '/imports/'.$import->id.'/apply'), ['token' => $import->previewToken()])->assertNotFound();
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_spreadsheet_formulas_are_stored_as_text_and_neutralized_on_export(): void
    {
        $ws = $this->crm();
        $import = $this->preview($ws, "name,email,notes\n\"=cmd|' /C calc'!A0\",formula@example.com,@SUM(1)\n");
        $this->apply($ws, $import)->assertRedirect();

        $csv = $this->actingAs($ws->owner)->get($this->ws($ws, '/contacts/export'))->streamedContent();
        $this->assertStringContainsString("'=cmd", $csv);
        $this->assertStringContainsString("'@SUM(1)", $csv);
    }
}
