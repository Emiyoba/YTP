<?php

namespace App\Modules\Cvs\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Models\PrimaryCv;
use App\Modules\Cvs\Support\CvLabels;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Opportunities\Services\Applications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The owner's CVs (M2 Stage 7, D-033, D-041, D-090, D-094). Every lookup is owner-scoped,
 * so another user's CV is "not found" (404). Saved versions are copies and never change;
 * the database assigns version numbers in order and never reuses them. Audit entries carry
 * ids, numbers and snapshot hashes only, never CV content.
 */
class CvService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CvSnapshotBuilder $builder,
        private readonly DocumentService $documents,
    ) {}

    public function findOwned(User $user, string $id): Cv
    {
        return Cv::where('user_id', $user->id)->whereKey($id)->firstOrFail();
    }

    public function findVersion(User $user, Cv $cv, int $number): CvVersion
    {
        return CvVersion::where('user_id', $user->id)->where('cv_id', $cv->id)->where('version_number', $number)->firstOrFail();
    }

    public function createBuilt(User $user, string $title, string $template): Cv
    {
        return DB::transaction(function () use ($user, $title, $template) {
            $this->lockAndCheckLimit($user);
            $cv = new Cv;
            $cv->forceFill([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'title' => $title, 'kind' => Cv::BUILT,
                'template' => $template, 'draft' => $this->builder->defaultDraft($user),
            ])->save();
            $this->audit->record('cv.created', $user, $cv, metadata: ['cv_id' => $cv->id, 'kind' => Cv::BUILT]);

            return $cv;
        });
    }

    /**
     * Changes a built CV's title, template or draft. Never touches saved versions.
     *
     * @param  array{title?: string, template?: string, draft?: array<string, mixed>}  $changes
     */
    public function update(User $user, Cv $cv, array $changes): Cv
    {
        if ($cv->kind !== Cv::BUILT && (isset($changes['template']) || isset($changes['draft']))) {
            abort(409, 'An uploaded CV has no template or content to edit. Upload a new file instead.');
        }
        if (isset($changes['draft'])) {
            $changes['draft'] = $this->normalisedDraft($changes['draft']);
        }
        $cv->forceFill($changes);
        $fields = array_keys($cv->getDirty());
        if ($fields !== []) {
            $cv->save();
            $this->audit->record('cv.updated', $user, $cv, metadata: ['cv_id' => $cv->id, 'fields' => $fields]);
        }

        return $cv;
    }

    /** @return array<string, mixed> the draft rendered from the current profile, as a version would store it */
    public function preview(User $user, Cv $cv): array
    {
        $this->assertBuilt($cv);

        return $this->builder->build($user, $cv);
    }

    /** Saves the draft as a new immutable version (a copy of the current profile data it selects). */
    public function saveVersion(User $user, Cv $cv): CvVersion
    {
        $this->assertBuilt($cv);

        return DB::transaction(function () use ($user, $cv) {
            $locked = Cv::whereKey($cv->id)->lockForUpdate()->firstOrFail();
            if (CvVersion::where('cv_id', $locked->id)->count() >= Cv::MAX_VERSIONS) {
                throw ValidationException::withMessages(['cv' => 'This CV has '.Cv::MAX_VERSIONS.' saved versions. Delete an older version first.']);
            }
            $content = $this->builder->build($user, $locked);
            $version = $this->insertVersion($user, $locked, $content, 'built');
            $this->audit->record('cv.version_saved', $user, $locked, metadata: [
                'cv_id' => $locked->id, 'version_number' => $version->version_number, 'source' => 'built', 'content_sha256' => $version->content_sha256,
            ]);

            return $version;
        });
    }

    /** Drops profile items that no longer exist from the draft; new items are included already. Versions never change. */
    public function refresh(User $user, Cv $cv): Cv
    {
        $this->assertBuilt($cv);
        $draft = $cv->draft;
        foreach ($draft['sections'] as $i => $section) {
            $current = array_flip($this->builder->itemIds($user, $section['key']));
            $draft['sections'][$i]['exclude'] = array_values(array_filter($section['exclude'] ?? [], fn ($id) => isset($current[$id])));
        }

        return $this->update($user, $cv, ['draft' => $draft]);
    }

    public function duplicate(User $user, Cv $cv): Cv
    {
        $this->assertBuilt($cv);

        return DB::transaction(function () use ($user, $cv) {
            $this->lockAndCheckLimit($user);
            $copy = new Cv;
            $copy->forceFill([
                'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'title' => Str::limit('Copy of '.$cv->title, 80, ''),
                'kind' => Cv::BUILT, 'template' => $cv->template, 'draft' => $cv->draft,
            ])->save();
            $this->audit->record('cv.duplicated', $user, $copy, metadata: ['cv_id' => $copy->id, 'source_cv_id' => $cv->id]);

            return $copy;
        });
    }

    public function setPrimary(User $user, CvVersion $version): void
    {
        DB::transaction(function () use ($user, $version) {
            $previous = PrimaryCv::whereKey($user->id)->lockForUpdate()->first();
            if ($previous?->cv_version_id === $version->id) {
                return;
            }
            PrimaryCv::upsert([['user_id' => $user->id, 'cv_version_id' => $version->id, 'updated_at' => now()]], ['user_id'], ['cv_version_id', 'updated_at']);
            $this->audit->record('cv.primary_changed', $user, $version->cv, metadata: [
                'old_version_id' => $previous?->cv_version_id, 'new_version_id' => $version->id,
            ]);
        });
    }

    /**
     * Deletes one saved version (D-041): the primary pointer goes with it (no promotion); an uploaded
     * version's file is deleted after commit and its document becomes a tombstone.
     *
     * @return bool whether it was the primary CV
     */
    public function deleteVersion(User $user, Cv $cv, CvVersion $version): bool
    {
        $keys = [];
        $wasPrimary = DB::transaction(function () use ($user, $cv, $version, &$keys) {
            Cv::whereKey($cv->id)->lockForUpdate()->firstOrFail();

            return $this->removeVersion($user, $version, $keys);
        });
        $this->removeFiles($keys);

        return $wasPrimary;
    }

    /** Deletes a whole series: every version as above, a file still being checked, then the series. */
    public function delete(User $user, Cv $cv): void
    {
        $keys = [];
        DB::transaction(function () use ($user, $cv, &$keys) {
            $locked = Cv::whereKey($cv->id)->lockForUpdate()->firstOrFail();
            $count = 0;
            foreach (CvVersion::where('cv_id', $locked->id)->orderBy('version_number')->get() as $version) {
                $this->removeVersion($user, $version, $keys);
                $count++;
            }
            $pending = $locked->pending_document_id;
            $locked->forceFill(['pending_document_id' => null])->save();
            if ($pending !== null) {
                $this->tombstone($pending, $keys);
            }
            $locked->delete();
            $this->audit->record('cv.deleted', $user, null, metadata: ['cv_id' => $locked->id, 'versions_deleted' => $count]);
        });
        $this->removeFiles($keys);
    }

    /** @param  array<string, string>  $keys  document id => storage key, collected for removal after commit */
    private function removeVersion(User $user, CvVersion $version, array &$keys): bool
    {
        // M3.5: an uploaded CV sent with an application stays with it (a builder CV is copied into
        // the application, so it can go). Also a database guard.
        if ($version->document_id !== null && Applications::documentInUse($version->document_id)) {
            abort(409, 'This CV was sent with an application and is kept with it. You can delete it once you have withdrawn and deleted that application, or once the application is anonymised.');
        }
        $wasPrimary = PrimaryCv::whereKey($user->id)->where('cv_version_id', $version->id)->exists();
        $version->delete(); // the primary pointer is removed by the database (cascade)
        if ($version->document_id !== null) {
            $this->tombstone($version->document_id, $keys);
        }
        $this->audit->record('cv.version_deleted', $user, null, metadata: [
            'cv_id' => $version->cv_id, 'version_number' => $version->version_number,
            'source' => $version->source, 'content_sha256' => $version->content_sha256, 'was_primary' => $wasPrimary,
        ]);

        return $wasPrimary;
    }

    /** @param  array<string, string>  $keys */
    private function tombstone(string $documentId, array &$keys): void
    {
        $document = Document::whereKey($documentId)->whereNull('deleted_at')->lockForUpdate()->first();
        if ($document === null) {
            return;
        }
        if ($document->storage_key !== null) {
            $keys[$document->id] = $document->storage_key;
        }
        $document->forceFill(['deleted_at' => now(), 'storage_key' => null])->save();
    }

    /** @param  array<string, string>  $keys */
    private function removeFiles(array $keys): void
    {
        foreach ($keys as $documentId => $key) {
            $this->documents->removeStoredFile($key, (string) $documentId);
        }
    }

    /**
     * A 5-minute signed link to a saved version that also needs the owner's session (as for
     * documents, D-088 item 5). Audited without the link.
     *
     * @return array{url: string, expires_at: string}
     */
    public function issueDownload(User $user, CvVersion $version): array
    {
        if ($version->document_id !== null && ! $version->document?->isUsable()) {
            abort(404);
        }
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.cvs.content', $expires, ['cv' => $version->cv_id, 'version' => $version->version_number]);
        $this->audit->record('cv.download_issued', $user, $version->cv, metadata: ['cv_id' => $version->cv_id, 'version_number' => $version->version_number]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /** @param  array<string, mixed>  $content */
    public function insertVersion(User $user, Cv $cv, array $content, string $source, ?string $documentId = null): CvVersion
    {
        // The exact text stored (a json column keeps it as written) is what the hash covers, so a
        // saved version can always be re-verified against its hash.
        $json = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $version = new CvVersion;
        $version->setRawAttributes([
            'id' => (string) Str::uuid7(),
            'cv_id' => $cv->id,
            'user_id' => $user->id,
            'version_number' => $cv->next_version_number, // the database checks it and moves the counter on
            'content' => $json,
            'content_sha256' => hash('sha256', $json),
            'document_id' => $documentId,
            'source' => $source,
        ]);
        $version->save();

        return $version->fresh();
    }

    private function lockAndCheckLimit(User $user): void
    {
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
        if (Cv::where('user_id', $user->id)->count() >= Cv::MAX_PER_USER) {
            throw ValidationException::withMessages(['cv' => 'You can have up to '.Cv::MAX_PER_USER.' CVs. Delete one to add another.']);
        }
    }

    private function assertBuilt(Cv $cv): void
    {
        if ($cv->kind !== Cv::BUILT) {
            abort(409, 'This is an uploaded CV: it has no content to build.');
        }
    }

    /**
     * The validated draft in a fixed shape: every section once, in the user's order; unknown keys dropped.
     *
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function normalisedDraft(array $draft): array
    {
        $sections = [];
        foreach ($draft['sections'] as $section) {
            $sections[$section['key']] = [
                'key' => $section['key'],
                'include' => (bool) $section['include'],
                'exclude' => array_values(array_unique($section['exclude'] ?? [])),
            ];
        }
        foreach (array_keys(CvLabels::SECTIONS) as $key) {
            $sections[$key] ??= ['key' => $key, 'include' => false, 'exclude' => []];
        }

        return [
            'contact' => [
                'show_email' => (bool) ($draft['contact']['show_email'] ?? false),
                'show_location' => (bool) ($draft['contact']['show_location'] ?? false),
                'phone' => filled($draft['contact']['phone'] ?? null) ? trim($draft['contact']['phone']) : null,
            ],
            'references_on_request' => (bool) ($draft['references_on_request'] ?? false),
            'headline' => filled($draft['headline'] ?? null) ? trim($draft['headline']) : null,
            'summary' => filled($draft['summary'] ?? null) ? trim($draft['summary']) : null,
            'sections' => array_values($sections),
        ];
    }
}
