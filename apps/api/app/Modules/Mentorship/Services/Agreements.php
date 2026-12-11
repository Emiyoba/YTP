<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAgreement as Agreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The mentorship agreement (M7_PLAN §4.15, M7.5a §4.3, D-161). The mentor proposes the first version; after
 * that either person may propose a new one. The proposer's acceptance is recorded with the proposal and
 * the other person accepts it or asks for changes. The accepted version stays in force until a new one is
 * accepted by both. Goals travel with the version and become goal rows on acceptance; goals left out are
 * dropped, never deleted.
 */
class Agreements
{
    public function __construct(private readonly MentorshipWork $work, private readonly WorkNotices $notices) {}

    public function current(Mentorship $mentorship): ?Agreement
    {
        return Agreement::where('mentorship_id', $mentorship->id)->where('status', Agreement::ACCEPTED)->first();
    }

    public function open(Mentorship $mentorship): ?Agreement
    {
        return Agreement::where('mentorship_id', $mentorship->id)->whereIn('status', Agreement::OPEN)->first();
    }

    /**
     * @param  array{frequency: string, communication?: ?string, expected_months: int, ground_rules: string, goals: list<array{id?: ?string, title: string, description?: ?string}>}  $data
     * @return array{0: Agreement, 1: ?string}
     */
    public function propose(User $user, string $mentorshipId, array $data): array
    {
        [$agreement, $mentorship] = DB::transaction(function () use ($user, $mentorshipId, $data) {
            $mentorship = $this->work->openMentorship($user, $mentorshipId, true);
            $current = $this->current($mentorship);
            if ($current === null && ! $this->work->isMentor($mentorship, $user)) {
                throw ValidationException::withMessages(['agreement' => 'Your mentor proposes the first agreement. You can then accept it or ask for changes.']);
            }
            $open = Agreement::where('mentorship_id', $mentorship->id)->whereIn('status', Agreement::OPEN)->lockForUpdate()->first();
            if ($open !== null && $open->status === Agreement::PROPOSED && $open->proposed_by !== $user->id) {
                throw ValidationException::withMessages(['agreement' => 'A proposed agreement is waiting for your answer. Accept it or ask for changes first.']);
            }
            $goals = $this->checkedGoals($mentorship, $data['goals']);
            if ($open !== null) {
                $open->forceFill(['status' => Agreement::WITHDRAWN])->save();
            }
            $isMentor = $this->work->isMentor($mentorship, $user);
            $agreement = Agreement::create([
                'mentorship_id' => $mentorship->id,
                'version' => ((int) Agreement::where('mentorship_id', $mentorship->id)->max('version')) + 1,
                'status' => Agreement::PROPOSED,
                'frequency' => $data['frequency'],
                'communication' => $data['communication'] ?? null,
                'expected_months' => $data['expected_months'],
                'ground_rules' => $data['ground_rules'],
                'goals' => $goals,
                'proposed_by' => $user->id,
                'mentor_accepted_at' => $isMentor ? now() : null,
                'mentee_accepted_at' => $isMentor ? null : now(),
            ]);
            $this->work->mentorshipEvent($mentorship, $user, 'agreement_proposed', "Version {$agreement->version}", ['agreement_id' => $agreement->id]);

            return [$agreement, $mentorship];
        });
        $other = User::find($mentorship->otherId($user->id));
        if ($other !== null) {
            $this->notices->agreementProposed($mentorship, $user, $other, $agreement->version);
        }

        return [$agreement, $this->work->onlineOnlyWarning($data['communication'] ?? null, $data['ground_rules'])];
    }

    public function accept(User $user, string $agreementId): Agreement
    {
        [$agreement, $mentorship] = DB::transaction(function () use ($user, $agreementId) {
            [$agreement, $mentorship] = $this->answerable($user, $agreementId);
            $isMentor = $this->work->isMentor($mentorship, $user);
            Agreement::where('mentorship_id', $mentorship->id)->where('status', Agreement::ACCEPTED)->update(['status' => Agreement::SUPERSEDED, 'updated_at' => now()]);
            $agreement->forceFill([
                'status' => Agreement::ACCEPTED,
                $isMentor ? 'mentor_accepted_at' : 'mentee_accepted_at' => now(),
                'goals' => $this->syncGoals($mentorship, $agreement),
            ])->save();
            $this->work->mentorshipEvent($mentorship, $user, 'agreement_accepted', "Version {$agreement->version}", ['agreement_id' => $agreement->id]);

            return [$agreement, $mentorship];
        });
        $other = User::find($mentorship->otherId($user->id));
        if ($other !== null) {
            $this->notices->agreementAnswered($mentorship, $user, $other, true);
        }

        return $agreement;
    }

