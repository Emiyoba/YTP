<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMilestone as Milestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvidence as Evidence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * File and link evidence on milestones (M7.6a, N10, D-170; M7.5 L6 left files for M7.6). Either person in an
 * open mentorship attaches up to 3 items to a milestone that is not dropped; the person who added an item
 * removes it, except once the milestone is achieved (also a database trigger). Both people can open it while
 * it is attached; it is never shown publicly and never sent to an organisation.
 */
class MilestoneEvidence
{
    public function __construct(private readonly MentorshipWork $work, private readonly MentorshipFiles $files) {}

    public function add(User $user, string $milestoneId, string $label, ?UploadedFile $file, ?string $url): Evidence
    {
        $label = trim($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > 150) {
            throw ValidationException::withMessages(['label' => 'Give a label of 2 to 150 characters.']);
        }
        if (($file === null) === ($url === null || trim($url) === '')) {
            throw ValidationException::withMessages(['file' => 'Add either a file or a link.']);
        }
        // Checked before anything is stored, so a refused attachment never uses the quota.
        $this->checked($user, $milestoneId, false);
        $link = $url !== null && trim($url) !== '' ? MentorshipFiles::checkedLink($url, 'url') : null;
        $document = $file !== null ? $this->files->upload($user, $file) : null;
        try {
            return DB::transaction(function () use ($user, $milestoneId, $label, $document, $link) {
                [$milestone, $mentorship] = $this->checked($user, $milestoneId, true);
                $evidence = Evidence::create([
                    'milestone_id' => $milestone->id, 'document_id' => $document?->id, 'url' => $link, 'label' => $label, 'added_by' => $user->id,
                ]);
                $this->work->milestoneEvent($milestone, $user, 'evidence_added', $milestone->status, mb_substr($label, 0, 200));

                return $evidence;
            });
        } catch (Throwable $e) {
            if ($document !== null) {
                $this->files->discard($user, $document);
            }
            throw $e;
        }
    }

    public function remove(User $user, string $milestoneId, string $evidenceId): string
    {
        return DB::transaction(function () use ($user, $milestoneId, $evidenceId) {
            // The milestone is locked first, as when evidence is added.
            $milestone = Milestone::whereKey($milestoneId)->lockForUpdate()->first();
            abort_if($milestone === null, 404);
            $this->work->openMentorship($user, $milestone->mentorship_id);
            $evidence = Evidence::whereKey($evidenceId)->where('milestone_id', $milestone->id)->whereNull('removed_at')->lockForUpdate()->first();
            abort_if($evidence === null, 404);
            if ($evidence->added_by !== $user->id) {
                throw ValidationException::withMessages(['evidence' => 'Only the person who added this evidence can remove it.']);
            }
            if ($milestone->status === Milestone::ACHIEVED) {
                throw ValidationException::withMessages(['evidence' => 'Evidence on an achieved milestone is kept.']);
            }
            $evidence->forceFill(['removed_at' => now()])->save();
            $this->work->milestoneEvent($milestone, $user, 'evidence_removed', $milestone->status, mb_substr($evidence->label, 0, 200));

            return $milestone->mentorship_id;
        });
    }

    /** @return array{url: string, expires_at: ?string} */
    public function open(User $user, string $milestoneId, string $evidenceId): array
    {
        $milestone = Milestone::find($milestoneId);
        abort_if($milestone === null, 404);
        $this->work->mentorship($user, $milestone->mentorship_id);
        $evidence = Evidence::with('document')->whereKey($evidenceId)->where('milestone_id', $milestone->id)->whereNull('removed_at')->first();
        abort_if($evidence === null || ! self::mayOpen($evidence, Mentorship::findOrFail($milestone->mentorship_id), $user->id), 404);
        if ($evidence->url !== null) {
            return ['url' => $evidence->url, 'expires_at' => null];
        }
        abort_if($evidence->document === null, 404);

        return $this->files->link($user, $evidence->document, 'milestone_evidence');
    }

    /** @return list<array<string, mixed>> */
    public static function forMilestone(Milestone $milestone, Mentorship $mentorship, string $viewerId): array
    {
        $open = $mentorship->isOpen() && $milestone->status !== Milestone::ACHIEVED;

        return Evidence::with('document')->where('milestone_id', $milestone->id)->whereNull('removed_at')->orderBy('created_at')->get()
            ->map(fn (Evidence $e) => [
                'id' => $e->id,
                'label' => $e->label,
                'kind' => $e->url !== null ? 'link' : 'file',
                'file_status' => $e->document?->deleted_at !== null ? 'removed' : $e->document?->scan_status,
                'added_by' => $e->added_by === $mentorship->mentor_id ? 'mentor' : 'mentee',
                'added_at' => $e->created_at?->toIso8601ZuluString(),
                'can' => array_values(array_filter([self::mayOpen($e, $mentorship, $viewerId) ? 'open' : null, $open && $e->added_by === $viewerId ? 'remove' : null])),
            ])->values()->all();
    }

    /**
     * Both people open evidence, also after a normal end; once a block has ended the mentorship, each person
     * opens only what they added themselves.
     */
    public static function mayOpen(Evidence $evidence, Mentorship $mentorship, string $viewerId): bool
    {
        return $evidence->added_by === $viewerId || $mentorship->end_reason !== 'blocked';
    }

    /** @return array{0: Milestone, 1: Mentorship} */
    private function checked(User $user, string $milestoneId, bool $lock): array
    {
        $query = Milestone::whereKey($milestoneId);
        $milestone = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($milestone === null, 404);
        $mentorship = $this->work->openMentorship($user, $milestone->mentorship_id);
        if (in_array($milestone->status, [Milestone::DROPPED, Milestone::SUGGESTED], true)) {
            throw ValidationException::withMessages(['milestone' => 'Evidence can be added to planned, in-progress and done milestones.']);
        }
        if (Evidence::where('milestone_id', $milestone->id)->whereNull('removed_at')->count() >= Evidence::MAX_OPEN) {
            throw ValidationException::withMessages(['milestone' => 'A milestone can have at most '.Evidence::MAX_OPEN.' pieces of evidence. Remove one first.']);
        }

        return [$milestone, $mentorship];
    }
}
