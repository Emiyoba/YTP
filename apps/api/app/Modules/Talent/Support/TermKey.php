<?php

namespace App\Modules\Talent\Support;

use Normalizer;

/**
 * Normalised comparison key for skill names, aliases and custom entries
 * (M2_PLAN §1b, D-056). Unicode NFKC, lower case, "&" read as "and", hyphens
 * and slashes read as spaces, other punctuation removed except `+`, `#` and a `.` that starts or
 * sits inside a word (so `C++`, `C#` and `.NET` stay distinct from `C`),
 * whitespace collapsed. "  Microsoft   EXCEL " → "microsoft excel".
 */
final class TermKey
{
    public static function of(string $value): string
    {
        $value = Normalizer::normalize($value, Normalizer::FORM_KC) ?: $value;
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace('&', ' and ', $value); // "M&E" = "M and E"
        $value = preg_replace('/[\/\-_–—]+/u', ' ', $value) ?? '';
        // Keep letters, numbers, marks, whitespace, + and #, and "." directly before a letter or digit.
        $value = preg_replace('/\.(?![\p{L}\p{N}])/u', '', $value) ?? '';
        $value = preg_replace('/[^\p{L}\p{M}\p{N}\s+#.]/u', '', $value) ?? '';
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return trim($value);
    }
}
