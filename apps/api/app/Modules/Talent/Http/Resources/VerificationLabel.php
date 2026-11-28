<?php

namespace App\Modules\Talent\Http\Resources;

/** How a record's verification state is presented. In M2 always self-declared (D-051). */
final class VerificationLabel
{
    /** @return array{status: string, label: string} */
    public static function for(string $status): array
    {
        return ['status' => $status, 'label' => $status === 'self_declared' ? 'Self-declared' : ucfirst($status)];
    }
}
