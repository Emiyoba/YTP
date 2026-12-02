<?php

namespace App\Modules\Registry\Support;

/** Registry reason categories and role labels (D-098). Matches the database CHECK constraint. */
final class RegistryReasons
{
    public const CATEGORIES = [
        'verification' => 'Verification',
        'support_request' => 'Support request from the young person',
        'data_protection_request' => 'Data protection request',
        'safeguarding' => 'Safeguarding concern',
        'other' => 'Other',
    ];

    /** The registry roles, most specific first; the label is what young people see (D-089, D-091). */
    public const ROLES = [
        'verification_officer' => 'Verification Officer',
        'registry_officer' => 'Registry Officer',
    ];
}
