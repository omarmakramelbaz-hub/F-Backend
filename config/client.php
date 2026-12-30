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
    // The restaurant hosted on the main site that this request works for (App\Support\HostedRestaurant sets it).
    'hosted' => null,
    // Set for a request that came through that restaurant's public address, /r/<code>.
    'visited' => false,
    // The restaurant's own domain, when the request came to it, and then this site's address.
    'domain' => null,
    'home_url' => null,
    // Where a restaurant's domain must point.
    'server_ip' => env('CLIENTS_SERVER_IP', '187.127.92.124'),
    // Their databases' names start with this; the site's database user needs its rights on them.
    'database_prefix' => env('CLIENTS_DATABASE_PREFIX', 'goerp_'),
    // The «GO ERP clients» page: only on the main owner's own dashboard.
    'registry' => (bool) env('CLIENTS_REGISTRY', false),
];
