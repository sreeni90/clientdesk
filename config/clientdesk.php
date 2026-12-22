<?php

return [
    // Currency for a new workspace pipeline (ISO 4217). Managers can change it while no deal has an amount.
    'currency' => env('CLIENTDESK_CURRENCY', 'USD'),

    // How long an import preview and its temporary file are kept before they expire.
    'import_minutes' => (int) env('CLIENTDESK_IMPORT_MINUTES', 60),
];
