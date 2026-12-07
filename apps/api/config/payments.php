<?php

/*
 * M4 Payments and Credits core (M4_PLAN, D-115). No live payment provider is connected until it is
 * separately approved (D-013). The FakeGateway runs only in the local and testing environments
 * (F8); with no gateway configured, payments are unavailable.
 */
return [

    // fake (development and tests only) or empty. Real providers are added from official
    // documentation and sandbox credentials only.
    'gateway' => env('PAYMENT_GATEWAY', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'fake' : null),

    // F10: the person's payment and wallet features (routes and screens). Off on the development
    // database and in production until a live gateway and something to spend credits on exist; on in
    // API tests and in the isolated browser-test run.
    'user_features' => (bool) env('PAYMENTS_USER_FEATURES', env('APP_ENV') === 'testing'),

    // A pending payment is verified one last time and then expired after this many minutes (F12).
    'pending_expiry_minutes' => 30,

    'fake' => [
        // Signs the FakeGateway's callbacks. When empty, a key derived from APP_KEY is used.
        'secret' => env('PAYMENT_FAKE_SECRET'),
    ],

];
