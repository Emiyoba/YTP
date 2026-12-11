<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorshipPrivateNote;
use App\Modules\Mentorship\Models\MentorshipReflection;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSharedNote;
use App\Modules\Mentorship\Models\MentorshipSharedNoteVersion;
use App\Modules\Mentorship\Services\ActionsAndReflections;
use App\Modules\Mentorship\Services\GroupSessions;
use App\Modules\Mentorship\Services\MentorshipRecord;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\PrivateNotes;
use App\Modules\Mentorship\Services\SessionNotes;
use App\Modules\Mentorship\Services\Sessions;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** M7.5b "Between sessions" (M7_5_PLAN §4.5, D-161): agenda, notes, action items, reflections, group sessions, timeline and summary. */
class MentorshipToolsController extends Controller
{
    public function __construct(
        private readonly MentorshipWork $work,
        private readonly Sessions $sessions,
        private readonly SessionNotes $notes,
        private readonly PrivateNotes $private,
        private readonly ActionsAndReflections $tools,
        private readonly GroupSessions $groups,
        private readonly MentorshipRecord $record,
        private readonly WorkPresenter $present,
    ) {}

    /* Agenda and shared notes ------------------------------------------------------------------ */

    public function addAgendaItem(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'min:2', 'max:300']]);
        [, $warning] = $this->notes->addItem($request->user(), $session, (string) $this->plain($data['text']));

        return $this->session($request, $session, $warning, 201);
    }

    public function tickAgendaItem(Request $request, string $item): JsonResponse
    {
        $data = $request->validate(['done' => ['required', 'boolean']]);

        return $this->session($request, $this->notes->tickItem($request->user(), $item, (bool) $data['done'])->id);
    }

    public function removeAgendaItem(Request $request, string $item): JsonResponse
    {
        return $this->session($request, $this->notes->removeItem($request->user(), $item)->id);
    }

    public function saveSharedNote(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:2', 'max:'.MentorshipSharedNote::MAX_LENGTH]]);
        [, $warning] = $this->notes->saveNote($request->user(), $session, (string) $this->plain($data['body']));

        return $this->session($request, $session, $warning);
    }

    public function sharedNoteVersions(Request $request, string $note): JsonResponse
    {
        return response()->json(['data' => $this->notes->versions($request->user(), $note)->map(fn (MentorshipSharedNoteVersion $v) => [
            'version' => $v->version, 'body' => $v->body, 'saved_at' => $v->created_at->toIso8601ZuluString(),
        ])->values()]);
    }

    /* Private notes: the author only (H30) ------------------------------------------------------ */

    public function privateNotes(Request $request): JsonResponse
    {
        $data = $request->validate(['mentorship' => ['nullable', 'uuid'], 'session' => ['nullable', 'uuid']]);

        return response()->json(['data' => $this->private->list($request->user(), $data['mentorship'] ?? null, $data['session'] ?? null)
            ->map(fn (MentorshipPrivateNote $n) => $this->privateRow($n))->values()]);
    }

    public function addPrivateNote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mentorship_id' => ['nullable', 'uuid'], 'session_id' => ['nullable', 'uuid'],
            'body' => ['required', 'string', 'min:1', 'max:'.MentorshipPrivateNote::MAX_LENGTH],
        ]);
        $note = $this->private->create($request->user(), $data['mentorship_id'] ?? null, $data['session_id'] ?? null, (string) $this->plain($data['body']));

        return response()->json(['data' => $this->privateRow($note)], 201);
    }

    public function updatePrivateNote(Request $request, string $note): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:'.MentorshipPrivateNote::MAX_LENGTH]]);

        return response()->json(['data' => $this->privateRow($this->private->update($request->user(), $note, (string) $this->plain($data['body'])))]);
    }

    public function deletePrivateNote(Request $request, string $note): Response
    {
        $this->private->delete($request->user(), $note);

        return response()->noContent();
    }

    /* Action items and reflections ------------------------------------------------------------- */

    public function addAction(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'], 'owner' => ['required', Rule::in(['mentor', 'mentee'])],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'], 'session_id' => ['nullable', 'uuid'],
        ]);
        $data['title'] = (string) $this->plain($data['title']);
        [, $warning] = $this->tools->addAction($request->user(), $mentorship, $data);

        return $this->mentorship($request, $mentorship, $warning, 201);
    }

    public function actionDone(Request $request, string $action, bool $done = true): JsonResponse
    {
        return $this->mentorship($request, $this->tools->setActionDone($request->user(), $action, $done)->mentorship_id);
    }

    public function actionReopen(Request $request, string $action): JsonResponse
    {
        return $this->actionDone($request, $action, false);
    }

    public function addReflection(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:'.MentorshipReflection::MAX_LENGTH], 'shared' => ['required', 'boolean'], 'session_id' => ['nullable', 'uuid'],
        ]);
        $data['body'] = (string) $this->plain($data['body']);
        $data['shared'] = (bool) $data['shared'];
        [, $warning] = $this->tools->addReflection($request->user(), $mentorship, $data);

        return $this->mentorship($request, $mentorship, $warning, 201);
    }

    public function updateReflection(Request $request, string $reflection): JsonResponse
    {
        $data = $request->validate(['body' => ['sometimes', 'string', 'min:2', 'max:'.MentorshipReflection::MAX_LENGTH], 'shared' => ['sometimes', 'boolean']]);
        if (isset($data['body'])) {
            $data['body'] = (string) $this->plain($data['body']);
        }
        if (isset($data['shared'])) {
            $data['shared'] = (bool) $data['shared'];
        }

        return $this->mentorship($request, $this->tools->updateReflection($request->user(), $reflection, $data)->mentorship_id);
    }

    public function deleteReflection(Request $request, string $reflection): JsonResponse
    {
        return $this->mentorship($request, $this->tools->deleteReflection($request->user(), $reflection));
    }

    /* Group sessions (L8) ---------------------------------------------------------------------- */

    public function groupSessions(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->groups->forUser($request->user())->map(fn (Session $s) => $this->present->session($s, null, $request->user()))->values()]);
    }

    public function createGroupSession(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mentorship_ids' => ['required', 'array', 'min:'.Session::GROUP_MIN, 'max:'.Session::GROUP_MAX], 'mentorship_ids.*' => ['uuid', 'distinct'],
            'starts_at' => ['required', 'date'], 'duration_minutes' => ['required', 'integer', Rule::in(Session::DURATIONS)],
            'title' => ['required', 'string', 'min:3', 'max:120'], 'objectives' => ['nullable', 'string', 'max:500'],
        ]);
        $data['title'] = (string) $this->plain($data['title']);
        $data['objectives'] = $this->plain($data['objectives'] ?? null);
        [$session, $warning] = $this->groups->create($request->user(), $data);

        return response()->json(['data' => $this->present->sessionDetail($session->refresh(), $request->user()), 'online_only_warning' => $warning], 201);
    }

    public function respond(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $this->groups->respond($request->user(), $session, (bool) $data['accept']);

        return $this->session($request, $session);
    }

    /* Timeline and summary --------------------------------------------------------------------- */

    public function timeline(Request $request, string $mentorship): JsonResponse
    {
        return response()->json(['data' => $this->record->timeline($request->user(), $mentorship)]);
    }

    public function summary(Request $request, string $mentorship): JsonResponse
    {
        return response()->json(['data' => $this->record->summary($request->user(), $mentorship)]);
    }

    public function summaryPdf(Request $request, string $mentorship): Response
    {
        return response($this->record->summaryPdf($request->user(), $mentorship), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="ytp-mentorship-summary.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function session(Request $request, string $sessionId, ?string $warning = null, int $status = 200): JsonResponse
    {
        $session = $this->sessions->session($request->user(), $sessionId);

        return response()->json(['data' => $this->present->sessionDetail($session, $request->user()), 'online_only_warning' => $warning], $status);
    }

    private function mentorship(Request $request, string $mentorshipId, ?string $warning = null, int $status = 200): JsonResponse
    {
        $mentorship = $this->work->mentorship($request->user(), $mentorshipId);

        return response()->json(['data' => $this->present->mentorship($request->user(), $mentorship), 'online_only_warning' => $warning], $status);
    }

    /** @return array<string, mixed> */
    private function privateRow(MentorshipPrivateNote $n): array
    {
        return ['id' => $n->id, 'body' => $n->body, 'mentorship_id' => $n->mentorship_id, 'session_id' => $n->session_id,
            'created_at' => $n->created_at->toIso8601ZuluString(), 'updated_at' => $n->updated_at->toIso8601ZuluString()];
    }

    /** Plain text: control characters removed; line breaks kept. */
    private function plain(?string $text): ?string
    {
        return $text === null ? null : SaveTalentProfileRequest::plainText($text);
    }
}
