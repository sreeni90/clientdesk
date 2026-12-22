<?php

namespace App\Console\Commands;

use App\Support\Installation;
use App\Support\Installer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Command-line setup for developers and hosts with shell access. Shell access
 * already proves control, so no setup secret is needed. The database must be
 * configured in .env first.
 */
class InstallCommand extends Command
{
    protected $signature = 'starter:install
        {--name= : Owner name}
        {--email= : Owner email}
        {--password= : Owner password (prompted when omitted)}
        {--workspace= : First workspace name}
        {--timezone=UTC : Owner and workspace timezone}';

    protected $description = 'Install the application from the command line';

    public function handle(Installer $installer): int
    {
        if (Installation::isInstalled()) {
            $this->error('This application is already installed.');

            return self::FAILURE;
        }

        $data = [
            'owner_name' => $this->option('name') ?: $this->ask('Owner name'),
            'owner_email' => $this->option('email') ?: $this->ask('Owner email'),
            'owner_password' => $this->option('password') ?: $this->secret('Owner password (12+ characters, mixed case and a number)'),
            'workspace_name' => $this->option('workspace') ?: $this->ask('First workspace name', 'My workspace'),
            'timezone' => $this->option('timezone'),
        ];

        $validator = Validator::make($data, [
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'max:1024', Password::min(12)->mixedCase()->numbers()],
            'workspace_name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', 'timezone:all'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $installer->runFromCli($validator->validated());
        $this->info('Installed. Sign in as '.$data['owner_email'].'.');

        return self::SUCCESS;
    }
}
