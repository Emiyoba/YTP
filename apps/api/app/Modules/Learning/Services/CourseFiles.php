<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Services\DocumentService;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Mentorship\Services\MentorshipFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A course's files (M8.3 §4.2; R7, C6, C9): `learning` documents of the course's provider (the trainer, or the
 * organisation), uploaded through the document service with the same type checks, 5 MB limit, quota and
 * ClamAV scan as mentorship files. Read only through a 5-minute signed link that also needs the reader's
 * session; who may read is checked again on every request.
 */
class CourseFiles
{
    public const MAX_FILES = 100;

    public function __construct(
        private readonly DocumentService $documents,
        private readonly MentorshipFiles $mentorshipFiles,
        private readonly AuditLogger $audit,
    ) {}

    public function upload(User $user, Course $course, UploadedFile $file): Document
    {
        $version = Version::where('course_id', $course->id)->whereIn('status', Version::OPEN)->first();
        abort_if($version === null, 404);
        if ($this->fileCount($version->id) >= self::MAX_FILES) {
            throw ValidationException::withMessages(['file' => 'A course can have at most '.self::MAX_FILES.' files.']);
        }
        $provider = $course->provider;

        // The type, size and emptiness checks are the mentorship ones (MentorshipFiles::store), then the owner.
        $document = $provider->organisation_id !== null
            ? $this->mentorshipFiles->checked($file, fn (array $type) => $this->documents->uploadForOrganisation($provider->organisation, $user, $file, $type, 'learning'))
            : $this->mentorshipFiles->checked($file, fn (array $type) => $this->documents->upload($user, $file, $type, 'learning'));

        return $document->fresh() ?? $document; // the scan may already have finished (sync queue)
    }

    /** A `learning` document of the course's provider that is not a tombstone; otherwise a field error. */
    public function providerDocument(Course $course, string $documentId): Document
    {
        $provider = $course->provider;
        $doc = Document::whereKey($documentId)->where('purpose', 'learning')->whereNull('deleted_at')
            ->where(fn ($q) => $provider->organisation_id !== null
                ? $q->where('organisation_id', $provider->organisation_id)
                : $q->where('user_id', $provider->user_id))
            ->first();
        if ($doc === null) {
            throw ValidationException::withMessages(['document_id' => 'Upload the file to this course first.']);
        }

        return $doc;
    }

    /** Turns a document into a tombstone once no item or version uses it any more (D-039). */
    public function releaseIfUnused(User $user, string $documentId): void
    {
        if (Item::where('document_id', $documentId)->exists() || Version::where('image_document_id', $documentId)->exists()) {
            return;
        }
        $doc = Document::whereKey($documentId)->whereNull('deleted_at')->first();
        if ($doc === null) {
            return;
        }
        try {
            DB::afterCommit(fn () => $this->documents->delete($user, $doc));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{url: string, expires_at: string} */
    public function link(User $user, Document $document, bool $inline): array
    {
        if (! $document->isUsable()) {
            abort($document->scan_status === Document::INFECTED ? 404 : 409, match ($document->scan_status) {
                Document::PENDING => 'This file is still being checked for security.',
                Document::FAILED => 'This file could not be checked, so it cannot be opened.',
                default => 'This file is no longer available.',
            });
        }
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.learning.files.content', $expires, ['document' => $document->id, 'inline' => $inline ? 1 : 0]);
        $this->audit->record('learning.file.link_issued', $user, $document, metadata: ['document_id' => $document->id]);

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /** May this person read this learning file now: an item's file or a version's image of a course they read. */
    public function mayRead(User $user, Document $document, CourseAuthors $authors): bool
    {
        if ($document->purpose !== 'learning' || ! $document->isUsable()) {
            return false;
        }
        $versionIds = Item::where('document_id', $document->id)
            ->join('learning_lessons', 'learning_lessons.id', '=', 'learning_items.lesson_id')
            ->join('learning_modules', 'learning_modules.id', '=', 'learning_lessons.module_id')
            ->pluck('learning_modules.version_id')
            ->merge(Version::where('image_document_id', $document->id)->pluck('id'));
        // M8.4: reviewers read the files of any version sent for review.
        if ($user->hasPermission('learning.review') && Version::whereIn('id', $versionIds)->whereNotNull('submitted_at')->exists()) {
            return true;
        }
        // M8.6 (A12): learners read the files of their pinned version while they have access.
        $enrolments = app(Enrolments::class);
        foreach (Enrolment::with(['course.provider', 'version'])->where('user_id', $user->id)->whereIn('version_id', $versionIds)->whereIn('status', Enrolment::CURRENT)->get() as $enrolment) {
            if ($enrolments->access($enrolment) === Enrolments::FULL) {
                return true;
            }
        }
        foreach (Course::with('provider.organisation')->whereIn('id', Version::whereIn('id', $versionIds)->select('course_id'))->get() as $course) {
            if ($authors->courseAccess($user, $course) !== null) {
                return true;
            }
        }

        return false;
    }

    /** Is this document one of the version's item files or its image? */
    public function usedBy(Version $version, string $documentId): bool
    {
        return $version->image_document_id === $documentId || Item::where('document_id', $documentId)
            ->whereIn('lesson_id', DB::table('learning_lessons')->whereIn('module_id', DB::table('learning_modules')->where('version_id', $version->id)->select('id'))->select('id'))
            ->exists();
    }

    public function fileCount(string $versionId): int
    {
        return Item::where('kind', 'file')
            ->whereIn('lesson_id', DB::table('learning_lessons')->whereIn('module_id', DB::table('learning_modules')->where('version_id', $versionId)->select('id'))->select('id'))
            ->count() + (Version::whereKey($versionId)->whereNotNull('image_document_id')->exists() ? 1 : 0);
    }
}
