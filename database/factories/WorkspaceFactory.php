<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    protected $model = Workspace::class;

    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'timezone' => 'UTC',
            'locale' => 'en',
            'owner_user_id' => User::factory(),
        ];
    }

    /** Every workspace gets the owner membership the schema rules require. */
    public function configure(): static
    {
        return $this->afterCreating(function (Workspace $workspace) {
            Membership::query()->firstOrCreate(
                ['workspace_id' => $workspace->id, 'user_id' => $workspace->owner_user_id],
                ['role' => Role::Manager->value, 'active_at' => now()],
            );
        });
    }
}
