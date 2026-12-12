<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMessage as Message;
use App\Modules\Mentorship\Models\MentorshipMessageRead as Read;
use App\Modules\Mentorship\Notifications\MentorshipNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Relationship messages (M7.8b, M7_8_PLAN §4.4, D-189, Q7 to Q12). One conversation per mentorship, between
 * its mentor and mentee only (404 to anyone else). Written while the mentorship is active or paused; read only
 * after it ends. Nobody else reads messages in M7.8: not organisation staff, managers, supporters or the
 * programme dashboard (Q12).
 */
class Messages
{
    /** Phone numbers and email addresses also show the online-only warning (Q8); a warning, never a block. */
    private const CONTACT_PATTERNS = [
        '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
        '/(?<!\d)(?:\+?\d[\s\-.()]*){9,}(?!\d)/',
    ];

    public function __construct(private readonly MentorshipWork $work) {}

    /**
     * The conversation, oldest first (the latest SHOWN messages), and the person's reading of it: opening the
     * conversation marks it read for them.
     *
     * @return array{0: Mentorship, 1: Collection<int, Message>}
     */
    public function conversation(User $user, string $mentorshipId): array
    {
        $mentorship = $this->work->mentorship($user, $mentorshipId);
        $messages = Message::with('sender:id,first_name,last_name')->where('mentorship_id', $mentorship->id)
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(Message::SHOWN)->get()->reverse()->values();
        $this->markRead($user, $mentorship);

        return [$mentorship, $messages];
    }

    /** @return array{0: Message, 1: ?string} the message and the online-only warning, if any */
    public function send(User $user, string $mentorshipId, string $body): array
    {
        $message = DB::transaction(function () use ($user, $mentorshipId, $body) {
            $mentorship = $this->work->mentorship($user, $mentorshipId, true);
            if (! $mentorship->isOpen()) {
                throw ValidationException::withMessages(['body' => 'This mentorship has ended. You can read the messages but not send new ones.']);
            }
            if (Message::where('sender_id', $user->id)->where('sent_at', '>', now()->subHour())->count() >= Message::PER_HOUR) {
                throw ValidationException::withMessages(['body' => 'You have sent '.Message::PER_HOUR.' messages in the last hour. Please wait a little before sending more.']);
            }
            $message = Message::create(['mentorship_id' => $mentorship->id, 'sender_id' => $user->id, 'body' => $body, 'sent_at' => now()]);
            $this->markRead($user, $mentorship);
            $this->tellOther($mentorship, $user);

            return $message;
        });

        return [$message, $this->warning($body)];
    }

    /** The sender withdraws their message within 5 minutes; both see "Message withdrawn" and the text is kept (Q8). */
    public function withdraw(User $user, string $messageId): Message
    {
        return DB::transaction(function () use ($user, $messageId) {
            $message = Message::whereKey($messageId)->lockForUpdate()->first();
            abort_if($message === null, 404);
            $this->work->mentorship($user, $message->mentorship_id);
            abort_unless($message->sender_id === $user->id, 404);
            if ($message->withdrawn_at !== null) {
                throw ValidationException::withMessages(['message' => 'This message is already withdrawn.']);
            }
            if ($message->sent_at->copy()->addMinutes(Message::WITHDRAW_MINUTES)->isPast()) {
                throw ValidationException::withMessages(['message' => 'A message can be withdrawn only in the first '.Message::WITHDRAW_MINUTES.' minutes after it is sent.']);
            }
            $message->forceFill(['withdrawn_at' => now()])->save();

            return $message;
        });
    }

    /** Messages from the other person the viewer has not read yet (withdrawn ones do not count). */
    public function unread(User $user, Mentorship $mentorship): int
    {
        return $this->unreadCounts($user, [$mentorship->id])[$mentorship->id] ?? 0;
    }

    /**
     * Unread counts for several of the viewer's mentorships at once.
     *
     * @param  list<string>  $mentorshipIds
     * @return array<string, int>
     */
    public function unreadCounts(User $user, array $mentorshipIds): array
    {
        if ($mentorshipIds === []) {
            return [];
        }

        return Message::query()->whereIn('mentorship_messages.mentorship_id', $mentorshipIds)
            ->whereNull('mentorship_messages.withdrawn_at')
            ->where(fn ($q) => $q->whereNull('mentorship_messages.sender_id')->orWhere('mentorship_messages.sender_id', '<>', $user->id))
            ->leftJoin('mentorship_message_reads as r', fn ($j) => $j->on('r.mentorship_id', '=', 'mentorship_messages.mentorship_id')->where('r.user_id', '=', $user->id))
            ->where(fn ($q) => $q->whereNull('r.last_read_at')->orWhereColumn('mentorship_messages.sent_at', '>', 'r.last_read_at'))
            ->groupBy('mentorship_messages.mentorship_id')
            ->select('mentorship_messages.mentorship_id', DB::raw('count(*) as n'))
            ->pluck('n', 'mentorship_id')->map(fn ($n) => (int) $n)->all();
    }

    /** The online-only warning for a message: in-person and address words, phone numbers, email addresses. */
    public function warning(string $body): ?string
    {
        $warning = $this->work->onlineOnlyWarning($body);
        if ($warning !== null) {
            return $warning;
        }
        foreach (self::CONTACT_PATTERNS as $pattern) {
            if (preg_match($pattern, $body) === 1) {
                return MentorshipWork::ONLINE_ONLY;
            }
        }

        return null;
    }

    private function markRead(User $user, Mentorship $mentorship): void
    {
        Read::query()->upsert([['id' => (string) Str::uuid(), 'mentorship_id' => $mentorship->id, 'user_id' => $user->id, 'last_read_at' => now()]],
            ['mentorship_id', 'user_id'], ['last_read_at']);
    }

    /**
     * A list entry for each new message, never its text (Q10). An email at most once per conversation every
     * 6 hours, saying only to open YTP; email can be turned off with the "messages" group.
     */
    private function tellOther(Mentorship $mentorship, User $sender): void
    {
        $other = $mentorship->mentor_id === $sender->id ? $mentorship->mentee : $mentorship->mentor;
        if ($other === null) {
            return;
        }
        $emailedRecently = $other->notifications()->where('data->message_email', $mentorship->id)
            ->where('created_at', '>', now()->subHours(Message::EMAIL_HOURS))->exists();
        $subject = 'New message from '.$sender->full_name;
        $lines = ["{$sender->full_name} sent you a message in your mentorship. Open YTP to read it."];
        $path = "/app/mentorship/m/{$mentorship->id}#messages";
        $other->notify($emailedRecently
            ? MentorshipNotice::listOnly('mentorship_message', $subject, $lines, $path, ['mentorship_id' => $mentorship->id])
            : MentorshipNotice::make('mentorship_message', $subject, $lines, $path, null, ['mentorship_id' => $mentorship->id, 'message_email' => $mentorship->id]));
    }
}
