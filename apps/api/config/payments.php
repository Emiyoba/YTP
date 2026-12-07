<?php

use App\Modules\Credits\Services\CreditPurchaseFulfiller;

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

    // M4.4 (D-120): what delivers each payment purpose once it succeeds (and takes it back after a
    // refund). The payments module never depends on what was bought.
    'fulfillers' => [
        'credit_purchase' => CreditPurchaseFulfiller::class,
    ],

    // F2: the request's country header (for example CF-IPCountry) may be used to suggest a billing
    // country only when the hosting sets it and strips any copy sent by the browser. Off by default.
    // The person always confirms the country at checkout; no location is stored.
    'trust_country_header' => (bool) env('PAYMENTS_TRUST_COUNTRY_HEADER', false),
    'country_header' => env('PAYMENTS_COUNTRY_HEADER', 'CF-IPCountry'),

    // M4.8 (D-124, P4): the everyday price limits in minor units, checked by the API and shown on the
    // price screen. The database refuses anything above 10,000,000 minor units whatever this says.
    'price_limits' => [
        'ZMW' => [100, 10000000],   // K1.00 to K100,000.00
        'USD' => [50, 500000],      // US$0.50 to US$5,000.00
    ],

    'fake' => [
        // Signs the FakeGateway's callbacks. When empty, a key derived from APP_KEY is used.
        'secret' => env('PAYMENT_FAKE_SECRET'),
    ],

];
