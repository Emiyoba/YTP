<?php

namespace App\Modules\Talent\Models;

use App\Modules\Talent\Moderation\Services\ModerationLifecycle;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A language on a youth profile (D-058, D-065, D-069): a reference language
 * or the user's own wording, usable immediately. Spoken or signed.
 *
 * @property string $id
 * @property string $user_id
 * @property ?string $language_id
 * @property ?string $custom_name
 * @property ?string $custom_key
 * @property string $mode
 * @property string $level
 * @property string $written
 * @property bool $is_first_language
 * @property int $position
 */
class TalentLanguage extends Model
{
    use HasUuids;

    public const MAX_PER_USER = 15;

    public const MODES = ['spoken', 'signed'];

    public const LEVELS = ['basic', 'intermediate', 'fluent'];

    public const WRITTEN = ['none', 'basic', 'intermediate', 'fluent'];

    protected $fillable = ['language_id', 'custom_name', 'mode', 'level', 'written', 'is_first_language'];

    protected function casts(): array
    {
        return ['is_first_language' => 'boolean', 'position' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (TalentLanguage $l) {
            $l->custom_key = $l->custom_name === null ? null : TermKey::of($l->custom_name);
        });
        // Checkpoint 4.3: an edited or linked wording supersedes a pending appeal and ends any
        // exception; deletion withdraws the appeal and ends the exception (M2_PLAN §1c rule 6).
        static::updated(function (TalentLanguage $l) {
            if ($l->wasChanged(['custom_name', 'language_id'])) {
                app(ModerationLifecycle::class)->wordingChanged('language', $l->id);
            }
        });
        static::deleted(fn (TalentLanguage $l) => app(ModerationLifecycle::class)->entryDeleted('language', $l->id));
    }

    /** @return BelongsTo<Language, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    /**
     * The active reference language whose name or alternative name normalises
     * to $key, or that catalogue managers have recorded as its standard
     * equivalent (Stage 4.2). Used only to OFFER a link; never applied
     * automatically.
     */
    public static function referenceMatching(string $key): ?Language
    {
        $byName = Language::where('status', ReferenceItem::ACTIVE)->get()->first(
            fn (Language $l) => TermKey::of($l->name) === $key
                || collect($l->alternative_names ?? [])->contains(fn ($n) => TermKey::of($n) === $key)
        );
        if ($byName !== null) {
            return $byName;
        }

        return CatalogueTerm::where('kind', 'language')->where('term_key', $key)->where('status', 'aliased')
            ->first()?->resultingLanguage()->where('status', ReferenceItem::ACTIVE)->first();
    }
}
