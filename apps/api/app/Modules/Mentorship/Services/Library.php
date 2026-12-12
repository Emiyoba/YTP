<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMaterial as Material;
use App\Modules\Mentorship\Models\MentorshipMaterialProgress as Progress;
use App\Modules\Mentorship\Models\MentorshipMaterialShare as Share;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion as Version;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorshipProgrammeResource;
use App\Modules\Mentorship\Support\ContentOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Mentorship libraries (M7_6_PLAN §4.2, §4.3, D-170): a mentor's personal library (M7.6a) and, from M7.6b, an
 * organisation's library kept by its content managers (N2). Items are files or links with a usage
 * declaration, replaced by new versions, archived and restored. Mentors share their own items, and an
 * affiliated mentor shares the organisation's active items in mentorships that came through it (N5, N9).
 * Access ends when a share is withdrawn or the mentorship ends (N6). The mentor sees when the mentee first
 * opened an item and marked it done (N12).
 */
class Library
{
    public function __construct(
        private readonly MentorshipFiles $files,
        private readonly MentorshipWork $work,
        private readonly WorkNotices $notices,
    ) {}

    /** @return Collection<int, Material> */
    public function list(ContentOwner $owner): Collection
    {
        return $owner->scope(Material::query())->orderByRaw("status = 'archived'")->orderByDesc('updated_at')->get();
    }

    public function own(ContentOwner $owner, string $materialId, bool $lock = false): Material
    {
        $query = $owner->scope(Material::whereKey($materialId));
        $material = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($material === null, 404);

        return $material;
    }

    /**
     * Adds a file or a link. A file is stored first; if the material cannot be created, the file becomes a tombstone.
     *
     * @param  array{kind: string, title: string, description?: ?string, topic_id?: ?string, usage: string, licence?: ?string, url?: ?string}  $data
     * @return array{0: Material, 1: ?string}
     */
    public function create(ContentOwner $owner, array $data, ?UploadedFile $file): array
    {
        if ($owner->scope(Material::query())->count() >= Material::MAX_PER_OWNER) {
            throw ValidationException::withMessages(['title' => 'A library can hold at most '.Material::MAX_PER_OWNER.' items. Delete or archive some first.']);
        }
        [$document, $url] = $this->source($owner, $data['kind'], $file, $data['url'] ?? null);
        try {
            $material = DB::transaction(function () use ($owner, $data, $document, $url) {
                $material = Material::create($owner->columns() + [
                    'kind' => $data['kind'], 'title' => trim($data['title']),
                    'description' => $data['description'] ?? null, 'topic_id' => $data['topic_id'] ?? null,
                    'usage' => $data['usage'], 'licence' => $data['usage'] === 'open_licence' ? trim((string) ($data['licence'] ?? '')) : null,
                    'status' => Material::ACTIVE, 'version' => 1,
                ]);
                Version::create(['material_id' => $material->id, 'version' => 1, 'document_id' => $document?->id, 'url' => $url, 'actor_id' => $owner->actor->id]);

                return $material;
            });
        } catch (Throwable $e) {
            if ($document !== null) {
                $this->files->discard($owner->actor, $document);
            }
            throw $e;
        }

        return [$material, $this->work->onlineOnlyWarning($data['title'], $data['description'] ?? null)];
    }

    /** @param array{title: string, description?: ?string, topic_id?: ?string, usage: string, licence?: ?string} $data @return array{0: Material, 1: ?string} */
    public function update(ContentOwner $owner, string $materialId, array $data): array
    {
        $material = $this->own($owner, $materialId);
        $material->forceFill([
            'title' => trim($data['title']), 'description' => $data['description'] ?? null, 'topic_id' => $data['topic_id'] ?? null,
            'usage' => $data['usage'], 'licence' => $data['usage'] === 'open_licence' ? trim((string) ($data['licence'] ?? '')) : null,
        ])->save();

        return [$material, $this->work->onlineOnlyWarning($data['title'], $data['description'] ?? null)];
    }

    /** Replaces the file or link; earlier versions are kept, and shares and modules serve the new one. */
    public function addVersion(ContentOwner $owner, string $materialId, ?UploadedFile $file, ?string $url, ?string $note): Material
    {
        $kind = $this->own($owner, $materialId)->kind;
        [$document, $link] = $this->source($owner, $kind, $file, $url);
        try {
            return DB::transaction(function () use ($owner, $materialId, $document, $link, $note) {
                $material = $this->own($owner, $materialId, true);
                if ($material->status !== Material::ACTIVE) {
                    throw ValidationException::withMessages(['material' => 'Restore this item before replacing it.']);
                }
                $next = $material->version + 1;
                Version::create(['material_id' => $material->id, 'version' => $next, 'document_id' => $document?->id, 'url' => $link, 'note' => $note, 'actor_id' => $owner->actor->id]);
                $material->forceFill(['version' => $next])->save();

                return $material;
            });
        } catch (Throwable $e) {
            if ($document !== null) {
                $this->files->discard($owner->actor, $document);
            }
            throw $e;
        }
    }

