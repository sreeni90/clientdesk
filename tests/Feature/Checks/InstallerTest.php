<?php

namespace Tests\Feature\Checks;

use App\Models\Setting;
use App\Support\DatabaseTables;
use App\Support\Installation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * S-05 and S-T01: a one-time secret gates setup, a failed preflight leaves
 * data untouched and a finished setup closes the installer for good.
 */
class InstallerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $installed = false;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        $this->secret = bin2hex(random_bytes(32));
        RateLimiter::clear('installer|127.0.0.1');
    }

    private function writeSecret(): void
    {
        file_put_contents(config('starter.paths.setup_secret'), $this->secret."\n");
    }

    private function form(array $overrides = []): array
    {
        return $overrides + [
            'app_name' => 'Test Site', 'app_url' => 'https://forms.example.org', 'timezone' => 'UTC',
            'db_driver' => 'mysql', 'db_host' => '127.0.0.1', 'db_port' => 1, 'db_database' => 'nothing_here',
            'db_username' => 'nobody', 'db_password' => 'x',
            'owner_name' => 'Owner', 'owner_email' => 'Owner@Example.org',
            'owner_password' => 'Correct-Horse-9', 'owner_password_confirmation' => 'Correct-Horse-9',
            'workspace_name' => 'First',
        ];
    }

    public function test_without_a_secret_the_installer_is_closed_and_reveals_nothing(): void
    {
        $this->get('/dashboard')->assertRedirect(route('install.show'));
        $this->get('/login')->assertRedirect(route('install.show'));
        $this->get('/up')->assertOk();

        $response = $this->get('/install')->assertForbidden()->assertSee('Setup is locked');
        $response->assertDontSee(config('starter.paths.setup_secret'));
        $response->assertDontSee(storage_path());

        $this->post('/install/unlock', ['secret' => 'anything'])->assertForbidden();
        $this->post('/install', $this->form())->assertForbidden();
        $this->assertFileDoesNotExist(config('starter.paths.env'));
    }

    public function test_short_secret_files_do_not_open_the_installer(): void
    {
        file_put_contents(config('starter.paths.setup_secret'), 'too-short');
        $this->get('/install')->assertForbidden();
    }

    public function test_wrong_secret_is_rejected_and_rate_limited(): void
    {
        $this->writeSecret();
        $this->get('/install')->assertOk()->assertSee('Setup secret');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/install/unlock', ['secret' => 'wrong'])->assertSessionHasErrors('secret');
        }
        $this->post('/install/unlock', ['secret' => $this->secret])->assertStatus(429);
    }

    public function test_setup_form_requires_the_unlocked_session(): void
    {
        $this->writeSecret();
        $this->post('/install', $this->form())->assertForbidden();

        $this->post('/install/unlock', ['secret' => $this->secret])->assertRedirect(route('install.show'));
        $this->get('/install')->assertOk()->assertSee('Server checks')->assertSee('Install');
    }

    public function test_failed_database_check_leaves_everything_untouched(): void
    {
        $this->writeSecret();
        $this->post('/install/unlock', ['secret' => $this->secret]);

        $this->post('/install', $this->form())->assertSessionHasErrors('db_host');

        $this->assertFileDoesNotExist(config('starter.paths.env'));
        $this->assertFileDoesNotExist(config('starter.paths.journal'));
        $this->assertFileDoesNotExist(config('starter.paths.installed_flag'));
        $this->assertFileExists(config('starter.paths.setup_secret'));
    }

    public function test_weak_owner_password_and_plain_http_address_are_refused(): void
    {
        $this->writeSecret();
        $this->post('/install/unlock', ['secret' => $this->secret]);

        $this->post('/install', $this->form(['owner_password' => 'password', 'owner_password_confirmation' => 'password', 'app_url' => 'http://forms.example.org']))
            ->assertSessionHasErrors(['owner_password', 'app_url']);
        $this->assertFileDoesNotExist(config('starter.paths.env'));
    }

    public function test_lost_flag_file_does_not_reopen_setup_when_the_schema_is_installed(): void
    {
        $this->writeSecret();
        Setting::query()->create(['key' => 'installed_at', 'value' => now()->toIso8601String()]);
        Installation::forgetState();

        $this->get('/install')->assertNotFound();
        $this->assertFileExists(config('starter.paths.installed_flag'), 'The flag is restored from the database.');
    }

    public function test_full_browser_install_on_mysql_or_mariadb_then_the_installer_closes(): void
    {
        $env = fn ($key) => getenv('INSTALLER_TEST_DB_'.$key) ?: null;
        if (! $env('DATABASE')) {
            $this->markTestSkipped('Set INSTALLER_TEST_DB_* to an empty MySQL or MariaDB database to run the full install.');
        }

        $form = $this->form([
            'db_driver' => $env('DRIVER') ?? 'mysql', 'db_host' => $env('HOST') ?? '127.0.0.1', 'db_port' => (int) ($env('PORT') ?? 3306),
            'db_database' => $env('DATABASE'), 'db_username' => $env('USERNAME'), 'db_password' => $env('PASSWORD') ?? '',
        ]);

        // Start from an empty database.
        config(['database.connections.install_reset' => array_merge(config('database.connections.'.$form['db_driver']), [
            'host' => $form['db_host'], 'port' => $form['db_port'], 'database' => $form['db_database'],
            'username' => $form['db_username'], 'password' => $form['db_password'],
        ])]);
        Schema::connection('install_reset')->dropAllTables();

        // A non-empty, unrelated database is refused and left alone.
        DB::connection('install_reset')->statement('CREATE TABLE unrelated (id INT)');
        $this->writeSecret();
        $this->post('/install/unlock', ['secret' => $this->secret]);
        $this->post('/install', $form)->assertSessionHasErrors('db_database');
        $this->assertSame(['unrelated'], DatabaseTables::of('install_reset'));
        $this->assertFileDoesNotExist(config('starter.paths.env'));
        Schema::connection('install_reset')->drop('unrelated');

        // Before setup the application runs on a temporary key, as on a fresh host.
        $testKey = config('app.key');
        config(['app.key' => Installation::temporaryKey()]);
        $this->post('/install', $form)->assertStatus(303)->assertRedirect('/login');

        // Private configuration written atomically with a fresh key.
        $envFile = (string) file_get_contents(config('starter.paths.env'));
        $this->assertMatchesRegularExpression('/^APP_KEY="?base64:[A-Za-z0-9+\/=]{44}"?$/m', $envFile);
        $this->assertStringNotContainsString($testKey, $envFile, 'A new key is generated.');
        $this->assertStringContainsString('APP_DEBUG=false', $envFile);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE=true', $envFile);
        $this->assertSame('0600', substr(sprintf('%o', fileperms(config('starter.paths.env'))), -4));

        // Owner, workspace and installed marker exist; secret removed; installer closed.
        $db = DB::connection('install');
        $owner = $db->table('users')->where('email', 'owner@example.org')->first();
        $this->assertNotNull($owner);
        $this->assertSame(1, (int) $owner->is_operator);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertSame(1, $db->table('workspaces')->where('owner_user_id', $owner->id)->count());
        $this->assertTrue($db->table('settings')->where('key', 'installed_at')->exists());
        $this->assertFileDoesNotExist(config('starter.paths.setup_secret'));
        $this->assertFileExists(config('starter.paths.installed_flag'));

        // Revisiting after setup fails and leaks nothing, even with a new secret.
        $this->writeSecret();
        Installation::forgetState();
        $this->get('/install')->assertNotFound()->assertDontSee('APP_KEY');
        $this->post('/install/unlock', ['secret' => $this->secret])->assertNotFound();
        $this->post('/install', $form)->assertNotFound();

        Schema::connection('install_reset')->dropAllTables();
    }
}
