<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgendaItem;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipBlock;
use App\Modules\Mentorship\Models\MentorshipEvent;
use App\Modules\Mentorship\Models\MentorshipPrivateNote;
use App\Modules\Mentorship\Models\MentorshipReflection;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use App\Modules\Mentorship\Models\MentorshipSharedNote;
use App\Modules\Mentorship\Services\MentorshipRecord;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.5b (M7_5_PLAN §4.5, D-161): agenda, shared and private notes, action items, reflections, group sessions, timeline and summary. */
class MentorshipToolsTest extends IdentityTestCase
{
    private const NOW = '2027-01-04 06:00:00';

    private const LINK = 'https://meet.google.com/abc-defg-hij';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    /** An active mentorship between a new mentor and a new mentee. @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 3, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return [$mentor, ...$this->mentee($mentor)];
    }

    /** Another active mentee of the mentor. @return array{0: User, 1: Mentorship} */
    private function mentee(User $mentor): array
    {
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return [$mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()])];
    }

    private function url(Mentorship $m, string $path = ''): string
    {
        return "/api/v1/mentorship/mentorships/{$m->id}{$path}";
    }

    private function scheduled(User $mentor, User $mentee, Mentorship $m, string $at = '2027-01-06T10:00:00Z'): string
    {
        $id = $this->actingAsFresh($mentor)->postJson($this->url($m, '/sessions'), ['mode' => 'propose', 'starts_at' => $at, 'duration_minutes' => 60])
            ->assertCreated()->json('data.id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/sessions/{$id}/confirm")->assertOk();

        return $id;
    }

    private function detail(User $user, string $session): TestResponse
    {
        return $this->actingAsFresh($user)->getJson("/api/v1/mentorship/sessions/{$session}");
    }

    private function note(User $user, string $session, string $body): TestResponse
    {
        return $this->actingAsFresh($user)->putJson("/api/v1/mentorship/sessions/{$session}/shared-note", ['body' => $body]);
    }

    /** @param list<string> $mentorships */
    private function group(User $mentor, array $mentorships, string $at = '2027-01-08T10:00:00Z'): TestResponse
    {
        return $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/group-sessions', [
            'mentorship_ids' => $mentorships, 'starts_at' => $at, 'duration_minutes' => 60, 'title' => 'CV clinic', 'objectives' => 'Bring a CV draft',
        ]);
    }

    private function refused(callable $statement, string $what): void
    {
        try {
            DB::transaction($statement);
            $this->fail("The database allowed: {$what}");
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    /* Agenda and shared notes ------------------------------------------------------------------ */

    public function test_participants_build_the_agenda_until_the_session_ends(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m);
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'Review my CV'])->assertCreated()
            ->assertJsonPath('data.agenda.0.text', 'Review my CV')->assertJsonPath('data.agenda.0.yours', true)->assertJsonPath('online_only_warning', null);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'Or we could meet in person at my office'])->assertCreated()
            ->assertJsonPath('online_only_warning', MentorshipWork::ONLINE_ONLY)->assertJsonPath('data.agenda.0.yours', false);
        $item = MentorshipAgendaItem::where('session_id', $id)->where('author_id', $mentee->id)->value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/agenda-items/{$item}/tick", ['done' => true])->assertOk()->assertJsonPath('data.agenda.0.done', true);
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/agenda-items/{$item}")->assertStatus(422);
        $outsider = $this->user('youth');
        $this->actingAsFresh($outsider)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'Hello'])->assertNotFound();
        $this->actingAsFresh($outsider)->postJson("/api/v1/mentorship/agenda-items/{$item}/tick", ['done' => false])->assertNotFound();

        foreach (range(3, MentorshipAgendaItem::MAX_PER_SESSION) as $n) {
            MentorshipAgendaItem::create(['session_id' => $id, 'author_id' => $mentor->id, 'text' => "Item {$n}", 'position' => $n]);
        }
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'One more'])->assertStatus(422)->assertJsonValidationErrors('text');

        $this->travelTo(CarbonImmutable::parse('2027-01-06 11:30:00', 'UTC'));
        $this->actingAsFresh($mentee)->deleteJson("/api/v1/mentorship/agenda-items/{$item}")->assertStatus(422);
        $this->detail($mentee, $id)->assertOk()->assertJsonPath('data.tools', ['note']);
    }

    public function test_shared_notes_lock_after_48_hours_and_keep_versions(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m);
        $this->note($mentor, $id, 'Too early')->assertStatus(422)->assertJsonValidationErrors('body');

        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:30:00', 'UTC'));
        $this->note($mentor, $id, 'We covered the CV.')->assertOk()->assertJsonPath('data.shared_notes.0.version', 1);
        $this->note($mentor, $id, 'We covered the CV and two cover letters.')->assertOk()->assertJsonPath('data.shared_notes.0.version', 2);
        $this->note($mentee, $id, 'Thank you, very useful.')->assertOk();
        $this->detail($mentee, $id)->assertJsonCount(2, 'data.shared_notes')
            ->assertJsonPath('data.shared_notes.0.body', 'We covered the CV and two cover letters.')->assertJsonPath('data.shared_notes.0.yours', false);

        $note = MentorshipSharedNote::where('author_id', $mentor->id)->value('id');
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/shared-notes/{$note}/versions")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.body', 'We covered the CV.');
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/shared-notes/{$note}/versions")->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2027-01-08 10:31:00', 'UTC'));
        $this->note($mentor, $id, 'A late change')->assertStatus(422);
        $this->detail($mentor, $id)->assertJsonPath('data.shared_notes.0.locked', true);
        // The database trigger uses the real clock: put the edit window in the real past, then try an edit.
        DB::table('mentorship_shared_notes')->where('id', $note)->update(['editable_until' => DB::raw("now() - interval '1 hour'")]);
        $this->refused(fn () => DB::table('mentorship_shared_notes')->where('id', $note)->update(['body' => 'Changed in the database']), 'edit a locked note');
        $this->refused(fn () => DB::table('mentorship_shared_note_versions')->where('note_id', $note)->update(['body' => 'x']), 'edit a note version');
        $this->refused(fn () => DB::table('mentorship_shared_note_versions')->where('note_id', $note)->delete(), 'delete a note version');
    }

    /* Private notes (H30) ---------------------------------------------------------------------- */

    public function test_private_notes_are_seen_by_their_author_only(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m);
        $secret = 'Private: seems nervous about interviews';
        $noteId = $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => $secret])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['session_id' => $id, 'body' => 'Ask about the internship'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'session_id' => $id, 'body' => 'Both'])->assertStatus(422);

        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/private-notes?mentorship={$m->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.body', $secret);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/private-notes?mentorship={$m->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($mentee)->putJson("/api/v1/mentorship/private-notes/{$noteId}", ['body' => 'Hijack'])->assertNotFound();
        $this->actingAsFresh($mentee)->deleteJson("/api/v1/mentorship/private-notes/{$noteId}")->assertNotFound();
        $this->actingAsFresh($this->user('youth'))->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => 'Outsider'])->assertNotFound();

        foreach ([$this->actingAsFresh($mentee)->getJson($this->url($m)), $this->detail($mentee, $id), $this->actingAsFresh($mentor)->getJson($this->url($m)),
            $this->actingAsFresh($mentee)->getJson($this->url($m, '/timeline')), $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')] as $response) {
            $this->assertStringNotContainsString('nervous', $response->assertOk()->getContent());
        }
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.private_notes.0.body', $secret);

        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/private-notes/{$noteId}", ['body' => 'Updated'])->assertOk()->assertJsonPath('data.body', 'Updated');
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/private-notes/{$noteId}")->assertNoContent();
        $this->assertSame(1, MentorshipPrivateNote::where('author_id', $mentor->id)->count());
    }

    /** H30: apart from the author's own routes and data download, no code reads private notes. */
    public function test_code_scan_finds_private_notes_only_in_the_author_paths(): void
    {
        $allowed = [
            'app/Modules/Mentorship/Models/MentorshipPrivateNote.php',
            'app/Modules/Mentorship/Services/PrivateNotes.php',
            'app/Modules/Mentorship/Services/MentorshipExport.php',
            'app/Modules/Mentorship/Http/Controllers/MentorshipToolsController.php',
        ];
        $found = [];
        foreach (['app', 'resources', 'routes'] as $dir) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $text = file_get_contents($file->getPathname());
                if (preg_match('/MentorshipPrivateNote|mentorship_private_notes/', (string) $text) === 1) {
                    $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(base_path()) + 1));
                }
            }
        }
        sort($found);
        sort($allowed);
        $this->assertSame($allowed, $found);
        $export = (string) file_get_contents(base_path('app/Modules/Mentorship/Services/MentorshipExport.php'));
        $this->assertStringContainsString("MentorshipPrivateNote::where('author_id', \$user->id)", $export);
    }

    /* Action items and reflections ------------------------------------------------------------- */

    public function test_action_items_are_counted_and_recorded(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/actions'), ['title' => 'Update the CV', 'owner' => 'mentee', 'due_on' => '2027-01-10'])
            ->assertCreated()->assertJsonPath('data.actions.0.title', 'Update the CV')->assertJsonPath('data.actions.0.mine', false);
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/actions'), ['title' => 'Send two job links', 'owner' => 'mentor'])->assertCreated();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/actions'), ['title' => 'Late', 'owner' => 'mentee', 'due_on' => '2027-01-01'])->assertStatus(422);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertOk()->assertJsonPath('data.0.open_actions', 2);

        $action = MentorshipActionItem::where('title', 'Update the CV')->value('id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/actions/{$action}/done")->assertOk()->assertJsonPath('data.actions.1.done_at', now()->toIso8601ZuluString());
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/actions/{$action}/done")->assertStatus(422);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/actions/{$action}/reopen")->assertOk();
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/mentorship/actions/{$action}/done")->assertNotFound();
        $this->assertSame(['action_added', 'action_added', 'action_done', 'action_reopened'],
            MentorshipEvent::where('mentorship_id', $m->id)->orderBy('id')->pluck('event')->filter(fn ($e) => str_starts_with($e, 'action'))->values()->all());

        $this->actingAsFresh($mentee)->postJson($this->url($m, '/end'), ['note' => 'Thanks'])->assertOk();
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/actions/{$action}/done")->assertStatus(422);
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/actions'), ['title' => 'After the end', 'owner' => 'mentee'])->assertStatus(422);
    }

    public function test_reflections_belong_to_the_mentee_who_chooses_to_share(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/reflections'), ['body' => 'A mentor reflection', 'shared' => true])->assertStatus(422);
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/reflections'), ['body' => 'I feel unsure about interviews', 'shared' => false])->assertCreated()
            ->assertJsonPath('data.reflections.0.shared', false);
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/reflections'), ['body' => 'The CV session helped a lot', 'shared' => true])->assertCreated();

        $mentorView = $this->actingAsFresh($mentor)->getJson($this->url($m))->assertOk()->assertJsonCount(1, 'data.reflections')
            ->assertJsonPath('data.reflections.0.body', 'The CV session helped a lot');
        $this->assertStringNotContainsString('unsure', $mentorView->getContent());

        $hidden = MentorshipReflection::where('shared', false)->value('id');
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/reflections/{$hidden}", ['shared' => true])->assertNotFound();
        $this->actingAsFresh($mentee)->putJson("/api/v1/mentorship/reflections/{$hidden}", ['shared' => true])->assertOk();
        $this->actingAsFresh($mentor)->getJson($this->url($m))->assertJsonCount(2, 'data.reflections');
        $this->actingAsFresh($mentee)->putJson("/api/v1/mentorship/reflections/{$hidden}", ['shared' => false])->assertOk();
        $this->assertNull(MentorshipReflection::find($hidden)->shared_at);
        $this->actingAsFresh($mentor)->getJson($this->url($m))->assertJsonCount(1, 'data.reflections');
        $this->actingAsFresh($mentee)->deleteJson("/api/v1/mentorship/reflections/{$hidden}")->assertOk()->assertJsonCount(1, 'data.reflections');

        $this->refused(fn () => MentorshipReflection::create(['mentee_id' => $mentor->id, 'mentorship_id' => $m->id, 'body' => 'Not mine', 'shared' => false]), 'reflection by the mentor');
    }

    /* Group sessions (L8) ---------------------------------------------------------------------- */

    public function test_group_sessions_invite_own_mentees_who_accept_or_decline(): void
    {
        [$mentor, $first, $m1] = $this->pair();
        [$second, $m2] = $this->mentee($mentor);
        [$third, $m3] = $this->mentee($mentor);
        [$otherMentor, $stranger, $foreign] = $this->pair();

        $this->group($mentor, [$m1->id])->assertStatus(422)->assertJsonValidationErrors('mentorship_ids');
        $this->group($mentor, [$m1->id, $foreign->id])->assertStatus(422)->assertJsonValidationErrors('mentorship_ids');
        $this->group($first, [$m1->id, $m2->id])->assertForbidden();

        $id = $this->group($mentor, [$m1->id, $m2->id, $m3->id])->assertCreated()->assertJsonPath('data.kind', 'group')->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.participants.0.response', 'accepted')->json('data.id');
        foreach ([$first, $second, $third] as $person) {
            Notification::assertSentTo($person, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_session_group_invited');
        }
        $this->actingAsFresh($otherMentor)->getJson("/api/v1/mentorship/sessions/{$id}")->assertNotFound();
        $this->actingAsFresh($stranger)->getJson("/api/v1/mentorship/sessions/{$id}")->assertNotFound();
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/sessions/{$id}/link", ['meeting_link' => self::LINK])->assertOk();

        $this->detail($first, $id)->assertOk()->assertJsonPath('data.can', ['accept', 'decline'])->assertJsonPath('data.meeting_link', null);
        $this->actingAsFresh($first)->postJson("/api/v1/mentorship/sessions/{$id}/respond", ['accept' => true])->assertOk()
            ->assertJsonPath('data.meeting_link', self::LINK)->assertJsonPath('data.can', ['decline']);
        $this->actingAsFresh($second)->postJson("/api/v1/mentorship/sessions/{$id}/respond", ['accept' => false])->assertOk()->assertJsonPath('data.meeting_link', null);
        $this->actingAsFresh($second)->postJson("/api/v1/mentorship/sessions/{$id}/respond", ['accept' => true])->assertStatus(422);
        $this->actingAsFresh($first)->postJson("/api/v1/mentorship/sessions/{$id}/cancel")->assertStatus(422);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/respond", ['accept' => true])->assertStatus(422);

        $view = $this->detail($third, $id)->assertOk()->assertJsonCount(4, 'data.participants');
        $this->assertStringNotContainsString($first->email, $view->getContent());
        $this->actingAsFresh($first)->getJson('/api/v1/mentorship/group-sessions')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.your_response', 'accepted');

        // A block between the mentor and a participant removes them; they no longer see the session.
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $m3->id])->assertCreated();
        $this->assertSame('removed', MentorshipSessionParticipant::where('session_id', $id)->where('user_id', $third->id)->value('response'));
        $this->detail($third, $id)->assertNotFound();
        $this->detail($first, $id)->assertJsonCount(3, 'data.participants');

        Notification::fake();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/cancel", ['reason' => 'Clash with an exam week'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        Notification::assertSentTo($first, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_session_cancelled');
        Notification::assertNotSentTo($second, OpportunityNotice::class);
        Notification::assertNotSentTo($third, OpportunityNotice::class);
    }

    public function test_group_session_limits_and_blocks_between_participants(): void
    {
        [$mentor, $first, $m1] = $this->pair();
        [$second, $m2] = $this->mentee($mentor);
        foreach (['2027-01-08', '2027-01-09', '2027-01-10', '2027-01-11'] as $day) {
            $this->group($mentor, [$m1->id, $m2->id], "{$day}T10:00:00Z")->assertCreated();
        }
        $this->group($mentor, [$m1->id, $m2->id], '2027-01-12T10:00:00Z')->assertStatus(422)->assertJsonValidationErrors('starts_at');
        MentorshipSession::where('kind', 'group')->where('starts_at', '>', '2027-01-09')->update(['status' => 'cancelled', 'cancel_kind' => 'cancelled']);
        $this->group($mentor, [$m1->id, $m2->id], '2027-01-08T10:30:00Z')->assertStatus(422)->assertJsonValidationErrors('starts_at');

        $id = MentorshipSession::where('kind', 'group')->where('status', 'scheduled')->value('id');
        foreach ([$first, $second] as $person) {
            $this->actingAsFresh($person)->postJson("/api/v1/mentorship/sessions/{$id}/respond", ['accept' => true])->assertOk();
        }
        MentorshipBlock::create(['blocker_id' => $first->id, 'blocked_id' => $second->id]);
        $this->actingAsFresh($second)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'My question'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'Welcome'])->assertCreated();
        $this->detail($first, $id)->assertJsonCount(1, 'data.agenda')->assertJsonPath('data.agenda.0.text', 'Welcome');
        $this->detail($mentor, $id)->assertJsonCount(2, 'data.agenda');

        $this->travelTo(CarbonImmutable::parse('2027-01-08 11:30:00', 'UTC'));
        $this->actingAsFresh($first)->postJson("/api/v1/mentorship/sessions/{$id}/outcome", ['outcome' => 'completed'])->assertStatus(422);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/outcome", ['outcome' => 'completed'])->assertOk()->assertJsonPath('data.status', 'completed');
        $this->detail($first, $id)->assertJsonPath('data.can', []);
    }

    /* Timeline and summary --------------------------------------------------------------------- */

    public function test_timeline_and_summary_show_only_shared_records(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/agreements'), [
            'frequency' => 'fortnightly', 'expected_months' => 3, 'communication' => 'Messages in YTP between sessions.',
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => [['title' => 'Find a first engineering job']],
        ])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/agreements/'.MentorshipAgreement::where('mentorship_id', $m->id)->value('id').'/accept')->assertOk();
        $id = $this->scheduled($mentor, $mentee, $m);
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/sessions/{$id}/link", ['meeting_link' => self::LINK])->assertOk();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/reflections'), ['body' => 'Hidden worry about money', 'shared' => false])->assertCreated();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/reflections'), ['body' => 'Shared progress', 'shared' => true])->assertCreated();
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => 'Confidential mentor thought'])->assertCreated();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/summary'))->assertStatus(405);
        $this->actingAsFresh($mentee)->getJson($this->url($m, '/summary'))->assertStatus(422);

        $this->travelTo(CarbonImmutable::parse('2027-01-06 11:30:00', 'UTC'));
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/sessions/{$id}/outcome", ['outcome' => 'completed'])->assertOk();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/actions'), ['title' => 'Apply to three firms', 'owner' => 'mentee'])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/actions/'.MentorshipActionItem::where('mentorship_id', $m->id)->value('id').'/done')->assertOk();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/end'), ['note' => 'Thank you'])->assertOk();

        $timeline = $this->actingAsFresh($mentor)->getJson($this->url($m, '/timeline'))->assertOk();
        $kinds = array_column($timeline->json('data'), 'kind');
        foreach (['started', 'agreement_accepted', 'session', 'reflection', 'action_done', 'ended'] as $kind) {
            $this->assertContains($kind, $kinds);
        }
        $this->assertSame(1, count(array_keys($kinds, 'reflection')));

        $summary = $this->actingAsFresh($mentor)->getJson($this->url($m, '/summary'))->assertOk()
            ->assertJsonPath('data.sessions_held', 1)->assertJsonPath('data.actions_done', 1)->assertJsonPath('data.can_download', false)
            ->assertJsonPath('data.disclaimer', MentorshipRecord::DISCLAIMER);
        foreach ([$timeline, $summary] as $response) {
            foreach (['Hidden worry', 'Confidential', 'meet.google.com', 'Shared progress'] as $never) {
                $this->assertStringNotContainsString($never, $response->getContent());
            }
        }
        $this->assertStringNotContainsStringIgnoringCase('certif', str_replace('not a certificate and does not assess or certify', '', $summary->json('data.disclaimer')));

        $pdf = $this->actingAsFresh($mentee)->get($this->url($m, '/summary.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->actingAsFresh($mentor)->get($this->url($m, '/summary.pdf'))->assertForbidden();
        $this->actingAsFresh($this->user('youth'))->getJson($this->url($m, '/summary'))->assertNotFound();
        $html = view('mentorship.summary', ['s' => $summary->json('data')])->render();
        $this->assertStringContainsString('It is not a certificate', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    /* Data download, account deletion and database guards -------------------------------------- */

    public function test_data_download_and_account_deletion(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m);
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/sessions/{$id}/agenda", ['text' => 'Review my CV'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson($this->url($m, '/actions'), ['title' => 'Update the CV', 'owner' => 'mentee'])->assertCreated();
        $this->actingAsFresh($mentee)->postJson($this->url($m, '/reflections'), ['body' => 'Own thoughts', 'shared' => false])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/private-notes', ['session_id' => $id, 'body' => 'Mentee private'])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 10:30:00', 'UTC'));
        $this->note($mentee, $id, 'Mentee shared note')->assertOk();

        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.agenda_items.0.text', 'Review my CV')
            ->assertJsonPath('mentorship.shared_notes.0.body', 'Mentee shared note')
            ->assertJsonPath('mentorship.private_notes.0.body', 'Mentee private')
            ->assertJsonPath('mentorship.mentorships.0.action_items.0.title', 'Update the CV')
            ->assertJsonPath('mentorship.mentorships.0.reflections.0.body', 'Own thoughts');
        $mentorExport = $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.mentorships.0.reflections', [])->assertJsonPath('mentorship.private_notes', []);
        $this->assertStringNotContainsString('Own thoughts', $mentorExport->getContent());

        app(AccountDeletionService::class)->delete($mentee);
        $this->assertSame(0, MentorshipPrivateNote::count());
        $this->assertSame(0, MentorshipReflection::count());
        $this->assertSame(1, MentorshipSharedNote::whereNull('author_id')->count());
        $this->assertSame(1, MentorshipAgendaItem::whereNull('author_id')->count());
        $this->assertSame(1, MentorshipActionItem::where('mentorship_id', $m->id)->count());
        $this->detail($mentor, $id)->assertOk()->assertJsonPath('data.shared_notes.0.author', 'Deleted account');
    }

    public function test_database_guards_and_no_location_columns(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $id = $this->scheduled($mentor, $mentee, $m);
        $now = now();
        $this->refused(fn () => DB::table('mentorship_private_notes')->insert(['id' => (string) Str::uuid(), 'author_id' => $mentor->id, 'mentorship_id' => $m->id,
            'session_id' => $id, 'body' => 'Both', 'created_at' => $now, 'updated_at' => $now]), 'private note on two targets');
        $this->refused(fn () => DB::table('mentorship_private_notes')->insert(['id' => (string) Str::uuid(), 'author_id' => $mentor->id,
            'body' => 'Neither', 'created_at' => $now, 'updated_at' => $now]), 'private note on nothing');
        $this->refused(fn () => DB::table('mentorship_action_items')->insert(['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'owner' => 'organisation',
            'title' => 'X', 'created_by' => $mentor->id, 'created_at' => $now, 'updated_at' => $now]), 'action owner outside mentor or mentee');
        $this->refused(fn () => DB::table('mentorship_shared_notes')->insert(['id' => (string) Str::uuid(), 'session_id' => $id, 'author_id' => $mentor->id,
            'body' => '', 'editable_until' => $now, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]), 'empty shared note');
        $this->refused(fn () => DB::table('mentorship_session_participants')->where('session_id', $id)->update(['response' => 'maybe']), 'unknown response');

        foreach (['mentorship_session_agenda_items', 'mentorship_shared_notes', 'mentorship_shared_note_versions', 'mentorship_private_notes',
            'mentorship_action_items', 'mentorship_reflections'] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
            foreach (['address', 'location', 'venue', 'town', 'province_id', 'phone', 'email', 'date_of_birth', 'nrc', 'gender', 'meeting_link'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
    }
}