    public function setArchived(ContentOwner $owner, string $materialId, bool $archived): Material
    {
        $material = $this->own($owner, $materialId);
        $material->forceFill(['status' => $archived ? Material::ARCHIVED : Material::ACTIVE])->save();

        return $material;
    }

    /** Only an item never shared and not used by a module can be deleted; its files become tombstones. */
    public function delete(ContentOwner $owner, string $materialId): void
    {
        $documents = DB::transaction(function () use ($owner, $materialId) {
            $material = $this->own($owner, $materialId, true);
            if (Share::where('material_id', $material->id)->exists()) {
                throw ValidationException::withMessages(['material' => 'This item has been shared, so it is kept. Archive it instead.']);
            }
            if (MentorshipModuleItem::where('material_id', $material->id)->exists()) {
                throw ValidationException::withMessages(['material' => 'This item is used in a module, so it is kept. Archive it instead.']);
            }
            if (MentorshipProgrammeResource::where('material_id', $material->id)->exists()) {
                throw ValidationException::withMessages(['material' => 'This item has been part of a programme, so it is kept. Archive it instead.']);
            }
            $ids = Version::where('material_id', $material->id)->whereNotNull('document_id')->pluck('document_id')->all();
            $material->delete();

            return Document::whereIn('id', $ids)->whereNull('deleted_at')->get();
        });
        foreach ($documents as $document) {
            $this->files->discard($owner->actor, $document);
        }
    }

    /**
     * An item this mentor may share, or 404: their own, or (N9) an active item of an organisation they hold an
     * active affiliation with.
     */
    public function shareable(User $mentor, string $materialId, bool $lock = false): Material
    {
        $query = Material::whereKey($materialId)->where(fn ($q) => $q->where('owner_user_id', $mentor->id)
            ->orWhereIn('owner_organisation_id', self::affiliatedOrganisations($mentor->id)));
        $material = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($material === null, 404);

        return $material;
    }

    /** The organisations the mentor holds an active affiliation with (a subquery). */
    public static function affiliatedOrganisations(string $mentorId): Builder
    {
        return MentorAffiliation::where('user_id', $mentorId)->where('status', MentorAffiliation::ACTIVE)->select('organisation_id');
    }

    /** @param list<string> $mentorshipIds @return Collection<int, Share> */
    public function share(User $mentor, string $materialId, array $mentorshipIds): Collection
    {
        [$created, $material] = DB::transaction(function () use ($mentor, $materialId, $mentorshipIds) {
            $material = $this->shareable($mentor, $materialId, true);
            if ($material->status !== Material::ACTIVE) {
                throw ValidationException::withMessages(['material' => 'Restore this item before sharing it.']);
            }
            if ($material->isHidden()) {
                throw ValidationException::withMessages(['material' => 'YTP has hidden this item, so it cannot be shared.']);
            }
            if ($material->kind === Material::FILE && ! $material->current()?->document?->isUsable()) {
                throw ValidationException::withMessages(['material' => 'This file can be shared once its security check has passed.']);
            }
            $ids = array_values(array_unique($mentorshipIds));
            $mentorships = Mentorship::with('mentee')->whereIn('id', $ids)->where('mentor_id', $mentor->id)
                ->whereIn('status', Mentorship::OPEN)->whereNotNull('mentee_id')
                // N9: an organisation's item only in mentorships that came through that organisation.
                ->when($material->owner_organisation_id !== null, fn ($q) => $q->where('organisation_id', $material->owner_organisation_id))
                ->lockForUpdate()->get();
            if ($mentorships->count() !== count($ids)) {
                throw ValidationException::withMessages(['mentorship_ids' => $material->owner_organisation_id !== null
                    ? 'An organisation\'s materials can be shared only in your active or paused mentorships that came through that organisation.'
                    : 'Choose only your own active or paused mentorships.']);
            }
            $created = collect();
            foreach ($mentorships as $m) {
                if (Share::where('material_id', $material->id)->where('mentorship_id', $m->id)->whereNull('withdrawn_at')->exists()) {
                    continue;
                }
                $share = Share::create(['material_id' => $material->id, 'mentorship_id' => $m->id, 'shared_by' => $mentor->id, 'shared_at' => now()]);
                Progress::create(['share_id' => $share->id, 'mentee_id' => $m->mentee_id]);
                $this->work->mentorshipEvent($m, $mentor, 'material_shared', mb_substr($material->title, 0, 200), ['material_id' => $material->id]);
                $created->push([$share, $m]);
            }

            return [$created, $material];
        });
        foreach ($created as [, $m]) {
            $this->notices->materialShared($m, $material->title, $mentor, $m->mentee);
        }

        return $created->map(fn ($pair) => $pair[0]);
    }

