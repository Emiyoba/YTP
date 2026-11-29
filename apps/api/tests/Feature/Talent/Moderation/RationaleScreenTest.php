<?php

namespace Tests\Feature\Talent\Moderation;

use App\Modules\Talent\Moderation\Support\RationaleScreen;
use PHPUnit\Framework\TestCase;

/**
 * D-081 item 8: what the rationale screen detects, and the documented
 * limits it does NOT cover (asserted, so the documentation stays honest).
 */
class RationaleScreenTest extends TestCase
{
    public function test_normalisation_steps(): void
    {
        $this->assertSame('cafe strasse fi 2', RationaleScreen::wordForm('  CAFÉ — Straße; ﬁ ²!! '));
        $this->assertSame('cafestrassefi2', RationaleScreen::compactForm('CAFÉ — Straße; ﬁ ²'));
        $this->assertSame('', RationaleScreen::wordForm('++ … !!'));
    }

    public function test_detected_variants(): void
    {
        $wording = 'Bad Word';
        foreach ([
            'The entry said bad word in full.',          // exact
            'It read BAD WORD.',                          // case
            'It read "bád wörd".',                       // accents
            'It read ＢＡＤ ＷＯＲＤ',                       // full-width
            'Text: bad   word, again',                    // spacing and punctuation
            'Spelled b-a-d-w-o-r-d to evade',              // compact rule
            'Joined as BadWord here',                      // compact rule
            'Dotted b.a.d.w.o.r.d',                        // compact rule
        ] as $rationale) {
            $this->assertTrue(RationaleScreen::repeats($rationale, $wording), $rationale);
        }
    }

    public function test_short_wordings_use_whole_words_only(): void
    {
        $this->assertTrue(RationaleScreen::repeats('Legal asked to remove "abc" now.', 'ABC'));
        $this->assertFalse(RationaleScreen::repeats('The abcdef matter is legal.', 'abc'), 'under 4 compact characters: whole words only');
    }

    public function test_ordinary_rationales_pass(): void
    {
        $this->assertFalse(RationaleScreen::repeats('Court order received; remove the snapshot.', 'Bad Word'));
        $this->assertFalse(RationaleScreen::repeats('Data subject request under the data protection policy.', 'Bad Word'));
    }

    public function test_documented_limits_are_not_detected(): void
    {
        $wording = 'Bad Word';
        foreach ([
            'misspelt as bda wrod',              // misspelling
            'b4d w0rd',                          // digits for letters
            'b@d w*rd',                          // symbols for letters
            'Ваd Wоrd (Cyrillic look-alikes)',   // other scripts
            'drow dab',                          // reversed
            'the word starting with b',          // description
            'just bad',                          // partial quote
        ] as $rationale) {
            $this->assertFalse(RationaleScreen::repeats($rationale, $wording), "documented limit: {$rationale}");
        }
        $this->assertFalse(RationaleScreen::repeats('contains ++ and !!', '++'), 'wordings without letters or digits are not screened');
        $this->assertFalse(RationaleScreen::repeats('anything', null));
    }

    public function test_documented_false_positive_of_the_compact_rule(): void
    {
        $this->assertTrue(RationaleScreen::repeats('This is a contest of rules.', 'test'), 'compact match across word boundaries (documented)');
    }
}
