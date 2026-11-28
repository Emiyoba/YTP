<?php

/*
|--------------------------------------------------------------------------
| Custom-entry moderation (M2 checkpoint 4.3, M2_PLAN §1c, D-077)
|--------------------------------------------------------------------------
|
| Exception HMAC keys: a DEDICATED, versioned key set, never APP_KEY, so
| application deployments and APP_KEY changes never affect matching.
|
|   MODERATION_HMAC_KEYS     comma-separated "version:base64key" pairs,
|                            for example "v1:<44 base64 chars>,v2:<...>".
|                            Each key must decode to at least 32 bytes.
|   MODERATION_HMAC_CURRENT  the version used for NEW exceptions.
|
| Rotation: add a new version, make it current, run
| `php artisan ytp:rekey-moderation-exceptions`, and remove an old version
| only when no exception references it. If a version an exception needs is
| missing, matching fails closed (the entry stays hidden from others).
| Keys are production secrets: keep them out of Git and back them up with the
| other secrets (M11).
*/

return [
    'hmac_keys' => env('MODERATION_HMAC_KEYS', ''),
    'hmac_current' => env('MODERATION_HMAC_CURRENT', ''),
];