    /** The mentor of the mentorship withdraws a share; the mentee loses access at once. Returns the mentorship id. */
    public function withdraw(User $mentor, string $shareId): string
    {
        return DB::transaction(function () use ($mentor, $shareId) {
            $share = Share::whereKey($shareId)->whereIn('mentorship_id', Mentorship::where('mentor_id', $mentor->id)->select('id'))->lockForUpdate()->first();
            abort_if($share === null, 404);
            if ($share->programme_resource_id !== null && $share->withdrawn_at === null) {
                throw ValidationException::withMessages(['share' => 'This item comes from the programme. Only its managers can remove it.']);
            }
            if ($share->withdrawn_at === null) {
                $share->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $mentor->id, 'withdraw_kind' => 'withdrawn'])->save();
                $m = Mentorship::findOrFail($share->mentorship_id);
                $this->work->mentorshipEvent($m, $mentor, 'material_withdrawn', null, ['material_id' => $share->material_id]);
            }

            return $share->mentorship_id;
        });
    }

    /** N6: open shares end with the mentorship, in its transaction (end, block, role loss, deleted account). */
    public function endForMentorship(Mentorship $mentorship, ?User $actor): void
    {
        Share::where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')
            ->update(['withdrawn_at' => now(), 'withdrawn_by' => $actor?->id, 'withdraw_kind' => 'mentorship_ended', 'updated_at' => now()]);
    }

    /**
     * Opens a shared item for a participant: the mentee's first opening is recorded (N12).
     *
     * @return array{url: string, expires_at: ?string}
     */
    public function open(User $user, string $shareId): array
    {
        [$share, $material, $mentorship] = $this->visibleShare($user, $shareId);
        abort_unless($share->isOpen() && $mentorship->isOpen(), 404);
        if ($mentorship->mentee_id === $user->id) {
            Progress::where('share_id', $share->id)->whereNull('first_opened_at')->update(['first_opened_at' => now(), 'updated_at' => now()]);
        }

        return $this->openCurrent($user, $material, 'material');
    }

    /** @return array{url: string, expires_at: ?string} */
    public function openCurrent(User $user, Material $material, string $why): array
    {
        // M7.9a (T7): a hidden item opens only for its owner (openOwn), never through a share, module or programme.
        abort_if($material->isHidden(), 404);
        $current = $material->current();
        if ($material->kind === Material::LINK) {
            return ['url' => (string) $current?->url, 'expires_at' => null];
        }
        abort_if($current?->document === null, 404);

        return $this->files->link($user, $current->document, $why);
    }

    /** The mentee marks a shared item done or not done. Returns the mentorship id. */
    public function setDone(User $user, string $shareId, bool $done): string
    {
        [$share, , $mentorship] = $this->visibleShare($user, $shareId);
        if ($mentorship->mentee_id !== $user->id || ! $share->isOpen() || ! $mentorship->isOpen()) {
            throw ValidationException::withMessages(['share' => 'Only the mentee marks shared items, while they are available.']);
        }
        Progress::where('share_id', $share->id)->update(['done_at' => $done ? now() : null, 'first_opened_at' => DB::raw('COALESCE(first_opened_at, now())'), 'updated_at' => now()]);

        return $mentorship->id;
    }

    /** The owner opens any version of their own item. @return array{url: string, expires_at: ?string} */
    public function openOwn(ContentOwner $owner, string $materialId, ?int $version): array
    {
        $material = $this->own($owner, $materialId);
        $row = Version::with('document')->where('material_id', $material->id)->where('version', $version ?? $material->version)->first();
        abort_if($row === null, 404);
        if ($row->url !== null) {
            return ['url' => $row->url, 'expires_at' => null];
        }
        abort_if($row->document === null, 404);

        return $this->files->link($owner->actor, $row->document, 'material_owner');
    }

    /**
     * What the mentor of an open mentorship may still share into it (M7.6b): their own active items and, for a
     * mentorship that came through an organisation they are affiliated with, that organisation's (N9).
     *
     * @return Collection<int, Material>
     */
    public function optionsFor(User $mentor, Mentorship $mentorship): Collection
    {
        if ($mentorship->mentor_id !== $mentor->id || ! $mentorship->isOpen()) {
            return collect();
        }
        $orgId = $mentorship->organisation_id !== null
            && MentorAffiliation::where('user_id', $mentor->id)->where('organisation_id', $mentorship->organisation_id)->where('status', MentorAffiliation::ACTIVE)->exists()
            ? $mentorship->organisation_id : null;
        $open = Share::where('mentorship_id', $mentorship->id)->whereNull('withdrawn_at')->select('material_id');

        return Material::where('status', Material::ACTIVE)->whereNull('hidden_at')
            ->where(fn ($q) => $q->where('owner_user_id', $mentor->id)->when($orgId !== null, fn ($o) => $o->orWhere('owner_organisation_id', $orgId)))
            ->whereNotIn('id', $open)->orderBy('title')->limit(300)->get()
            ->filter(fn (Material $m) => $m->kind === Material::LINK || $m->current()?->document?->isUsable())->values();
    }

    /**
     * What one participant sees of a mentorship's shared items: the mentee sees open ones and ended ones as
     * "no longer available" with their progress; the mentor sees their shares with opened and done.
     *
     * @return list<array<string, mixed>>
     */
    public function forMentorship(User $viewer, Mentorship $mentorship): array
    {
        $asMentor = $mentorship->mentor_id === $viewer->id;
        $shares = Share::with('material')->where('mentorship_id', $mentorship->id)->orderByDesc('shared_at')->orderByDesc('id')->limit(200)->get();
        $progress = Progress::whereIn('share_id', $shares->pluck('id'))->get()->keyBy('share_id');

        return $shares->map(function (Share $s) use ($asMentor, $progress, $mentorship) {
            $p = $progress->get($s->id);
            $available = $s->isOpen() && $mentorship->isOpen() && $s->material !== null && ! $s->material->isHidden();
            $current = $available ? $s->material->current() : null;

            return [
                'id' => $s->id,
                // M7.9a (T2): what the mentee reports when reporting the item.
                'material_id' => $s->material_id,
                'available' => $available,
                'title' => $s->material?->title ?? 'Deleted item',
                'description' => $available ? $s->material->description : null,
                'kind' => $s->material?->kind,
                'from_organisation' => $s->material?->owner_organisation_id !== null,
                'from_programme' => $s->programme_resource_id !== null,
                'version' => $available ? $s->material->version : null,
                'updated_at' => $current?->created_at?->toIso8601ZuluString(),
                'shared_at' => $s->shared_at->toIso8601ZuluString(),
                'withdrawn' => ! $s->isOpen(),
                'first_opened_at' => $p?->first_opened_at?->toIso8601ZuluString(),
                'done_at' => $p?->done_at?->toIso8601ZuluString(),
                'can' => array_values(array_filter([
                    $available ? 'open' : null,
                    $available && ! $asMentor ? ($p?->done_at ? 'undone' : 'done') : null,
                    $asMentor && $s->isOpen() && $s->programme_resource_id === null ? 'withdraw' : null,
                ])),
            ];
        })->values()->all();
    }

    /** A share in a mentorship the user takes part in (404 otherwise). @return array{0: Share, 1: Material, 2: Mentorship} */
    private function visibleShare(User $user, string $shareId): array
    {
        $share = Share::with('material')->find($shareId);
        abort_if($share === null || $share->material === null, 404);
        $mentorship = $this->work->mentorship($user, $share->mentorship_id);

        return [$share, $share->material, $mentorship];
    }

    /** @return array{0: ?Document, 1: ?string} */
    private function source(ContentOwner $owner, string $kind, ?UploadedFile $file, ?string $url): array
    {
        if ($kind === Material::LINK) {
            if ($url === null || trim($url) === '') {
                throw ValidationException::withMessages(['url' => 'Give the link.']);
            }

            return [null, MentorshipFiles::checkedLink($url, 'url')];
        }
        if ($file === null) {
            throw ValidationException::withMessages(['file' => 'Choose a file.']);
        }

        return [$owner->isOrganisation() ? $this->files->uploadForOrganisation($owner->organisation, $owner->actor, $file) : $this->files->upload($owner->actor, $file), null];
    }
}
