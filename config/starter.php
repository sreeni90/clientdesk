<?php

return [

    /*
    | The starter version this application was generated from. Generated apps
    | keep this value so template fixes can be tracked across repositories.
    */
    'version' => trim((string) @file_get_contents(base_path('STARTER_VERSION'))) ?: '0.0.0',

    /*
    | Private paths used by the installer. All live outside public/.
    */
    'paths' => [
        'env' => env('STARTER_ENV_PATH', base_path('.env')),
        'installed_flag' => storage_path('app/private/installer/installed.json'),
        'setup_secret' => storage_path('app/private/installer/setup-secret.txt'),
        'journal' => storage_path('app/private/installer/journal.json'),
        'lock' => storage_path('app/private/installer/install.lock'),
        'temporary_key' => storage_path('app/private/installer/temporary.key'),
    ],

    // Registration modes: open, invite, closed. Stored in the settings table after install.
    'registration_mode' => 'invite',

    // Who may create new workspaces: operators or verified (any verified account).
    'workspace_creation' => 'operators',

    'invitations' => [
        'expire_days' => 7,
    ],

    'deliveries' => [
        'max_tries' => 5,
        'lease_seconds' => 120,
        'batch_size' => 25,
    ],

    'scheduler' => [
        // The scheduler counts as stopped when its heartbeat is older than this.
        'stale_after_minutes' => 10,
    ],

    'uploads' => [
        'max_kilobytes' => 5120,
        // Extension => MIME types detected from the file content.
        'allowed' => [
            'pdf' => ['application/pdf'],
            'png' => ['image/png'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'gif' => ['image/gif'],
            'webp' => ['image/webp'],
            'txt' => ['text/plain'],
            'csv' => ['text/plain', 'text/csv', 'application/csv'],
        ],
    ],

];
