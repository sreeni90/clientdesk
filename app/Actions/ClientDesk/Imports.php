<?php

namespace App\Actions\ClientDesk;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Import;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use App\Support\ClientDesk\CsvReader;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * CSV import in two steps: preview, then apply exactly what was previewed.
 *
 *  - The upload is kept as a private temporary file bound to the preview by
 *    its SHA-256 digest. Apply refuses a file whose bytes changed.
 *  - Duplicates are checked inside the file and against the workspace at
 *    preview and again at apply. Existing contacts are never overwritten.
 *  - Every input row ends as inserted, skipped or rejected, so the three
 *    counts always add up to the rows in the file.
 *  - Applying twice returns the first result. The file is deleted after
 *    apply or when the preview expires.
 */
class Imports
{
    public const FIELDS = [
        'name' => 'Name',
        'last_name' => 'Last name (joined to the name)',
        'email' => 'Email',
        'company' => 'Company',
        'phone' => 'Phone',
        'notes' => 'Notes',
    ];

    public const REQUIRED_FIELDS = ['name', 'email'];

    private const GUESSES = [
        'name' => ['name', 'full name', 'contact', 'contact name', 'first name', 'firstname', 'given name'],
        'last_name' => ['last name', 'lastname', 'surname', 'family name'],
        'email' => ['email', 'e mail', 'email address', 'e mail address', 'mail'],
        'company' => ['company', 'company name', 'organisation', 'organization', 'account', 'business'],
        'phone' => ['phone', 'telephone', 'phone number', 'mobile', 'tel'],
        'notes' => ['notes', 'note', 'comments', 'comment'],
    ];