    public function requestChanges(User $user, string $agreementId, string $comment): Agreement
    {
        [$agreement, $mentorship] = DB::transaction(function () use ($user, $agreementId, $comment) {
            [$agreement, $mentorship] = $this->answerable($user, $agreementId);
            $agreement->forceFill(['status' => Agreement::CHANGES_REQUESTED, 'change_request' => $comment])->save();
            $this->work->mentorshipEvent($mentorship, $user, 'agreement_changes_requested', "Version {$agreement->version}", ['agreement_id' => $agreement->id]);

            return [$agreement, $mentorship];
        });
        $other = User::find($mentorship->otherId($user->id));
        if ($other !== null) {
            $this->notices->agreementAnswered($mentorship, $user, $other, false);
        }

        return $agreement;
    }

    /** @return array{0: Agreement, 1: Mentorship} */
    private function answerable(User $user, string $agreementId): array
    {
        $agreement = Agreement::whereKey($agreementId)->lockForUpdate()->first();
        abort_if($agreement === null, 404);
        $mentorship = $this->work->openMentorship($user, $agreement->mentorship_id, true);
        if ($agreement->status !== Agreement::PROPOSED || $agreement->proposed_by === $user->id) {
            throw ValidationException::withMessages(['agreement' => 'This agreement is not waiting for your answer.']);
        }

        return [$agreement, $mentorship];
    }

    /**
     * @param  list<array{id?: ?string, title: string, description?: ?string}>  $goals
     * @return list<array{id?: string, title: string, description: ?string}>
     */
    private function checkedGoals(Mentorship $mentorship, array $goals): array
    {
        $known = MentorshipGoal::where('mentorship_id', $mentorship->id)->where('status', MentorshipGoal::ACTIVE)->pluck('id')->all();
        $out = [];
        foreach (array_values($goals) as $i => $goal) {
            $id = $goal['id'] ?? null;
            if ($id !== null && ! in_array($id, $known, true)) {
                throw ValidationException::withMessages(["goals.{$i}.id" => 'This goal is not one of the mentorship\'s current goals.']);
            }
            $description = trim((string) ($goal['description'] ?? ''));
            $item = ['title' => trim($goal['title']), 'description' => $description === '' ? null : $description];
            $out[] = $id === null ? $item : ['id' => $id] + $item;
        }

        return $out;
    }

    /** @return list<array{id: string, title: string, description: ?string}> */
    private function syncGoals(Mentorship $mentorship, Agreement $agreement): array
    {
        $kept = [];
        $out = [];
        foreach ($agreement->goals as $position => $goal) {
            $row = isset($goal['id']) ? MentorshipGoal::where('mentorship_id', $mentorship->id)->whereKey($goal['id'])->first() : null;
            if ($row === null) {
                $row = MentorshipGoal::create(['mentorship_id' => $mentorship->id, 'agreement_id' => $agreement->id, 'title' => $goal['title'],
                    'description' => $goal['description'] ?? null, 'status' => MentorshipGoal::ACTIVE, 'position' => $position]);
            } else {
                $row->forceFill(['title' => $goal['title'], 'description' => $goal['description'] ?? null, 'status' => MentorshipGoal::ACTIVE, 'position' => $position])->save();
            }
            $kept[] = $row->id;
            $out[] = ['id' => $row->id, 'title' => $row->title, 'description' => $row->description];
        }
        MentorshipGoal::where('mentorship_id', $mentorship->id)->whereNotIn('id', $kept)->where('status', MentorshipGoal::ACTIVE)
            ->update(['status' => MentorshipGoal::DROPPED, 'updated_at' => now()]);

        return $out;
    }
}
