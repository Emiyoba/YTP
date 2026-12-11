<?php

namespace App\Modules\Mentorship\Services;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorshipAgendaItem as Item;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipSession as Session;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant as Participant;
use App\Modules\Mentorship\Models\MentorshipSharedNote as Note;
use App\Modules\Mentorship\Models\MentorshipSharedNoteVersion as Version;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A session's agenda and shared notes (M7.5b §4.5, D-161). Participants who have not declined add agenda
 * items until the session ends and tick them off. Once a session has started, each participant may write one
 * shared note that every participant reads; its author edits it for 48 hours after first saving it, and
 * each save is kept as a version. In a group session, two participants with a block between them do not see
 * each other's items or notes.
 */
class SessionNotes
{
    public function __construct(private readonly Sessions $sessions, private readonly MentorshipWork $work) {}

    /** @return array{0: Item, 1: ?string} */
    public function addItem(User $user, string $sessionId, string $text): array
    {
        $item = DB::transaction(function () use ($user, $sessionId, $text) {
            $session = $this->writable($user, $sessionId);
            if (! $session->isUpcoming()) {
                throw ValidationException::withMessages(['text' => 'Agenda items can be added until the session ends.']);
            }
            $count = Item::where('session_id', $session->id)->count();
            if ($count >= Item::MAX_PER_SESSION) {
                throw ValidationException::withMessages(['text' => 'A session can have at most '.Item::MAX_PER_SESSION.' agenda items.']);
            }
            $item = Item::create(['session_id' => $session->id, 'author_id' => $user->id, 'text' => trim($text), 'position' => $count]);
            $this->work->sessionEvent($session, $user, 'agenda_added');

            return $item;
        });

        return [$item, $this->work->onlineOnlyWarning($text)];
    }

    public function tickItem(User $user, string $itemId, bool $done): Session
    {
        return DB::transaction(function () use ($user, $itemId, $done) {
            $item = Item::whereKey($itemId)->lockForUpdate()->first();
            abort_if($item === null, 404);
            $session = $this->writable($user, $item->session_id);
            abort_unless($this->visibleAuthor($user, $session, $item->author_id), 404);
            if ($session->status === Session::CANCELLED) {
                throw ValidationException::withMessages(['agenda' => 'This session was cancelled.']);
            }
            $item->forceFill(['done' => $done])->save();

            return $session;
        });
    }

    public function removeItem(User $user, string $itemId): Session
    {
        return DB::transaction(function () use ($user, $itemId) {
            $item = Item::whereKey($itemId)->lockForUpdate()->first();
            abort_if($item === null, 404);
            $session = $this->writable($user, $item->session_id);
            if ($item->author_id !== $user->id || ! $session->isUpcoming()) {
                throw ValidationException::withMessages(['agenda' => 'You can remove your own items until the session ends.']);
            }
            $item->delete();

            return $session;
        });
    }

    /** Saves the user's own shared note on a session that has started: first save, or an edit within 48 hours. @return array{0: Note, 1: ?string} */
    public function saveNote(User $user, string $sessionId, string $body): array
    {
        $note = DB::transaction(function () use ($user, $sessionId, $body) {
            $session = $this->writable($user, $sessionId);
            if ($session->starts_at->isFuture() || $session->status === Session::CANCELLED) {
                throw ValidationException::withMessages(['body' => 'Shared notes can be written once the session has started.']);
            }
            $note = Note::where('session_id', $session->id)->where('author_id', $user->id)->lockForUpdate()->first();
            if ($note === null) {
                $note = Note::create(['session_id' => $session->id, 'author_id' => $user->id, 'body' => $body,
                    'editable_until' => now()->addHours(Note::EDIT_HOURS), 'version' => 1]);
            } else {
                if ($note->isLocked()) {
                    throw ValidationException::withMessages(['body' => 'Your note was locked 48 hours after you first saved it.']);
                }
                $note->forceFill(['body' => $body, 'version' => $note->version + 1])->save();
            }
            Version::create(['note_id' => $note->id, 'actor_id' => $user->id, 'version' => $note->version, 'body' => $body]);
            $this->work->sessionEvent($session, $user, $note->version === 1 ? 'note_added' : 'note_edited');

            return $note;
        });

        return [$note, $this->work->onlineOnlyWarning($body)];
    }

    /** The author's earlier versions of their own note. @return Collection<int, Version> */
    public function versions(User $user, string $noteId): Collection
    {
        $note = Note::whereKey($noteId)->where('author_id', $user->id)->first();
        abort_if($note === null, 404);
        $this->sessions->session($user, $note->session_id);

        return $note->versions()->get();
    }

    /** Agenda items the viewer may see. @return Collection<int, Item> */
    public function items(User $viewer, Session $session): Collection
    {
        $hidden = $this->hiddenAuthors($viewer, $session);

        return Item::where('session_id', $session->id)->orderBy('position')->get()->reject(fn (Item $i) => in_array($i->author_id, $hidden, true))->values();
    }

    /** Shared notes the viewer may see. @return Collection<int, Note> */
    public function notes(User $viewer, Session $session): Collection
    {
        $hidden = $this->hiddenAuthors($viewer, $session);

        return Note::where('session_id', $session->id)->orderBy('created_at')->get()->reject(fn (Note $n) => in_array($n->author_id, $hidden, true))->values();
    }

    /** The session, for a participant who has not declined or been removed. */
    private function writable(User $user, string $sessionId): Session
    {
        $session = $this->sessions->session($user, $sessionId, true);
        $response = Participant::where('session_id', $session->id)->where('user_id', $user->id)->value('response');
        if (! in_array($response, ['invited', 'accepted'], true)) {
            throw ValidationException::withMessages(['session' => 'You are not taking part in this session.']);
        }

        return $session;
    }

    private function visibleAuthor(User $viewer, Session $session, ?string $authorId): bool
    {
        return ! in_array($authorId, $this->hiddenAuthors($viewer, $session), true);
    }

    /** In a group session, the other participants the viewer has a block with. @return list<string> */
    private function hiddenAuthors(User $viewer, Session $session): array
    {
        if (! in_array($session->kind, Session::MANY, true)) {
            return [];
        }

        return Participant::where('session_id', $session->id)->whereNotNull('user_id')->where('user_id', '<>', $viewer->id)->pluck('user_id')
            ->filter(fn (string $id) => MentorshipBlock::between($viewer->id, $id))->values()->all();
    }
}
