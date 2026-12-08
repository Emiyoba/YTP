<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Services\CvSnapshotBuilder;
use App\Modules\Documents\Models\Document;
use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Jobs\NotifyNewApplication;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\ApplicationEvent;
use App\Modules\Opportunities\Models\ApplicationNote;
use App\Modules\Opportunities\Models\ApplicationView;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Applications (M3.5, D-102, D-107). A young person sends one application per posting while it is
 * open: a saved CV version, up to 5 clean documents, a cover note and answers, plus a snapshot of
 * their profile as others see it. Attaching a document is the consent to share it with that
 * organisation. The organisation moves the status forward; the applicant may withdraw before a
 * final decision. Every opening of a file by the organisation is recorded and shown to the
 * applicant. Audit entries carry ids only.
 */
class Applications
{
    /** Profile sections sent with an application (as for other third parties; never referees). */
    public const SECTIONS = ['experience', 'education', 'certifications', 'skills', 'languages', 'projects', 'links'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CvSnapshotBuilder $sections,
        private readonly Postings $postings,
        private readonly Organisations $organisations,
        private readonly OpportunityNotifier $notifier,
        private readonly Interviews $interviews,
    ) {}

    /**
     * Checks the choices and builds exactly what the organisation will receive (the review screen
     * and the sent copy use the same result).
     *
     * @param  array{cv_version_id: string, document_ids?: list<string>, cover_note?: ?string, answers?: list<?string>}  $input
     * @return array{posting: Posting, cv: CvVersion, documents: Collection<int, Document>, cover_note: ?string, answers: list<array{question: string, answer: ?string}>, profile: array<string, mixed>}
     */
    public function prepare(User $applicant, string $postingId, array $input): array
    {
        $posting = Posting::with('organisation')->whereKey($postingId)->first();
        // The opening date is a Lusaka calendar date: compare it with today in Lusaka, not with the UTC clock.
        if ($posting === null || ! Moderation::acceptsApplications($posting)
            || ($posting->opens_on !== null && $posting->opens_on->toDateString() > now(SavePostingRequest::TIMEZONE)->toDateString())) {
            abort(404, 'This opportunity is not open for applications.');
        }
        $cv = CvVersion::with(['cv', 'document'])->where('user_id', $applicant->id)->whereKey($input['cv_version_id'])->first();
        if ($cv === null) {
            throw ValidationException::withMessages(['cv_version_id' => 'Choose one of your saved CV versions.']);
        }
        if ($cv->document_id !== null && ! $cv->document?->isUsable()) {
            throw ValidationException::withMessages(['cv_version_id' => 'This uploaded CV has not passed the security check yet. Choose another version or try again later.']);
        }
        $ids = array_values(array_unique($input['document_ids'] ?? []));
        if (count($ids) > Application::MAX_DOCUMENTS) {
            throw ValidationException::withMessages(['document_ids' => 'Attach at most '.Application::MAX_DOCUMENTS.' documents.']);
        }
        $documents = Document::where('user_id', $applicant->id)->where('purpose', 'evidence')->whereIn('id', $ids)->get()->keyBy('id');
        foreach ($ids as $id) {
            if (! $documents->has($id) || ! $documents[$id]->isUsable()) {
                throw ValidationException::withMessages(['document_ids' => 'Attach only your own documents that passed the security check.']);
            }
        }
        $questions = $posting->questions ?? [];
        $given = $input['answers'] ?? [];
        if (count($given) > count($questions)) {
            throw ValidationException::withMessages(['answers' => 'There are more answers than questions.']);
        }
        $answers = array_map(fn (string $q, int $i) => ['question' => $q, 'answer' => isset($given[$i]) && $given[$i] !== '' ? $given[$i] : null], $questions, array_keys($questions));

        return [
            'posting' => $posting,
            'cv' => $cv,
            'documents' => collect($ids)->map(fn (string $id) => $documents[$id])->values(),
            'cover_note' => ($input['cover_note'] ?? null) ?: null,
            'answers' => $answers,
            'profile' => $this->profileSnapshot($applicant),
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function submit(User $applicant, string $postingId, array $input): Application
    {
        $prepared = $this->prepare($applicant, $postingId, $input);
        /** @var CvVersion $cv */
        $cv = $prepared['cv'];

        try {
            return DB::transaction(function () use ($applicant, $prepared, $cv) {
                $posting = Posting::whereKey($prepared['posting']->id)->sharedLock()->firstOrFail();
                if (! Moderation::acceptsApplications($posting)) {
                    abort(409, 'This opportunity stopped accepting applications before yours was sent.');
                }
                if (Application::where('posting_id', $posting->id)->where('user_id', $applicant->id)->exists()) {
                    throw ValidationException::withMessages(['posting' => 'You have already applied for this opportunity.']);
                }
                $application = Application::create([
                    'posting_id' => $posting->id,
                    'user_id' => $applicant->id,
                    'status' => Application::SUBMITTED,
                    'cv_version_id' => $cv->id,
                    'cv_title' => mb_substr((string) $cv->cv?->title, 0, 80) ?: 'CV',
                    'cv_source' => $cv->document_id === null ? 'builder' : 'upload',
                    'cv_content' => $cv->document_id === null ? $cv->content : null,
                    'cv_document_id' => $cv->document_id,
                    'cover_note' => $prepared['cover_note'],
                    'answers' => $prepared['answers'],
                    'profile_snapshot' => $prepared['profile'],
                    'submitted_at' => now(),
                ]);
                foreach ($prepared['documents'] as $position => $document) {
                    DB::table('application_documents')->insert([
                        'id' => (string) Str::uuid7(), 'application_id' => $application->id, 'document_id' => $document->id, 'position' => $position,
                    ]);
                }
                $this->event($application, null, Application::SUBMITTED, 'applicant', $applicant);
                // M3.7: applying answers an invitation to this posting.
                TalentDiscovery::markApplied($applicant, $posting->id);
                // M3.8: email and notification to the applicant, after commit.
                $this->notifier->applicationReceived($application);
                // M3.10.1: the organisation is told straight away (queued after commit).
                NotifyNewApplication::dispatch($application->id)->afterCommit();
                $this->audit->record('application.submitted', $applicant, $application, metadata: [
                    'application_id' => $application->id, 'posting_id' => $posting->id, 'documents' => count($prepared['documents']),
                ]);

                return $application;
            });
        } catch (QueryException $e) {
            // Two sends at once: the unique index keeps one.
            if (str_contains($e->getMessage(), 'applications_posting_id_user_id_unique')) {
                throw ValidationException::withMessages(['posting' => 'You have already applied for this opportunity.']);
            }
            throw $e;
        }
    }

    public function withdraw(User $applicant, Application $application): Application
    {
        return DB::transaction(function () use ($applicant, $application) {
            $locked = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, Application::FINAL, true)) {
                abort(409, 'This application can no longer be withdrawn.');
            }
            $from = $locked->status;
            $locked->forceFill(['status' => Application::WITHDRAWN, 'withdrawn_at' => now()])->save();
            $this->event($locked, $from, Application::WITHDRAWN, 'applicant', $applicant);
            $this->interviews->cancelForApplication($locked, Application::WITHDRAWN); // M3.9.3
            $this->audit->record('application.withdrawn', $applicant, $locked, metadata: ['application_id' => $locked->id]);

            return $locked;
        });
    }

