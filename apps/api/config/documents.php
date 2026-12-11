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

    /*
     * Checkpoint 6.2: private documents (D-039, D-088).
     */
    'disk' => 's3-private',

    // Accepted types: canonical extension => [content type, signature at byte 0].
    // The extension, the type PHP's fileinfo detects and the signature must all agree.
    'types' => [
        'pdf' => ['mime' => 'application/pdf', 'signature' => '%PDF-', 'extensions' => ['pdf']],
        'jpg' => ['mime' => 'image/jpeg', 'signature' => "\xFF\xD8\xFF", 'extensions' => ['jpg', 'jpeg']],
        'png' => ['mime' => 'image/png', 'signature' => "\x89PNG\r\n\x1A\n", 'extensions' => ['png']],
    ],

    // Uploaded CVs (Stage 7, M2_PLAN §4 and §1f): PDF or Word (DOCX). A DOCX must look like a Word
    // document and contain no macros; its archive entry names are checked, nothing is extracted.
    'cv_types' => [
        'pdf' => ['mime' => 'application/pdf', 'signature' => '%PDF-', 'extensions' => ['pdf']],
        'docx' => [
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'signature' => "PK\x03\x04",
            'extensions' => ['docx'],
        ],
    ],

    // Organisation logos (M3.1): images only.
    'logo_types' => [
        'jpg' => ['mime' => 'image/jpeg', 'signature' => "\xFF\xD8\xFF", 'extensions' => ['jpg', 'jpeg']],
        'png' => ['mime' => 'image/png', 'signature' => "\x89PNG\r\n\x1A\n", 'extensions' => ['png']],
    ],
    'max_file_bytes' => 5 * 1024 * 1024,      // 5 MB per file (D-039)
    'quota_bytes' => 50 * 1024 * 1024,        // 50 MB per user: pending, clean and failed (D-088)
    'organisation_quota_bytes' => 200 * 1024 * 1024, // 200 MB per organisation mentorship library (M7.6b, N4)
    'uploads_per_minute' => 10,
    'manual_retries_per_day' => 3,
    'download_link_minutes' => 5,             // D-040, M2_PLAN §2
    'requeue_after_minutes' => 30,            // re-queue a stalled pending scan
    'fail_pending_after_hours' => 24,         // a document never scanned in 24 h becomes failed
    'expire_failed_after_days' => 30,         // stored file of a failed document removed after 30 days
    'show_infected_for_days' => 30,           // the owner sees an infected file was removed
    'orphan_min_age_minutes' => 60,           // never purge files younger than this (uploads in progress)
];
