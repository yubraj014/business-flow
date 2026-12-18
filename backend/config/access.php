<?php

return [
    // ACC-06: how long an invitation link works
    'invitation_hours' => (int) env('INVITATION_HOURS', 72),

    // Where the React app runs for a business; {domain} becomes e.g. acme.localhost
    'frontend_url' => env('FRONTEND_URL_TEMPLATE', 'http://{domain}:5173'),
];
