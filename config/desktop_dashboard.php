<?php
return [
    'enabled' => env('DESKTOP_DASHBOARD_ENABLED', false),
    // Protocol 2 remains closed until shared data, journal, native and print acceptance complete.
    'workspace_enabled' => env('DESKTOP_DASHBOARD_WORKSPACE_ENABLED', false),
    // Never infer local mode from a browser header or a request parameter.
    'local' => env('DESKTOP_DASHBOARD_LOCAL', false),
    'device_id' => env('DESKTOP_DASHBOARD_DEVICE_ID'),
    // A restaurant hosted on this site (App\Support\HostedRestaurant): the program's page and its installers, nothing else here.
    'downloads' => false,
    'protocol' => 1,
];