    public function preview(User $actor, Workspace $workspace, UploadedFile $file, ?int $assignTo = null): Import
    {
        $this->prune();
        $bytes = (string) file_get_contents($file->getRealPath());

        try {
            $parsed = CsvReader::parse($bytes);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $assignTo = $this->assignee($workspace, $actor, $assignTo);
        $path = 'workspaces/'.$workspace->getKey().'/imports/'.Str::random(40).'.csv';
        Storage::disk('local')->put($path, $bytes);

        $import = new Import;
        $import->forceFill([
            'workspace_id' => $workspace->getKey(),
            'actor_id' => $actor->getKey(),
            'assign_to_id' => $assignTo,
            'original_name' => Str::limit($file->getClientOriginalName() ?: 'contacts.csv', 200, ''),
            'source_path' => $path,
            'source_digest' => hash('sha256', $bytes),
            'mapping_json' => self::guessMapping($parsed['header']),
            'status' => Import::PREVIEWED,
            'row_count' => count($parsed['rows']),
            'expires_at' => now()->addMinutes((int) config('clientdesk.import_minutes', 60)),
        ]);
        $import->preview_json = $this->analyze($workspace, $parsed, $import->mapping_json);
        $import->save();

        return $import;
    }

    /** Change the column mapping or the assignee; the preview is rebuilt from the same file. */
    public function remap(User $actor, Workspace $workspace, Import $import, array $mapping, ?int $assignTo): Import
    {
        $parsed = $this->openSource($import);
        $import->mapping_json = self::cleanMapping($mapping, count($parsed['header']));
        $import->assign_to_id = $this->assignee($workspace, $actor, $assignTo);
        $import->preview_json = $this->analyze($workspace, $parsed, $import->mapping_json);
        $import->save();

        return $import;
    }

    /**
     * Apply a preview. The token proves the confirmation was made on this exact
     * preview (file digest, mapping and assignee). $skipLines are rows the
     * manager chose not to import.
     *
     * @param  list<int>  $skipLines
     */
    public function apply(User $actor, Workspace $workspace, int $importId, string $token, array $skipLines = []): Import
    {
        $failure = null;

        $import = DB::transaction(function () use ($actor, $workspace, $importId, $token, $skipLines, &$failure) {
            $import = $workspace->imports()->whereKey($importId)->lockForUpdate()->firstOrFail();

            if ($import->status === Import::APPLIED) {
                return $import; // a repeated confirmation gets the original result
            }
            if ($import->status !== Import::PREVIEWED) {
                $failure = 'This preview can no longer be used. Upload the file again.';

                return $import;
            }
            if ($import->expires_at->isPast()) {
                $this->expire($import);
                $failure = 'This preview expired. Upload the file again.';

                return $import;
            }
            if (! hash_equals($import->previewToken(), $token)) {
                $failure = 'The preview changed after you opened it. Review it and confirm again.';

                return $import;
            }
            if (! ($workspace->roleOf($actor)?->atLeast(Role::Manager) ?? false)) {
                $failure = 'Only a manager can import contacts.';

                return $import;
            }
            if ($import->assign_to_id && ! $workspace->hasActiveMember($import->assign_to_id)) {
                $failure = 'The person you chose as owner is no longer a member. Choose someone else.';

                return $import;
            }

            try {
                $parsed = $this->openSource($import);
            } catch (ValidationException $e) {
                $this->reject($import);
                $failure = $e->getMessage();

                return $import;
            }

            $import->result_json = $this->insert($actor, $workspace, $import, $parsed, array_map('intval', $skipLines));
            $import->status = Import::APPLIED;
            $import->applied_at = now();
            $this->purgeSource($import);
            $import->save();

            ActivityLogger::record($workspace, $actor, 'import.applied', $import, ['size' => $import->row_count]);

            return $import;
        });

        if ($failure !== null) {
            throw ValidationException::withMessages(['import' => $failure]);
        }

        return $import;
    }

    /** Expire old previews and delete their files. Runs on each preview and from the scheduler. */
    public function prune(int $limit = 50): int
    {
        $count = 0;
        Import::query()->where('status', Import::PREVIEWED)->where('expires_at', '<', now())
            ->orderBy('id')->limit($limit)->get()
            ->each(function (Import $import) use (&$count) {
                $this->expire($import);
                $count++;
            });

        return $count;
    }

    /** @return array{header: list<string>, rows: list<list<string>>} */
    private function openSource(Import $import): array
    {
        $disk = Storage::disk('local');
        $bytes = $import->source_path && $disk->exists($import->source_path) ? $disk->get($import->source_path) : null;

        if ($bytes === null || ! hash_equals($import->source_digest, hash('sha256', $bytes))) {
            throw ValidationException::withMessages(['import' => 'The file changed after the preview. Upload it again for a new preview.']);
        }

        return CsvReader::parse($bytes);
    }

    /**
     * Decide every row's outcome against the file and the workspace.
     *
     * @return array{header: list<string>, rows: list<array>, counts: array<string, int>, mapping_errors: list<string>}
     */
    private function analyze(Workspace $workspace, array $parsed, array $mapping): array
    {
        $errors = [];
        foreach (self::REQUIRED_FIELDS as $field) {
            if (! isset($mapping[$field])) {
                $errors[] = 'Choose the column for '.strtolower(self::FIELDS[$field]).'.';
            }
        }

        $rows = [];
        $seen = [];
        $candidates = [];
        foreach ($parsed['rows'] as $i => $cells) {
            $row = $this->readRow($cells, $mapping) + ['line' => $i + 2];
            [$row['outcome'], $row['reason']] = $this->validate($row, $errors !== []);
            if ($row['outcome'] === 'insert') {
                if (isset($seen[$row['normalized_email']])) {
                    $row['outcome'] = 'skip';
                    $row['reason'] = 'Same email as row '.$seen[$row['normalized_email']].' in this file';
                } else {
                    $seen[$row['normalized_email']] = $row['line'];
                    $candidates[] = $row['normalized_email'];
                }
            }
            $rows[] = $row;
        }

        $existing = $candidates === [] ? [] : $workspace->contacts()->whereIn('normalized_email', $candidates)->pluck('normalized_email')->flip()->all();
        foreach ($rows as &$row) {
            if ($row['outcome'] === 'insert' && isset($existing[$row['normalized_email']])) {
                $row['outcome'] = 'skip';
                $row['reason'] = 'A contact with this email already exists';
            }
        }
        unset($row);

        return ['header' => $parsed['header'], 'rows' => $rows, 'counts' => self::count($rows), 'mapping_errors' => $errors];
    }

    private function insert(User $actor, Workspace $workspace, Import $import, array $parsed, array $skipLines): array
    {
        // Recheck everything against the database as it is now.
        $analysis = $this->analyze($workspace, $parsed, $import->mapping_json);
        if ($analysis['mapping_errors'] !== []) {
            throw ValidationException::withMessages(['import' => $analysis['mapping_errors'][0]]);
        }

        $companies = [];
        $rows = [];
        foreach ($analysis['rows'] as $row) {
            if ($row['outcome'] === 'insert' && in_array($row['line'], $skipLines, true)) {
                $row['outcome'] = 'skip';
                $row['reason'] = 'Skipped by you in the preview';
            }
            if ($row['outcome'] === 'insert') {
                try {
                    $row['contact_id'] = DB::transaction(function () use ($actor, $workspace, $import, $row, &$companies) {
                        $contact = new Contact([
                            'name' => $row['name'],
                            'email' => $row['email'],
                            'phone' => $row['phone'],
                            'notes' => $row['notes'],
                            'company_id' => $this->companyFor($actor, $workspace, $row['company'], $companies),
                            'owner_id' => $import->assign_to_id,
                        ]);
                        $contact->workspace_id = $workspace->getKey();
                        $contact->normalized_email = $row['normalized_email'];
                        $contact->lead_state = Contact::NEW;
                        $contact->save();

                        return $contact->getKey();
                    });
                    $row['outcome'] = 'inserted';
                    $row['reason'] = null;
                } catch (UniqueConstraintViolationException) {
                    $row['outcome'] = 'skip';
                    $row['reason'] = 'A contact with this email was added while importing';
                }
            }
            $row['outcome'] = match ($row['outcome']) {
                'inserted' => 'inserted', 'skip' => 'skipped', default => 'rejected',
            };
            $rows[] = $row;
        }

        $counts = ['inserted' => 0, 'skipped' => 0, 'rejected' => 0];
        foreach ($rows as $row) {
            $counts[$row['outcome']]++;
        }
        $counts['total'] = count($rows);

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * Link a typed company name to an existing company only when exactly one
     * company has that exact name; otherwise create one per distinct name in
     * this import. Similar names are never merged.
     */
    private function companyFor(User $actor, Workspace $workspace, ?string $name, array &$cache): ?int
    {
        if ($name === null || $name === '') {
            return null;
        }
        if (array_key_exists($name, $cache)) {
            return $cache[$name];
        }

        $matches = $workspace->companies()->where('name', $name)->limit(2)->pluck('id');
        if ($matches->count() === 1) {
            return $cache[$name] = (int) $matches->first();
        }

        $company = new Company(['name' => $name, 'owner_id' => $actor->getKey()]);
        $company->workspace_id = $workspace->getKey();
        $company->save();

        return $cache[$name] = $company->getKey();
    }

    private function readRow(array $cells, array $mapping): array
    {
        $get = fn (string $field) => isset($mapping[$field]) ? trim((string) ($cells[$mapping[$field]] ?? '')) : '';
        $name = trim($get('name').' '.$get('last_name'));
        $email = $get('email');

        return [
            'name' => $name,
            'email' => $email,
            'normalized_email' => Contact::normalizeEmail($email),
            'company' => $get('company') ?: null,
            'phone' => $get('phone') ?: null,
            'notes' => $get('notes') ?: null,
        ];
    }

    /** @return array{0: string, 1: ?string} */
    private function validate(array $row, bool $mappingIncomplete): array
    {
        return match (true) {
            $mappingIncomplete => ['reject', 'Columns are not mapped yet'],
            $row['email'] === '' => ['reject', 'Email is missing'],
            mb_strlen($row['email']) > 254 || ! filter_var($row['normalized_email'], FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) => ['reject', 'Email is not valid'],
            $row['name'] === '' => ['reject', 'Name is missing'],
            mb_strlen($row['name']) > 160 => ['reject', 'Name is longer than 160 characters'],
            mb_strlen((string) $row['company']) > 160 => ['reject', 'Company is longer than 160 characters'],
            mb_strlen((string) $row['phone']) > 40 => ['reject', 'Phone is longer than 40 characters'],
            mb_strlen((string) $row['notes']) > 2000 => ['reject', 'Notes are longer than 2,000 characters'],
            default => ['insert', null],
        };
    }

    private static function count(array $rows): array
    {
        $counts = ['insert' => 0, 'skip' => 0, 'reject' => 0];
        foreach ($rows as $row) {
            $counts[$row['outcome']]++;
        }
        $counts['total'] = count($rows);

        return $counts;
    }

    /** @return array<string, int> field => column index */
    public static function guessMapping(array $header): array
    {
        $mapping = [];
        $normalized = array_map(fn ($h) => mb_strtolower(trim(str_replace(['_', '-'], ' ', $h))), $header);
        foreach (self::GUESSES as $field => $names) {
            foreach ($normalized as $index => $label) {
                if (in_array($label, $names, true) && ! in_array($index, $mapping, true)) {
                    $mapping[$field] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    /** Keep known fields that point at existing columns, each column used once. */
    public static function cleanMapping(array $mapping, int $columns): array
    {
        $clean = [];
        foreach (array_keys(self::FIELDS) as $field) {
            $value = $mapping[$field] ?? '';
            if ($value === '' || $value === null || ! ctype_digit((string) $value)) {
                continue;
            }
            $index = (int) $value;
            if ($index < $columns && ! in_array($index, $clean, true)) {
                $clean[$field] = $index;
            }
        }

        return $clean;
    }

    private function assignee(Workspace $workspace, User $actor, ?int $assignTo): ?int
    {
        $assignTo ??= $actor->getKey();
        if (! $workspace->hasActiveMember($assignTo)) {
            throw ValidationException::withMessages(['assign_to_id' => 'Choose an active member of this workspace.']);
        }

        return $assignTo;
    }

    private function expire(Import $import): void
    {
        $this->purgeSource($import);
        $import->status = Import::EXPIRED;
        $import->preview_json = null;
        $import->save();
    }

    private function reject(Import $import): void
    {
        $this->purgeSource($import);
        $import->status = Import::REJECTED;
        $import->preview_json = null;
        $import->save();
    }

    private function purgeSource(Import $import): void
    {
        if ($import->source_path) {
            Storage::disk('local')->delete($import->source_path);
            $import->source_path = null;
        }
    }
}
