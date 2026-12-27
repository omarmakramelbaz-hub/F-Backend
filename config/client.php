<?php

// Whose copy of GO ERP this is. Every restaurant runs the same code with its own database, storage and address, and
// its own values here. Without them it is Fasakhansta's own site, as it always was.
$own = env('CLIENT_CODE', 'fasakhansta') === 'fasakhansta';

return [
    'code' => env('CLIENT_CODE', 'fasakhansta'),
    'name_ar' => env('CLIENT_NAME_AR', $own ? 'فسخانستا' : 'GO ERP'),
    'name_en' => env('CLIENT_NAME_EN', $own ? 'Fasakhansta' : 'GO ERP'),
    // The logo on receipts, relative to public/ (black on transparent, for thermal paper).
    'logo' => env('CLIENT_LOGO', $own ? 'dashboard/branding/fasakhansta-logo-transparent.png' : 'dashboard/branding/go-erp-icon.png'),
    // The «GO ERP clients» page: only on the main owner's own dashboard.
    'registry' => (bool) env('CLIENTS_REGISTRY', false),
];
