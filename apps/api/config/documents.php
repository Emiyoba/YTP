<?php

/*
 * Private documents (M2 Stage 6, D-088). Checkpoint 6.1: the malware scanner.
 *
 * The scanner fails closed (D-038): only an exact clean reply counts as clean,
 * and any error, timeout or unrecognised reply is never treated as clean.
 */
return [
    'scanner' => [
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
        'connect_timeout' => (float) env('CLAMAV_CONNECT_TIMEOUT', 3),
        'read_timeout' => (int) env('CLAMAV_READ_TIMEOUT', 30),
        'chunk_bytes' => 8192,
        // Upper bound sent to the scanner. Uploads are at most 5 MB (D-039); clamd's
        // StreamMaxLength is 6 MB (docker-compose.yml), so anything larger is refused.
        'max_stream_bytes' => 6 * 1024 * 1024,
    ],
];
