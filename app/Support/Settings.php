<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Installation-wide settings stored in the database. Values are read once per request.
 */
class Settings
{
    private ?array $cache = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $this->cache ??= Setting::query()->pluck('value', 'key')->all();

        return $this->cache[$key] ?? $default;
    }

    public function set(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        $this->cache = null;
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    public function registrationMode(): string
    {
        $mode = $this->get('registration_mode', config('starter.registration_mode'));

        return in_array($mode, ['open', 'invite', 'closed'], true) ? $mode : 'closed';
    }

    public function workspaceCreation(): string
    {
        $value = $this->get('workspace_creation', config('starter.workspace_creation'));

        return in_array($value, ['operators', 'verified'], true) ? $value : 'operators';
    }

    public function tableExists(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (\Throwable) {
            return false;
        }
    }
}
