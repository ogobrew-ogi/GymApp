<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Web Push (VAPID)
|--------------------------------------------------------------------------
|
| Generate a key pair once per server with `php artisan push:vapid-keys`
| and put it in .env. Without keys, push is simply switched off: the
| Profile screen says so and nothing is sent.
|
*/

return [
    'public_key' => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // A contact for the push services: an https URL or a mailto: address.
    'subject' => env('VAPID_SUBJECT', env('APP_URL')),

    // Push services this app will deliver to. The server POSTs to the
    // endpoint a browser hands us, so only well-known push hosts are
    // accepted — never an arbitrary URL.
    'allowed_hosts' => [
        'fcm.googleapis.com',          // Chrome, Edge (Android), Samsung Internet, Opera
        'android.googleapis.com',      // older Chrome endpoints
        '.push.apple.com',             // Safari / iPhone home-screen apps
        '.push.services.mozilla.com',  // Firefox
        'push.services.mozilla.com',
        '.notify.windows.com',         // Edge on Windows
    ],
];
