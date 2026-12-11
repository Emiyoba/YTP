<?php

namespace App\Modules\Mentorship\Support;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who owns library items and modules (M7.6b, N2): a mentor, or an organisation acted for by one of its
 * content managers. `actor` is always the signed-in person, recorded as the creator or uploader.
 */
final class ContentOwner
{
    private function __construct(public readonly User $actor, public readonly ?Organisation $organisation) {}

    public static function person(User $user): self
    {
        return new self($user, null);
    }

    public static function organisation(Organisation $organisation, User $contentManager): self
    {
        return new self($contentManager, $organisation);
    }

    public function isOrganisation(): bool
    {
        return $this->organisation !== null;
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return Builder<T>
     */
    public function scope(Builder $query): Builder
    {
        return $this->organisation !== null
            ? $query->where('owner_organisation_id', $this->organisation->id)
            : $query->where('owner_user_id', $this->actor->id);
    }

    /** @return array{owner_user_id: ?string, owner_organisation_id: ?string, created_by: string} */
    public function columns(): array
    {
        return [
            'owner_user_id' => $this->organisation === null ? $this->actor->id : null,
            'owner_organisation_id' => $this->organisation?->id,
            'created_by' => $this->actor->id,
        ];
    }
}
