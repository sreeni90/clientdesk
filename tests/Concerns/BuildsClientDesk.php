<?php

namespace Tests\Concerns;

use App\Actions\ClientDesk\QualifyContact;
use App\Actions\ClientDesk\SaveContact;
use App\Enums\Role;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ClientDesk\Pipelines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

/** Synthetic ClientDesk fixtures. Every name and address here is made up. */
trait BuildsClientDesk
{
    use RefreshDatabase;

    protected function crm(array $attributes = []): Workspace
    {
        $workspace = Workspace::factory()->create($attributes);
        Pipelines::for($workspace);

        return $workspace;
    }

    protected function salesperson(Workspace $workspace, array $userState = []): User
    {
        return $this->memberOf($workspace, Role::Member, $userState);
    }

    protected function manager(Workspace $workspace): User
    {
        return $this->memberOf($workspace, Role::Manager);
    }

    protected function contactFor(Workspace $workspace, ?User $owner, string $name = 'Avery Example', ?string $email = null): Contact
    {
        $email ??= strtolower(str_replace(' ', '.', $name)).'.'.uniqid().'@example.com';

        return app(SaveContact::class)->handle($workspace->owner, $workspace, [
            'name' => $name, 'email' => $email, 'owner_id' => $owner?->id,
        ]);
    }

    protected function dealFor(Contact $contact, int $amountMinor = 0, string $title = 'Website refresh'): Deal
    {
        [$deal] = app(QualifyContact::class)->handle($contact->workspace->owner, $contact, ['title' => $title, 'amount_minor' => $amountMinor]);

        return $deal;
    }

    protected function csv(string $content, string $name = 'contacts.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    protected function ws(Workspace $workspace, string $path = ''): string
    {
        return '/w/'.$workspace->slug.$path;
    }
}