    /** A withdrawn application can be deleted by its applicant at once (item D5). */
    public function deleteWithdrawn(User $applicant, Application $application): void
    {
        DB::transaction(function () use ($applicant, $application) {
            $locked = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Application::WITHDRAWN) {
                abort(409, 'Withdraw the application before deleting it.');
            }
            $locked->delete();
            $this->audit->record('application.deleted', $applicant, null, metadata: ['application_id' => $locked->id]);
        });
    }

    /** The organisation moves an application forward. */
    public function move(User $actor, Application $application, string $to): Application
    {
        return DB::transaction(function () use ($actor, $application, $to) {
            $locked = Application::whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($locked->anonymised_at !== null || ! in_array($to, Application::ORGANISATION_MOVES[$locked->status] ?? [], true)) {
                abort(409, $locked->status === Application::WITHDRAWN
                    ? 'The applicant withdrew this application.'
                    : 'This application cannot move to that status now.');
            }
            $from = $locked->status;
            $locked->status = $to;
            if (in_array($to, [Application::SELECTED, Application::UNSUCCESSFUL], true)) {
                $locked->decided_at = now();
                $this->interviews->cancelForApplication($locked, $to); // M3.9.3
            }
            $locked->save();
            $this->event($locked, $from, $to, 'organisation', $actor);
            $this->audit->record('application.status_changed', $actor, $locked, metadata: ['application_id' => $locked->id, 'from' => $from, 'to' => $to]);
            $this->notifier->applicationStatusChanged($locked, $to);

            return $locked;
        });
    }

    public function addNote(User $author, Application $application, string $body): ApplicationNote
    {
        abort_if($application->anonymised_at !== null, 409, 'This application has been anonymised.');
        $note = ApplicationNote::create(['application_id' => $application->id, 'author_id' => $author->id, 'body' => $body]);
        $this->audit->record('application.note_added', $author, $application, metadata: ['application_id' => $application->id, 'note_id' => $note->id]);

        return $note;
    }

    /**
     * The membership and application for an organisation member who may handle it: owners for every
     * posting, recruiters for the postings they created. Non-members get 404; other members 403.
     *
     * @return array{0: OrganisationMember, 1: Posting, 2: Application}
     */
    public function forOrganisation(User $user, string $organisationId, string $postingId, ?string $applicationId = null): array
    {
        $member = $this->organisations->membership($user, $organisationId);
        $posting = Posting::where('organisation_id', $organisationId)->whereKey($postingId)->first();
        abort_if($posting === null, 404);
        abort_unless($this->postings->canManage($member, $posting), 403, 'Only an owner or the person who created this posting can see its applications.');
        $application = null;
        if ($applicationId !== null) {
            $application = Application::where('posting_id', $posting->id)->whereKey($applicationId)->first();
            abort_if($application === null, 404);
        }

        return [$member, $posting, $application];
    }

    /**
     * A 5-minute signed link to the application's CV or one of its documents, bound to the viewer's
     * session. An opening by the organisation is recorded and shown to the applicant.
     *
     * @return array{url: string, expires_at: string}
     */
    public function fileLink(User $viewer, Application $application, string $resource, ?string $documentId, bool $byOrganisation): array
    {
        abort_if($application->anonymised_at !== null, 404);
        if ($resource === 'document') {
            $document = $application->documents()->whereKey($documentId)->first();
            abort_unless($document !== null && $document->isUsable(), 404, 'This document is not available.');
        } elseif ($application->cv_source === 'upload') {
            abort_unless($application->cvDocument?->isUsable(), 404, 'This CV is not available.');
        }
        if ($byOrganisation) {
            ApplicationView::create(['application_id' => $application->id, 'viewer_id' => $viewer->id, 'resource' => $resource, 'document_id' => $documentId]);
            $this->audit->record('application.file_viewed', $viewer, $application, metadata: [
                'application_id' => $application->id, 'resource' => $resource, 'document_id' => $documentId,
            ]);
        }
        $expires = now()->addMinutes((int) config('documents.download_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.application-files.content', $expires, array_filter([
            'application' => $application->id, 'resource' => $resource, 'document' => $documentId, 'viewer' => $viewer->id,
        ]));

        return ['url' => $url, 'expires_at' => $expires->toIso8601ZuluString()];
    }

    /** May this person open the application's files now? The applicant, or a member who may handle it. */
    public function canOpen(User $viewer, Application $application): bool
    {
        if ($application->user_id === $viewer->id) {
            return true;
        }
        $posting = $application->posting;
        $member = OrganisationMember::where('organisation_id', $posting->organisation_id)->where('user_id', $viewer->id)->first();

        return $member !== null && $this->postings->canManage($member, $posting);
    }

    /** Applications of postings closed more than 12 months ago are anonymised, unless selected (daily). */
    public function anonymiseDue(): int
    {
        $cutoff = now()->subMonths(Application::RETENTION_MONTHS);
        $ids = Application::whereNull('anonymised_at')->where('status', '<>', Application::SELECTED)
            ->whereHas('posting', fn ($q) => $q->whereIn('status', [Posting::CLOSED, Posting::ARCHIVED])
                ->where(DB::raw('COALESCE(closed_at, closes_at)'), '<', $cutoff))
            ->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $locked = Application::whereKey($id)->lockForUpdate()->first();
                if ($locked === null || $locked->anonymised_at !== null) {
                    return;
                }
                DB::table('application_documents')->where('application_id', $id)->delete();
                ApplicationNote::where('application_id', $id)->delete();
                DB::table('interviews')->where('application_id', $id)->delete(); // M3.9.3
                $locked->forceFill([
                    'user_id' => null, 'cv_version_id' => null, 'cv_title' => null, 'cv_content' => null, 'cv_document_id' => null,
                    'cover_note' => null, 'answers' => null, 'profile_snapshot' => null, 'anonymised_at' => now(),
                ])->save();
                $this->audit->record('application.anonymised', null, $locked, metadata: ['application_id' => $id]);
            });
        }

        return $ids->count();
    }

    /** Is this document part of an application that still holds personal content? */
    public static function documentInUse(string $documentId): bool
    {
        return Application::whereNull('anonymised_at')->where(fn ($q) => $q->where('cv_document_id', $documentId)
            ->orWhereExists(fn ($s) => $s->select(DB::raw(1))->from('application_documents')
                ->whereColumn('application_documents.application_id', 'applications.id')->where('application_documents.document_id', $documentId)))->exists();
    }

    /**
     * The applicant's profile as other people see it (moderated wording hidden; never referees or
     * documents), labelled as self-declared (D-068).
     *
     * @return array<string, mixed>
     */
    public function profileSnapshot(User $applicant): array
    {
        $profile = TalentProfile::with('province')->where('user_id', $applicant->id)->first();

        return [
            'name' => $applicant->full_name,
            'email' => $applicant->email,
            'self_declared' => true,
            'profile' => $profile ? [
                'category' => $profile->category,
                'headline' => $profile->headline,
                'bio' => $profile->bio,
                'province' => $profile->province?->name,
                'town' => $profile->town,
                'availability' => $profile->availability,
            ] : null,
            'sections' => collect(self::SECTIONS)->mapWithKeys(fn (string $key) => [$key => $this->sections->sectionItems($applicant, $key)->all()])->all(),
            'taken_at' => now()->toIso8601ZuluString(),
        ];
    }

    private function event(Application $application, ?string $from, string $to, string $kind, ?User $actor): void
    {
        ApplicationEvent::create(['application_id' => $application->id, 'from_status' => $from, 'to_status' => $to, 'actor_kind' => $kind, 'actor_id' => $actor?->id]);
    }
}
