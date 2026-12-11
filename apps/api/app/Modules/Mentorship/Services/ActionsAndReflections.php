<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem as Action;
use App\Modules\Mentorship\Models\MentorshipReflection as Reflection;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Action items and reflections (M7.5b §4.5, D-161). Either person creates action items, owned by the mentor
 * or the mentee, and ticks them done or reopens them while the mentorship is open; history goes to
 * `mentorship_events`. Reflections belong to the mentee, who shares each with the mentor or not and can
 * change that; the mentor sees shared ones only.
 */
class ActionsAndReflections
{
    public function __construct(private readonly MentorshipWork $work) {}

    /** @param array{title: string, owner: string, due_on?: ?string, session_id?: ?string} $data @return array{0: Action, 1: ?string} */
    public function addAction(User $user, string $mentorshipId, array $data): array
    {
        $action = DB::transaction(function () use ($user, $mentorshipId, $data) {
            $mentorship = $this->work->openMentorship($user, $mentorshipId, true);
            if (Action::where('mentorship_id', $mentorship->id)->whereNull('done_at')->count() >= Action::MAX_OPEN) {
                throw ValidationException::withMessages(['title' => 'A mentorship can have at most '.Action::MAX_OPEN.' open action items.']);
            }
            $sessionId = $this->sessionOf($mentorship, $data['session_id'] ?? null);
            $action = Action::create(['mentorship_id' => $mentorship->id, 'session_id' => $sessionId, 'owner' => $data['owner'], 'title' => trim($data['title']),
                'due_on' => $data['due_on'] ?? null, 'created_by' => $user->id]);
            $this->work->mentorshipEvent($mentorship, $user, 'action_added', mb_substr($action->title, 0, 200), ['action_id' => $action->id]);

            return $action;
        });

        return [$action, $this->work->onlineOnlyWarning($data['title'])];
    }

    public function setActionDone(User $user, string $actionId, bool $done): Action
    {
        return DB::transaction(function () use ($user, $actionId, $done) {
            $action = Action::whereKey($actionId)->lockForUpdate()->first();
            abort_if($action === null, 404);
            $mentorship = $this->work->openMentorship($user, $action->mentorship_id, true);
            if (($action->done_at !== null) === $done) {
                throw ValidationException::withMessages(['action' => $done ? 'This action is already done.' : 'This action is still open.']);
            }
            $action->forceFill(['done_at' => $done ? now() : null, 'done_by' => $done ? $user->id : null])->save();
            $this->work->mentorshipEvent($mentorship, $user, $done ? 'action_done' : 'action_reopened', mb_substr($action->title, 0, 200), ['action_id' => $action->id]);

            return $action;
        });
    }

    /** @param array{body: string, shared: bool, session_id?: ?string} $data @return array{0: Reflection, 1: ?string} */
    public function addReflection(User $user, string $mentorshipId, array $data): array
    {
        $mentorship = $this->work->mentorship($user, $mentorshipId);
        if ($mentorship->mentee_id !== $user->id) {
            throw ValidationException::withMessages(['body' => 'Reflections are written by the mentee.']);
        }
        $reflection = Reflection::create(['mentee_id' => $user->id, 'mentorship_id' => $mentorship->id, 'session_id' => $this->sessionOf($mentorship, $data['session_id'] ?? null),
            'body' => $data['body'], 'shared' => $data['shared'], 'shared_at' => $data['shared'] ? now() : null]);

        return [$reflection, $this->work->onlineOnlyWarning($data['body'])];
    }

    /** The mentee edits their reflection or changes whether it is shared. @param array{body?: string, shared?: bool} $data */
    public function updateReflection(User $user, string $reflectionId, array $data): Reflection
    {
        $reflection = Reflection::whereKey($reflectionId)->where('mentee_id', $user->id)->first();
        abort_if($reflection === null, 404);
        if (array_key_exists('body', $data)) {
            $reflection->body = $data['body'];
        }
        if (array_key_exists('shared', $data) && $data['shared'] !== $reflection->shared) {
            $reflection->forceFill(['shared' => $data['shared'], 'shared_at' => $data['shared'] ? now() : null]);
        }
        $reflection->save();

        return $reflection;
    }

    public function deleteReflection(User $user, string $reflectionId): string
    {
        $reflection = Reflection::whereKey($reflectionId)->where('mentee_id', $user->id)->first();
        abort_if($reflection === null, 404);
        $reflection->delete();

        return $reflection->mentorship_id;
    }

    /** A session id given with an item must be one of this mentorship's sessions. */
    private function sessionOf(Mentorship $mentorship, ?string $sessionId): ?string
    {
        if ($sessionId === null) {
            return null;
        }
        if (! Session::whereKey($sessionId)->where('mentorship_id', $mentorship->id)->exists()) {
            throw ValidationException::withMessages(['session_id' => 'Choose one of this mentorship\'s sessions.']);
        }

        return $sessionId;
    }
}
