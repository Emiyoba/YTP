<?php

namespace App\Modules\Mentorship\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A library item (M7.6a, M7_6_PLAN §4.2, D-170) of a mentor or, from M7.6b, of an organisation (N2): a file or a
 * link, with the usage declaration. The owner keeps it; uploading never transfers ownership to Miotech (M7_PLAN §4.6).
 *
 * @property string $id
 * @property ?string $owner_user_id
 * @property ?string $owner_organisation_id
 * @property ?string $created_by
 * @property string $kind
 * @property string $title
 * @property ?string $description
 * @property ?string $topic_id
 * @property string $usage
 * @property ?string $licence
 * @property string $status
 * @property int $version
 * @property ?string $contributed_by_organisation_id
 */
class MentorshipMaterial extends Model
{
    use HasUuids;

    public const FILE = 'file';

    public const LINK = 'link';

    public const ACTIVE = 'active';

    public const ARCHIVED = 'archived';

    public const USAGES = ['own', 'permission', 'open_licence'];

    public const MAX_PER_OWNER = 200;

    protected $fillable = ['owner_user_id', 'owner_organisation_id', 'created_by', 'kind', 'title', 'description', 'topic_id', 'usage', 'licence', 'status', 'version', 'contributed_by_organisation_id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'hidden_at' => 'datetime'];
    }

    /** @return HasMany<MentorshipMaterialVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MentorshipMaterialVersion::class, 'material_id')->orderByDesc('version');
    }

    /** M7.9a (T7): hidden by moderation; only its owner can open it, and it cannot be shared. */
    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function current(): ?MentorshipMaterialVersion
    {
        return MentorshipMaterialVersion::where('material_id', $this->id)->where('version', $this->version)->first();
    }
}
