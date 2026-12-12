<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMessage as Message;
use App\Modules\Mentorship\Services\Messages;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A mentorship's conversation (M7.8b, M7_8_PLAN §4.4, D-189). Only its mentor and mentee reach it (404 to
 * anyone else). Opening it marks it read for the viewer; the sender is never told (Q11). Withdrawn messages
 * show as "Message withdrawn" to both, without the text.
 */
class MentorshipMessagesController extends Controller
{
    public function __construct(private readonly Messages $messages) {}

    public function index(Request $request, string $mentorship): JsonResponse
    {
        [$found, $list] = $this->messages->conversation($request->user(), $mentorship);

        return response()->json(['data' => $this->present($request->user(), $found, $list)]);
    }

    public function store(Request $request, string $mentorship): JsonResponse
    {
        if (is_string($request->input('body'))) {
            $request->merge(['body' => SaveTalentProfileRequest::plainText($request->input('body'))]);
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:'.Message::MAX_LENGTH]], [
            'body.required' => 'Write a message first.',
            'body.max' => 'A message can be at most '.Message::MAX_LENGTH.' characters.',
        ]);
        [, $warning] = $this->messages->send($request->user(), $mentorship, $data['body']);
        [$found, $list] = $this->messages->conversation($request->user(), $mentorship);

        return response()->json(['data' => $this->present($request->user(), $found, $list), 'online_only_warning' => $warning], 201);
    }

    public function withdraw(Request $request, string $message): JsonResponse
    {
        $withdrawn = $this->messages->withdraw($request->user(), $message);
        [$found, $list] = $this->messages->conversation($request->user(), $withdrawn->mentorship_id);

        return response()->json(['data' => $this->present($request->user(), $found, $list)]);
    }

    /**
     * @param  Collection<int, Message>  $list
     * @return array<string, mixed>
     */
    private function present(User $viewer, Mentorship $mentorship, Collection $list): array
    {
        return [
            'mentorship_id' => $mentorship->id,
            'can_write' => $mentorship->isOpen(),
            'max_length' => Message::MAX_LENGTH,
            'withdraw_minutes' => Message::WITHDRAW_MINUTES,
            'messages' => $list->map(function (Message $m) use ($viewer) {
                $mine = $m->sender_id !== null && $m->sender_id === $viewer->id;
                $until = $m->sent_at->copy()->addMinutes(Message::WITHDRAW_MINUTES);

                return [
                    'id' => $m->id,
                    'from_you' => $mine,
                    'sender' => $mine ? 'You' : ($m->sender?->full_name ?? 'Deleted account'),
                    // The text of a withdrawn message is kept for safeguarding (M7.9) but shown to nobody here.
                    'body' => $m->withdrawn_at === null ? $m->body : null,
                    'withdrawn' => $m->withdrawn_at !== null,
                    'sent_at' => $m->sent_at->toIso8601ZuluString(),
                    'withdraw_until' => $mine && $m->withdrawn_at === null && $until->isFuture() ? $until->toIso8601ZuluString() : null,
                ];
            })->values()->all(),
        ];
    }
}
