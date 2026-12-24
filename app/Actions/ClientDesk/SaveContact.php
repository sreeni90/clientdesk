<?php

namespace App\Actions\ClientDesk;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Contact;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a contact. A sales member always owns the contacts they
 * add and cannot hand them to someone else; a manager may assign any active
 * member. The email is normalized before the workspace-wide duplicate check.
 */
class SaveContact
{
    public const DUPLICATE_MESSAGE = 'A contact with this email already exists in this workspace.';

    /**
     * @param  array{name: string, email: string, phone?: ?string, notes?: ?string, company_id?: mixed, new_company?: ?string, owner_id?: mixed}  $data
     */
    public function handle(User $actor, Workspace $workspace, array $data, ?Contact $contact = null): Contact
    {
        $isManager = $workspace->roleOf($actor)?->atLeast(Role::Manager) ?? false;

        $ownerId = $contact?->owner_id ?? $actor->getKey();
        if ($isManager && array_key_exists('owner_id', $data)) {
            $ownerId = $data['owner_id'] === null || $data['owner_id'] === '' ? null : (int) $data['owner_id'];
            if ($ownerId !== null && ! $workspace->hasActiveMember($ownerId)) {
                throw ValidationException::withMessages(['owner_id' => 'Choose an active member of this workspace.']);
            }
        }

        $normalized = Contact::normalizeEmail($data['email']);
        $previousEmail = $contact?->normalized_email;

        try {
            return DB::transaction(function () use ($actor, $workspace, $data, $contact, $ownerId, $normalized, $previousEmail) {
                $companyId = $this->company($actor, $workspace, $data);

                $contact ??= new Contact;
                $creating = ! $contact->exists;
                $contact->fill([
                    'name' => trim($data['name']),
                    'email' => trim($data['email']),
                    'phone' => self::blankToNull($data['phone'] ?? null),
                    'notes' => self::blankToNull($data['notes'] ?? null),
                    'company_id' => $companyId,
                    'owner_id' => $ownerId,
                ]);
                $contact->workspace_id = $workspace->getKey();
                $contact->normalized_email = $normalized;
                $contact->lead_state ??= Contact::NEW;

                if ($workspace->contacts()->where('normalized_email', $normalized)->whereKeyNot($contact->getKey())->exists()) {
                    throw ValidationException::withMessages(['email' => self::DUPLICATE_MESSAGE]);
                }
                $contact->save();

                if ($previousEmail !== null && $previousEmail !== $normalized) {
                    // Portal consent was given for the old address.
                    app(PortalAccounts::class)->emailChanged($actor, $contact);
                }

                ActivityLogger::record($workspace, $actor, $creating ? 'contact.created' : 'contact.updated', $contact);

                return $contact;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request added the same address between the check and the insert.
            throw ValidationException::withMessages(['email' => self::DUPLICATE_MESSAGE]);
        }
    }

    private function company(User $actor, Workspace $workspace, array $data): ?int
    {
        $newName = trim((string) ($data['new_company'] ?? ''));
        if ($newName !== '') {
            // A typed name always makes a new company: names alone never merge records.
            $company = new Company(['name' => $newName, 'owner_id' => $actor->getKey()]);
            $company->workspace_id = $workspace->getKey();
            $company->save();

            return $company->getKey();
        }

        $id = $data['company_id'] ?? null;
        if ($id === null || $id === '') {
            return null;
        }

        $company = $workspace->companies()->whereKey((int) $id)->first();
        if (! $company || ! $actor->can('view', $company)) {
            throw ValidationException::withMessages(['company_id' => 'Choose a company from the list.']);
        }

        return $company->getKey();
    }

    public static function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
