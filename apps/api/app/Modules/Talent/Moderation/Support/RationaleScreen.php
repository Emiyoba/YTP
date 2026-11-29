<?php

namespace App\Modules\Talent\Moderation\Support;

use Normalizer;

/**
 * Screens a redaction rationale for the appeal wording (D-081 item 8).
 *
 * Both texts are normalised: Unicode NFKD; combining marks removed; full case
 * folding; every run of characters that are not letters or digits replaced by
 * one space; trimmed ("word form"). The "compact form" removes the spaces.
 *
 * A rationale is refused when (A) the wording's word form appears as a whole
 * word sequence in the rationale's word form, or (B) the wording's compact
 * form has at least COMPACT_MIN characters and appears anywhere in the
 * rationale's compact form.
 *
 * LIMITS: this reduces ACCIDENTAL copying only. It cannot detect misspellings
 * or inserted letters, letters replaced by digits or symbols, look-alike
 * letters from other scripts, reversed, translated, encoded or paraphrased
 * text, descriptions, partial quotes, or wordings with no letters or digits
 * (which are not screened at all). Rule B can refuse a legitimate rationale
 * where the compacted wording spans word boundaries. It does not guarantee
 * that the wording is never reproduced.
 */
final class RationaleScreen
{
    public const COMPACT_MIN = 4;

    public static function wordForm(string $value): string
    {
        $value = Normalizer::normalize($value, Normalizer::FORM_KD) ?: $value;
        $value = preg_replace('/\p{M}+/u', '', $value) ?? '';
        $value = mb_convert_case($value, MB_CASE_FOLD, 'UTF-8');
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? '';

        return trim($value);
    }

    public static function compactForm(string $value): string
    {
        return str_replace(' ', '', self::wordForm($value));
    }

    public static function repeats(string $rationale, ?string $wording): bool
    {
        $word = $wording === null ? '' : self::wordForm($wording);
        if ($word === '') {
            return false; // nothing to screen (no letters or digits)
        }
        if (str_contains(' '.self::wordForm($rationale).' ', ' '.$word.' ')) {
            return true;
        }
        $compact = str_replace(' ', '', $word);

        return mb_strlen($compact) >= self::COMPACT_MIN && str_contains(self::compactForm($rationale), $compact);
    }
}
