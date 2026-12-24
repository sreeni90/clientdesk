<?php

return [
    // Currency for a new workspace pipeline (ISO 4217). Managers can change it while no deal has an amount.
    'currency' => env('CLIENTDESK_CURRENCY', 'USD'),

    // How long an import preview and its temporary file are kept before they expire.
    'import_minutes' => (int) env('CLIENTDESK_IMPORT_MINUTES', 60),

    'portal' => [
        // A portal sign-in link works once, within this many minutes.
        'link_minutes' => (int) env('CLIENTDESK_PORTAL_LINK_MINUTES', 30),
        // A portal session ends after this many minutes without a visit.
        'idle_minutes' => (int) env('CLIENTDESK_PORTAL_IDLE_MINUTES', 120),
    ],

    'mail_sync' => [
        // Set to false to switch email sync off for the whole installation.
        'enabled' => (bool) env('CLIENTDESK_MAIL_SYNC', true),
        // Mail servers on private or local network addresses are refused unless the operator allows them.
        'allow_private_hosts' => (bool) env('CLIENTDESK_MAIL_SYNC_ALLOW_PRIVATE_HOSTS', false),
        // Messages read per run, so one run stays short on shared hosting.
        'batch_size' => (int) env('CLIENTDESK_MAIL_SYNC_BATCH', 50),
        // Larger messages are logged by their subject only; their text is not copied.
        'max_message_bytes' => (int) env('CLIENTDESK_MAIL_SYNC_MAX_BYTES', 2 * 1024 * 1024),
        // Without cron, opening Today or Contacts starts a sync when the last one is older than this.
        'stale_minutes' => (int) env('CLIENTDESK_MAIL_SYNC_STALE_MINUTES', 15),
        // How much of an email's text is copied to the timeline.
        'excerpt_chars' => 2000,
        'timeout_seconds' => 20,
    ],
];
