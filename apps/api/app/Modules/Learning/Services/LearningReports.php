<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCourse as Course;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningItem as Item;
use App\Modules\Learning\Models\LearningProvider as Provider;
use App\Modules\Learning\Models\LearningReport as Report;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reporting in the Learning Centre (M8.10, N6, N7, N16, D-262). A person reports only what they can already see;
 * anything else is a 404, so reports can't be used to probe. Never one's own course or provider. The provider never
 * learns who reported; the reporter is kept for misuse checks.
 */
class LearningReports
{
    private const DUPLICATE = 'You have already reported this. YTP will look at it.';

    public function __construct(private readonly AuditLogger $audit, private readonly Catalogue $catalogue) {}

    /** @param array{target_type: string, target_id: string, reason: string, details?: ?string} $data */
    public function report(User $reporter, array $data): Report
    {
        $context = $this->resolve($reporter, $data['target_type'], $data['target_id']);
        abort_if($context === null, 404);
        if ($this->own($reporter, $context['provider'])) {
            throw ValidationException::withMessages(['report' => 'You can\'t report your own course or provider.']);
        }
        $details = trim((string) ($data['details'] ?? '')) ?: null;
        if ($details === null && in_array($data['reason'], Report::DETAILS_NEEDED, true)) {
            throw ValidationException::withMessages(['details' => $data['reason'] === 'copyright'
                ? 'Tell us which work is yours or who owns it, and where it appears in the course.'
                : 'Tell us what is wrong.']);
        }
        if (Report::where('reporter_id', $reporter->id)->where('created_at', '>=', now()->subDay())->count() >= Report::PER_DAY) {
            throw ValidationException::withMessages(['report' => 'You have sent '.Report::PER_DAY.' reports in the last day. Try again tomorrow.']);
        }
        if (Report::where('reporter_id', $reporter->id)->where('target_type', $data['target_type'])->where('target_id', $data['target_id'])->where('status', Report::OPEN)->exists()) {
            throw ValidationException::withMessages(['report' => self::DUPLICATE]);
        }
        try {
            // Its own savepoint, so a simultaneous duplicate fails here without breaking an outer transaction.
            $report = DB::transaction(fn () => Report::create([
                'reporter_id' => $reporter->id, 'target_type' => $data['target_type'], 'target_id' => $data['target_id'],
                'course_id' => $context['course_id'], 'provider_id' => $context['provider']->id, 'organisation_id' => $context['provider']->organisation_id,
                'reason' => $data['reason'], 'details' => $details, 'status' => Report::OPEN,
            ]));
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'learning_reports_open_unique')) {
                throw ValidationException::withMessages(['report' => self::DUPLICATE]);
            }
            throw $e;
        }
        // The audit entry never carries the details.
        $this->audit->record('learning.report.created', $reporter, $report, metadata: [
            'report_id' => $report->id, 'target_type' => $report->target_type, 'reason' => $report->reason,
        ]);

        return $report;
    }

    /** The reports a person made, for their data download (N15): never the outcome for anyone else. @return list<array<string, mixed>> */
    public function madeBy(User $user): array
    {
        return Report::where('reporter_id', $user->id)->orderByDesc('created_at')->limit(500)->get()
            ->map(fn (Report $r) => [
                'target_type' => $r->target_type, 'reason' => $r->reason, 'details' => $r->details,
                'status' => $r->isOpen() ? 'open' : 'closed', 'created_at' => $r->created_at->toIso8601ZuluString(),
            ])->all();
    }

    /** Is this the reporter's own provider: they are its trainer, or a member of its organisation? */
    public function own(User $user, Provider $provider): bool
    {
        return $provider->user_id === $user->id
            || ($provider->organisation_id !== null && OrganisationMember::where('organisation_id', $provider->organisation_id)->where('user_id', $user->id)->exists());
    }

    /**
     * What the reporter can see behind a target, or null (a 404).
     *
     * @return ?array{provider: Provider, course_id: ?string}
     */
    private function resolve(User $user, string $type, string $id): ?array
    {
        return match ($type) {
            'course' => $this->course($user, $id),
            'item' => $this->item($user, $id),
            'provider' => $this->provider($user, $id),
            default => null,
        };
    }

    /** N6: a listed course, or one the person is or was enrolled in. */
    private function course(User $user, string $id): ?array
    {
        $course = Course::with('provider')->find($id);
        if ($course === null) {
            return null;
        }
        $seen = $this->catalogue->listed()->where('learning_courses.id', $course->id)->exists()
            || Enrolment::where('user_id', $user->id)->where('course_id', $course->id)->exists();

        return $seen ? ['provider' => $course->provider, 'course_id' => $course->id] : null;
    }

    /** N6: an item of a version the person is or was enrolled in. */
    private function item(User $user, string $id): ?array
    {
        $item = Item::query()->select('learning_items.*', 'learning_modules.version_id')
            ->join('learning_lessons', 'learning_lessons.id', '=', 'learning_items.lesson_id')
            ->join('learning_modules', 'learning_modules.id', '=', 'learning_lessons.module_id')
            ->where('learning_items.id', $id)->first();
        if ($item === null) {
            return null;
        }
        $enrolment = Enrolment::with('course.provider')->where('user_id', $user->id)->where('version_id', $item->getAttribute('version_id'))->first();

        return $enrolment === null ? null : ['provider' => $enrolment->course->provider, 'course_id' => $enrolment->course_id];
    }

    /** N6: an approved provider, or the provider of a course the person is or was enrolled in. */
    private function provider(User $user, string $id): ?array
    {
        $provider = Provider::find($id);
        if ($provider === null) {
            return null;
        }
        $seen = $provider->status === Provider::APPROVED
            || Enrolment::where('user_id', $user->id)->whereIn('course_id', Course::where('provider_id', $provider->id)->select('id'))->exists();

        return $seen ? ['provider' => $provider, 'course_id' => null] : null;
    }
}
