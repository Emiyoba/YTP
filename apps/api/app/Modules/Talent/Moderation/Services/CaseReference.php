<?php

namespace App\Modules\Talent\Moderation\Services;

use App\Modules\Talent\Moderation\Models\ModerationAppeal;
use RuntimeException;

/**
 * Pseudonymous, random case references such as MOD-7K3Q9X (M2_PLAN §1c rules
 * 13, 17). A reference identifies a case for support conversations; it is
 * never an access key and reveals nothing about the person.
 */
final class CaseReference
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // no 0/O, 1/I/L

    public static function generate(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $reference = "MOD-{$code}";
            if (! ModerationAppeal::where('case_reference', $reference)->exists()) {
                return $reference;
            }
        }
        throw new RuntimeException('Could not allocate a unique case reference.');
    }
}
