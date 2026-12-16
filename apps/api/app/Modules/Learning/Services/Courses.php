<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningProvider as Provider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Courses and their draft page fields (M8.3 §4.2; C2, C6, C7, C8, C11, C12). Every write locks the open version
 * and checks the caller can write; page-field and rights saves also check the revision (C7).
 */
class Courses
{
    public function __construct(
        private readonly CourseAuthors $authors,
        private readonly CourseFiles $files,
        private readonly AuditLogger $audit,
    ) {}

    /** A new course with its version 1 draft. Only a title is needed to start. */
    public function create(User $user, string $providerId, string $title): Course
    {
        $provider = Provider::with('organisation')->find($providerId);
        abort_if($provider === null || $this->authors->providerAccess($user, $provider) === null, 404);
        abort_unless($this->authors->providerAccess($user, $provider) === CourseAuthors::WRITE, 403, 'Only an approved provider can create courses.');

        return DB::transaction(function () use ($user, $provider, $title) {
            $course = Course::create(['provider_id' => $provider->id, 'slug' => $this->slug($title), 'status' => Course::ACTIVE, 'created_by' => $user->id]);
            $version = Version::create(['course_id' => $course->id, 'version_no' => 1, 'status' => Version::DRAFT, 'title' => $title, 'created_by' => $user->id]);
            VersionLog::author($version->id, $user->id);
            VersionLog::event($version, 'created', null, Version::DRAFT, $user);
            $this->audit->record('learning.course.created', $user, $course, metadata: ['course_id' => $course->id, 'provider_id' => $provider->id]);

            return $course;
        });
    }

    /**
     * Save the draft's page fields. `$revision` must be the draft's current revision (C7).
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateDraft(User $user, string $courseId, int $revision, array $fields): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course, $revision, $fields) {
            $version = $this->lockedDraft($course, $revision);
            if (array_key_exists('category_id', $fields) && $fields['category_id'] !== null && $fields['category_id'] !== $version->category_id
                && ! LearningCategory::whereKey($fields['category_id'])->where('active', true)->exists()) {
                throw ValidationException::withMessages(['category_id' => 'Choose one of the categories offered.']);
            }
            if (($fields['language'] ?? $version->language) !== 'other') {
                $fields['language_other'] = null;
            } elseif (($fields['language_other'] ?? $version->language_other) === null) {
                throw ValidationException::withMessages(['language_other' => 'Name the language.']);
            }
            $changed = array_keys(array_filter($fields, fn ($v, $k) => $version->getAttribute($k) != $v, ARRAY_FILTER_USE_BOTH));
            $version->fill($fields);
            $version->revision++;
            $version->save();
            VersionLog::author($version->id, $user->id);
            $this->audit->record('learning.course.updated', $user, $course, metadata: ['course_id' => $course->id, 'fields' => array_values($changed)]);

            return $version;
        });
    }

    /** The rights declaration (X10), enforced at submission in M8.4. Wording is [Legal]. */
    public function rights(User $user, string $courseId, int $revision, bool $confirmed, ?string $thirdParty): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course, $revision, $confirmed, $thirdParty) {
            $version = $this->lockedDraft($course, $revision);
            $version->fill([
                'rights_confirmed_by' => $confirmed ? $user->id : null,
                'rights_confirmed_at' => $confirmed ? now() : null,
                'third_party_material' => $thirdParty,
            ]);
            $version->revision++;
            $version->save();
            VersionLog::author($version->id, $user->id);
            $this->audit->record('learning.course.rights', $user, $course, metadata: ['course_id' => $course->id, 'confirmed' => $confirmed]);

            return $version;
        });
    }

    /** C6: set or clear the course image (a JPG or PNG `learning` document of the provider). */
    public function image(User $user, string $courseId, ?string $documentId): Version
    {
        $course = $this->authors->writable($user, $courseId);

        return DB::transaction(function () use ($user, $course, $documentId) {
            $version = $this->lockedDraft($course, null);
            $old = $version->image_document_id;
            if ($documentId !== null) {
                $doc = $this->files->providerDocument($course, $documentId);
                if (! in_array($doc->extension, ['jpg', 'png'], true)) {
                    throw ValidationException::withMessages(['file' => 'The course image must be a JPG or PNG.']);
                }
            }
            $version->image_document_id = $documentId;
            $version->save();
            VersionLog::author($version->id, $user->id);
            if ($old !== null && $old !== $documentId) {
                $this->files->releaseIfUnused($user, $old);
            }
            $this->audit->record('learning.course.image', $user, $course, metadata: ['course_id' => $course->id, 'document_id' => $documentId]);

            return $version;
        });
    }

    /** C8: a course never sent for review is deleted with its structure; its files become tombstones. */
    public function delete(User $user, string $courseId): void
    {
        $course = $this->authors->writable($user, $courseId);
        DB::transaction(function () use ($user, $course) {
            Course::whereKey($course->id)->lockForUpdate()->first();
            abort_if(Version::where('course_id', $course->id)->where(fn ($q) => $q->where('status', '<>', Version::DRAFT)->orWhereNotNull('submitted_at'))->exists(), 409,
                'This course has been sent for review, so it can only be withdrawn, not deleted.');
            $versionIds = Version::where('course_id', $course->id)->pluck('id');
            $docs = Item::whereIn('lesson_id', DB::table('learning_lessons')->whereIn('module_id', DB::table('learning_modules')->whereIn('version_id', $versionIds)->select('id'))->select('id'))
                ->whereNotNull('document_id')->pluck('document_id')
                ->merge(Version::whereIn('id', $versionIds)->whereNotNull('image_document_id')->pluck('image_document_id'))->unique();
            $course->delete();
            foreach ($docs as $doc) {
                $this->files->releaseIfUnused($user, $doc);
            }
            $this->audit->record('learning.course.deleted', $user, null, metadata: ['course_id' => $course->id, 'provider_id' => $course->provider_id]);
        });
    }

    /**
     * The open version, locked, if authors may change it (a draft, or changes asked for: V4); 409 with the reason
     * otherwise, or if `$revision` is stale (C7).
     */
    public function lockedDraft(Course $course, ?int $revision): Version
    {
        $version = Version::where('course_id', $course->id)->whereIn('status', Version::OPEN)->lockForUpdate()->first();
        abort_if($version === null, 409, 'This version is closed. Choose "Make changes" to start a new version.');
        abort_unless(in_array($version->status, Version::EDITABLE, true), 409, 'This version is with YTP for review. Withdraw it from review to make changes.');
        abort_if($revision !== null && $revision !== $version->revision, 409, 'Someone else changed this course. Reload to see their changes.');

        return $version;
    }

    private function slug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 120, '') ?: 'course';
        do {
            $slug = $base.'-'.Str::lower(Str::random(6));
        } while (Course::where('slug', $slug)->exists());

        return $slug;
    }
}
