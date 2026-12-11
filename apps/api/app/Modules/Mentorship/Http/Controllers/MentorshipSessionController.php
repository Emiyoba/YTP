<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Services\FreeTimes;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\SessionCalendar;
use App\Modules\Mentorship\Services\Sessions;
use App\Modules\Mentorship\Services\WorkPresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Online sessions (M7.5a §4.4, D-161). Every route checks that the user takes part. */
class MentorshipSessionController extends Controller
{
    public function __construct(
        private readonly MentorshipWork $work,
        private readonly Sessions $sessions,
        private readonly FreeTimes $free,
        private readonly WorkPresenter $present,
        private readonly SessionCalendar $calendar,
    ) {}

    public function freeTimes(Request $request, string $mentorship): JsonResponse
    {
        $found = $this->work->mentorship($request->user(), $mentorship);
        $times = $found->status === 'active' ? $this->free->for($found) : [];

        return response()->json([
            'data' => array_map(fn (array $t) => ['starts_at' => $t['starts_at']->toIso8601ZuluString(), 'ends_at' => $t['ends_at']->toIso8601ZuluString()], $times),
            'session_minutes' => (int) (MentorProfile::where('user_id', $found->mentor_id)->value('session_minutes') ?? 60),
        ]);
    }

    public function store(Request $request, string $mentorship): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['book', 'propose'])],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required_if:mode,propose', 'nullable', 'integer', Rule::in(Session::DURATIONS)],
            'title' => ['nullable', 'string', 'max:120'],
            'objectives' => ['nullable', 'string', 'max:500'],
        ]);
        $data['title'] = $this->plain($data['title'] ?? null);
        $data['objectives'] = $this->plain($data['objectives'] ?? null);
        [$session, $warning] = $data['mode'] === 'book'
            ? $this->sessions->book($request->user(), $mentorship, $data)
            : $this->sessions->propose($request->user(), $mentorship, $data);

        return response()->json(['data' => $this->present->sessionDetail($session->refresh(), $request->user()), 'online_only_warning' => $warning], 201);
    }

    public function show(Request $request, string $session): JsonResponse
    {
        return $this->detail($request, $this->sessions->session($request->user(), $session));
    }

    public function confirm(Request $request, string $session): JsonResponse
    {
        return $this->detail($request, $this->sessions->confirm($request->user(), $session));
    }

    public function decline(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        return $this->detail($request, $this->sessions->decline($request->user(), $session, $this->plain($data['note'] ?? null)));
    }

    public function reschedule(Request $request, string $session): JsonResponse
    {
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['nullable', 'integer', Rule::in(Session::DURATIONS)],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $data['note'] = $this->plain($data['note'] ?? null);

        return $this->detail($request, $this->sessions->reschedule($request->user(), $session, $data));
    }

    public function acceptReschedule(Request $request, string $session): JsonResponse
    {
        return $this->detail($request, $this->sessions->answerReschedule($request->user(), $session, true));
    }

    public function declineReschedule(Request $request, string $session): JsonResponse
    {
        return $this->detail($request, $this->sessions->answerReschedule($request->user(), $session, false));
    }

    public function cancel(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);

        return $this->detail($request, $this->sessions->cancel($request->user(), $session, $this->plain($data['reason'] ?? null)));
    }

    public function outcome(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['completed', 'missed'])]]);

        return $this->detail($request, $this->sessions->outcome($request->user(), $session, $data['outcome']));
    }

    public function dispute(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->detail($request, $this->sessions->dispute($request->user(), $session, (string) $this->plain($data['note'])));
    }

    public function link(Request $request, string $session): JsonResponse
    {
        $data = $request->validate(['meeting_link' => ['nullable', 'string', 'max:500']]);

        return $this->detail($request, $this->sessions->setLink($request->user(), $session, $data['meeting_link'] ?? null));
    }

    public function calendar(Request $request, string $session): Response
    {
        $found = $this->sessions->session($request->user(), $session);

        return response($this->calendar->ics($found), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="ytp-mentorship-session.ics"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function detail(Request $request, Session $session): JsonResponse
    {
        return response()->json(['data' => $this->present->sessionDetail($session->refresh(), $request->user())]);
    }

    private function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $clean = trim(SaveTalentProfileRequest::plainText($text));

        return $clean === '' ? null : $clean;
    }
}
