<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipPrivateNote as Note;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Private notes (H30, M7.5b §4.5, D-161): on a mentorship or a session, read and changed by their author only,
 * ever. Every query here is scoped to the author. Apart from the author's own data download, nothing else in
 * the application reads `mentorship_private_notes`; `MentorshipToolsTest` scans the code to keep it so.
 */
class PrivateNotes
{
    public const MAX_PER_TARGET = 50;

    public function __construct(private readonly MentorshipWork $work, private readonly Sessions $sessions) {}

    /** @return Collection<int, Note> */
    public function list(User $author, ?string $mentorshipId, ?string $sessionId): Collection
    {
        $this->checkTarget($author, $mentorshipId, $sessionId);

        return Note::where('author_id', $author->id)
            ->when($mentorshipId, fn ($q) => $q->where('mentorship_id', $mentorshipId), fn ($q) => $q->where('session_id', $sessionId))
            ->orderByDesc('created_at')->get();
    }

    public function create(User $author, ?string $mentorshipId, ?string $sessionId, string $body): Note
    {
        $this->checkTarget($author, $mentorshipId, $sessionId);
        $count = Note::where('author_id', $author->id)->when($mentorshipId, fn ($q) => $q->where('mentorship_id', $mentorshipId), fn ($q) => $q->where('session_id', $sessionId))->count();
        if ($count >= self::MAX_PER_TARGET) {
            throw ValidationException::withMessages(['body' => 'You can keep at most '.self::MAX_PER_TARGET.' private notes here.']);
        }

        return Note::create(['author_id' => $author->id, 'mentorship_id' => $mentorshipId, 'session_id' => $mentorshipId ? null : $sessionId, 'body' => $body]);
    }

    public function update(User $author, string $noteId, string $body): Note
    {
        $note = $this->own($author, $noteId);
        $note->forceFill(['body' => $body])->save();

        return $note;
    }

    public function delete(User $author, string $noteId): void
    {
        $this->own($author, $noteId)->delete();
    }

    private function own(User $author, string $noteId): Note
    {
        $note = Note::whereKey($noteId)->where('author_id', $author->id)->first();
        abort_if($note === null, 404);

        return $note;
    }

    /** The author must take part in the mentorship or the session (404 otherwise). */
    private function checkTarget(User $author, ?string $mentorshipId, ?string $sessionId): void
    {
        if (($mentorshipId === null) === ($sessionId === null)) {
            throw ValidationException::withMessages(['target' => 'Choose a mentorship or a session.']);
        }
        $mentorshipId ? $this->work->mentorship($author, $mentorshipId) : $this->sessions->session($author, (string) $sessionId);
    }
}
