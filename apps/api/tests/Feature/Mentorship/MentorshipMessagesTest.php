<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipMessage;
use App\Modules\Mentorship\Models\MentorshipProgrammeAnnouncement;
use App\Modules\Mentorship\Models\MentorshipProgrammeEvent;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Mentorship\Services\MentorshipExport;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Talent\Models\Language;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.8b "Messages" (M7_8_PLAN §4.1, §4.4, §4.5, D-189, Q7 to Q13, Q15). */
class MentorshipMessagesTest extends IdentityTestCase
{
    private const NOW = '2027-03-01 08:00:00';

    private string $topic;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->topic = MentorTopic::active()->value('id');
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentor(): User
    {
        $mentor = $this->declared($this->user('mentor', 'youth'));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    /** An active mentorship between a new mentor and a new mentee. @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->mentor();
        $mentee = $this->declared($this->user('youth'));

        return [$mentor, $mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()])];
    }

    private function messages(Mentorship $m): string
    {
        return "/api/v1/mentorship/mentorships/{$m->id}/messages";
    }

    /** @return array{0: Organisation, 1: User} a verified organisation offering mentorship; its owner manages and coordinates programmes */
    private function organisation(): array
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe-mentors@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->grant($member, [Key::PROGRAMME_MANAGER, Key::COORDINATOR]);
        $profile = OrganisationMentorshipProfile::create(['organisation_id' => $org->id, 'summary' => str_repeat('We mentor young people. ', 3)]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);
        $profile->languages()->sync([Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id]);

        return [$org->refresh(), $owner];
    }

    /** @param list<string> $keys */
    private function grant(OrganisationMember $member, array $keys): void
    {
        foreach ($keys as $key) {
            Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $member->user_id, 'granted_at' => now()]);
        }
    }

    /** @param list<string> $keys */
    private function colleague(Organisation $org, array $keys): User
    {
        $user = $this->user('employer');
        $this->grant(OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $user->id, 'role' => 'recruiter', 'joined_at' => now()]), $keys);

        return $user;
    }

    private function url(Organisation $org, string $path = ''): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship{$path}";
    }

    /** A published programme open for applications, with one accepted mentor. @return array{0: string, 1: User} */
    private function programme(Organisation $org, User $manager): array
    {
        $today = CarbonImmutable::now(Programmes::ZONE);
        $id = (string) $this->actingAsFresh($manager)->postJson($this->url($org, '/programmes'), [
            'title' => 'Graduate engineers programme', 'summary' => 'Six months of mentoring for new engineers.',
            'description' => str_repeat('Each participant is matched with an experienced engineer. ', 2), 'objectives' => null,
            'eligibility' => ['A recent engineering graduate'], 'admission' => 'first_come', 'places' => 20, 'per_mentor_limit' => null,
            'applications_open_on' => $today->toDateString(), 'applications_close_on' => $today->addDays(10)->toDateString(),
            'starts_on' => $today->addDays(14)->toDateString(), 'ends_on' => $today->addMonths(6)->toDateString(), 'topics' => [$this->topic],
        ])->assertCreated()->json('data.id');
        $mentor = $this->mentor();
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/mentors"), ['user_id' => $mentor->id])->assertCreated();
        $row = MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $mentor->id)->where('status', 'invited')->firstOrFail();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$row->id}/accept")->assertOk();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/actions/publish"))->assertOk();

        return [$id, $mentor];
    }

    /** Applies (first come: accepted at once) and confirms. */
    private function participant(string $id): MentorshipProgrammeMember
    {
        $mentee = $this->declared($this->user('youth'));
        $application = (string) $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programmes/{$id}/applications", [
            'statement' => 'I graduated last year and want help finding my first job.', 'eligibility_confirmed' => true,
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programme-applications/{$application}/confirm")->assertOk();

        return MentorshipProgrammeMember::where('application_id', $application)->firstOrFail();
    }

    /** @return list<string> the kinds of the person's mentorship list entries */
    private function kinds(User $user): array
    {
        return $user->fresh()->notifications()->where('data->workspace', 'mentorship')->get()->pluck('data.kind')->sort()->values()->all();
    }

    private function refused(callable $statement): void
    {
        try {
            DB::transaction($statement);
            $this->fail('The database allowed it');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    /* Messages (Q7, Q8, Q11, Q12) ------------------------------------------------------------- */

    public function test_only_the_mentor_and_mentee_read_and_write_the_conversation(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        [$org, $owner] = $this->organisation();
        $m->forceFill(['organisation_id' => $org->id])->save();

        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'Welcome! What would you like to work on first?'])->assertCreated()
            ->assertJsonPath('data.can_write', true)->assertJsonPath('data.messages.0.from_you', true)->assertJsonPath('data.messages.0.sender', 'You')
            ->assertJsonPath('online_only_warning', null);
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => "  My CV, please.\r\n"])->assertCreated()
            ->assertJsonPath('data.messages.1.body', 'My CV, please.');

        // Nobody else reaches it: another user, the organisation's staff, or a made-up message (Q12).
        foreach ([$this->user('youth'), $owner, $this->colleague($org, [Key::ADMIN, Key::REPORTING])] as $outsider) {
            $this->actingAsFresh($outsider)->getJson($this->messages($m))->assertNotFound();
            $this->actingAsFresh($outsider)->postJson($this->messages($m), ['body' => 'Hello'])->assertNotFound();
        }
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertOk();
        $page = $this->actingAsFresh($mentee)->getJson($this->messages($m))->assertOk()
            ->assertJsonPath('data.messages.0.sender', $mentor->full_name)->assertJsonPath('data.messages.0.from_you', false)
            ->assertJsonPath('data.messages.0.withdraw_until', null)->assertJsonCount(2, 'data.messages');
        $this->assertStringNotContainsString('seen', $page->getContent());

        // Rules: text only, 1 to 2,000 characters.
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => " \n "])->assertJsonValidationErrors('body');
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => str_repeat('a', 2001)])->assertJsonValidationErrors('body');
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => str_repeat('a', 2000)])->assertCreated();

        // The online-only warning: phone numbers, email addresses, addresses and meeting in person; never a block.
        foreach (['Call me on +260 977 123 456', 'Write to me at grace@example.com', 'Shall we meet in person at the mall?', 'I live on Cairo Road, plot no 5'] as $text) {
            $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => $text])->assertCreated()->assertJsonPath('online_only_warning', MentorshipWork::ONLINE_ONLY);
        }
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => 'Our session is on 2027-03-04 at 14:00.'])->assertCreated()->assertJsonPath('online_only_warning', null);
    }

    public function test_unread_counts_withdrawing_the_rate_limit_and_ended_mentorships(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $first = $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'First message'])->json('data.messages.0.id');
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'Second message'])->assertCreated();

        // Each person sees only their own unread count (Q11), in the mentorship lists.
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertOk()->assertJsonPath('data.0.unread_messages', 2);
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/mentorships?as=mentor')->assertOk()->assertJsonPath('data.0.unread_messages', 0);
        $this->actingAsFresh($mentee)->getJson($this->messages($m))->assertOk();
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/mentorships')->assertJsonPath('data.0.unread_messages', 0);

        // Withdrawing: the sender only, within 5 minutes; both then see "withdrawn" without the text, which is kept.
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/messages/{$first}/withdraw")->assertNotFound();
        $this->actingAsFresh($this->user('youth'))->postJson("/api/v1/mentorship/messages/{$first}/withdraw")->assertNotFound();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/messages/{$first}/withdraw")->assertOk()
            ->assertJsonPath('data.messages.0.withdrawn', true)->assertJsonPath('data.messages.0.body', null);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/messages/{$first}/withdraw")->assertJsonValidationErrors('message');
        $this->assertSame('First message', MentorshipMessage::findOrFail($first)->body);
        $this->assertStringNotContainsString('First message', $this->actingAsFresh($mentee)->getJson($this->messages($m))->getContent());
        $late = $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'Third message'])->json('data.messages.2.id');
        $this->actingAsFresh($mentor)->getJson($this->messages($m))->assertJsonPath('data.messages.2.withdraw_until', now()->addMinutes(5)->toIso8601ZuluString());
        $this->travel(6)->minutes();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/messages/{$late}/withdraw")->assertJsonValidationErrors('message');

        // At most 60 messages an hour per person (Q8).
        MentorshipMessage::insert(collect(range(1, 57))->map(fn (int $i) => ['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'sender_id' => $mentor->id,
            'body' => "Bulk {$i}", 'sent_at' => now()->subMinutes(10)])->all());
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'One too many'])->assertJsonValidationErrors('body');
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => 'The mentee is not limited by the mentor'])->assertCreated();

        // After the end, both still read the conversation; nobody writes.
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$m->id}/end", ['reason' => 'goals_met'])->assertOk();
        $this->actingAsFresh($mentor)->getJson($this->messages($m))->assertOk()->assertJsonPath('data.can_write', false);
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => 'Too late'])->assertJsonValidationErrors('body');
    }

    public function test_message_notices_never_carry_the_text_and_email_at_most_every_six_hours(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'PRIVATE TEXT one'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'PRIVATE TEXT two'])->assertCreated();

        // A list entry for each message (Q10); the first one only was emailed in the 6 hours.
        $entries = $mentee->fresh()->notifications()->where('data->kind', 'mentorship_message')->get();
        $this->assertCount(2, $entries);
        $this->assertSame(1, $entries->filter(fn ($n) => isset($n->data['message_email']))->count());
        $this->assertSame("/app/mentorship/m/{$m->id}#messages", $entries->first()->data['link']);
        $this->assertStringNotContainsString('PRIVATE', json_encode($entries->pluck('data')->all()));
        $this->assertSame([], $this->kinds($mentor));

        Notification::fake();
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'PRIVATE TEXT three'])->assertCreated();
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn (OpportunityNotice $n, array $channels) => $n->kind === 'mentorship_message' && $channels === ['database']
            && ! str_contains(implode(' ', $n->lines), 'PRIVATE'));
        $this->travel(7)->hours();
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'PRIVATE TEXT four'])->assertCreated();
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn (OpportunityNotice $n, array $channels) => $n->kind === 'mentorship_message' && $channels === ['mail', 'database']);
        Notification::assertSentTimes(OpportunityNotice::class, 2);

        // Email can be turned off with the "messages" group; the list keeps the entry.
        $this->actingAsFresh($mentor)->putJson('/api/v1/mentorship/notice-preferences', ['email' => ['messages' => false]])->assertOk();
        Notification::fake();
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => 'PRIVATE TEXT reply'])->assertCreated();
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn (OpportunityNotice $n, array $channels) => $n->kind === 'mentorship_message' && $channels === ['database']);
    }

    /* Announcements (Q13) and the dashboard (Q12) ---------------------------------------------- */

    public function test_announcements_reach_their_audience_one_way(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->programme($org, $manager);
        $first = $this->participant($id);
        $second = $this->participant($id);
        $announce = fn (User $user, string $audience, string $body = 'Welcome to the programme. Our first group session is next week.') => $this->actingAsFresh($user)
            ->postJson($this->url($org, "/programmes/{$id}/announcements"), ['audience' => $audience, 'body' => $body]);

        // Only the programme's managers post.
        $announce($this->colleague($org, [Key::COORDINATOR]), 'both')->assertForbidden();
        $announce($this->user('employer'), 'both')->assertNotFound();
        $announce($manager, 'everyone')->assertJsonValidationErrors('audience');
        $announce($manager, 'both', str_repeat('a', 2001))->assertJsonValidationErrors('body');

        Notification::fake();
        $announce($manager, 'participants', 'For participants: please complete your profile.')->assertCreated()
            ->assertJsonPath('data.announcements.0.audience', 'participants')->assertJsonPath('data.announcements.0.author', $manager->full_name)
            ->assertJsonPath('data.can_announce', true);
        $announce($manager, 'mentors', 'For mentors: the briefing is on Friday.')->assertCreated();
        $announce($manager, 'both')->assertCreated();
        foreach ([$first->mentee, $second->mentee] as $participant) {
            Notification::assertSentToTimes($participant, OpportunityNotice::class, 2);
        }
        Notification::assertSentToTimes($mentor, OpportunityNotice::class, 2);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn (OpportunityNotice $n, array $channels) => $n->kind === 'programme_announcement' && $channels === ['mail', 'database']
            && ! str_contains(implode(' ', $n->lines), 'briefing'));
        $this->assertSame(3, MentorshipProgrammeEvent::where('programme_id', $id)->where('subject', 'announcement')->count());

        // Participants see theirs on My programmes, with the organisation as the sender; never other participants.
        $mine = $this->actingAsFresh($first->mentee)->getJson('/api/v1/mentorship/programme-applications')->assertOk()
            ->assertJsonCount(2, 'data.0.announcements')->assertJsonPath('data.0.announcements.1.body', 'For participants: please complete your profile.');
        $this->assertStringNotContainsString('briefing', $mine->getContent());
        $this->assertStringNotContainsString($second->mentee->full_name, $mine->getContent());
        $this->assertStringNotContainsString($manager->full_name, $mine->getContent());
        // Mentors see theirs under their programmes.
        $theirs = $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/programme-mentoring')->assertOk()
            ->assertJsonCount(2, 'data.invitations.0.announcements')->assertJsonPath('data.invitations.0.announcements.1.body', 'For mentors: the briefing is on Friday.');
        $this->assertStringNotContainsString('complete your profile', $theirs->getContent());
        // A participant who leaves no longer sees them.
        $this->actingAsFresh($second->mentee)->postJson("/api/v1/mentorship/programme-applications/{$second->application_id}/leave")->assertOk()
            ->assertJsonPath('data.announcements', []);

        // At most 10 a day per programme.
        MentorshipProgrammeAnnouncement::insert(collect(range(1, 7))->map(fn (int $i) => ['id' => (string) Str::uuid(), 'programme_id' => $id, 'author_id' => $manager->id,
            'audience' => 'both', 'body' => "Bulk {$i}", 'posted_at' => now()->subHour()])->all());
        $announce($manager, 'both')->assertJsonValidationErrors('body');
    }

    public function test_the_dashboard_counts_messages_as_activity_without_reading_them(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->programme($org, $manager);
        $member = $this->participant($id);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/actions/start"))->assertOk();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/members/{$member->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();
        $m = Mentorship::findOrFail($this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$member->id}/accept")->assertCreated()->json('data.mentorship_id'));

        $this->travel(30)->days();
        $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/dashboard"))->assertOk()->assertJsonPath('data.mentorships.0.quiet', true);
        $this->actingAsFresh($member->mentee)->postJson($this->messages($m), ['body' => 'SECRET MESSAGE about my week'])->assertCreated();
        $this->travel(1)->minutes();

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = mb_strtolower($q->sql);
        });
        $page = $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/dashboard"))->assertOk()
            ->assertJsonPath('data.mentorships.0.quiet', false)->assertJsonPath('data.mentorships.0.days_since_activity', 0);
        $this->assertStringNotContainsString('SECRET', $page->getContent());
        $read = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'mentorship_messages')));
        $this->assertNotEmpty($read);
        foreach ($read as $sql) {
            $this->assertStringNotContainsString('body', $sql, $sql);
            $this->assertStringNotContainsString('*', str_replace('count(*)', '', $sql), $sql);
        }
    }

    /* Data download, deletion and the database guards (Q15) ------------------------------------ */

    public function test_data_download_deletion_and_database_guards(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $this->actingAsFresh($mentee)->postJson($this->messages($m), ['body' => 'My own message'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson($this->messages($m), ['body' => 'The mentor writes back'])->assertCreated();
        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonCount(1, 'mentorship.mentorships.0.messages_sent')->assertJsonPath('mentorship.mentorships.0.messages_sent.0.body', 'My own message');

        [$org, $manager] = $this->organisation();
        [$id] = $this->programme($org, $manager);
        $member = $this->participant($id);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/announcements"), ['audience' => 'participants', 'body' => 'Hello participants'])->assertCreated();
        $this->actingAsFresh($member->mentee)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.announcements_received.0.body', 'Hello participants');
        // Employer-only accounts have no data download page; the export itself lists what the manager posted.
        $this->assertSame('participants', app(MentorshipExport::class)->for($manager->fresh())['announcements_posted'][0]['audience']);

        // Guards: messages are append-only (withdraw once, within 5 minutes) and written only by the two people.
        $message = MentorshipMessage::where('sender_id', $mentee->id)->firstOrFail();
        $this->refused(fn () => DB::table('mentorship_messages')->where('id', $message->id)->update(['body' => 'Changed']));
        $this->refused(fn () => DB::table('mentorship_messages')->where('id', $message->id)->delete());
        $this->refused(fn () => DB::table('mentorship_messages')->where('id', $message->id)->update(['withdrawn_at' => now()->addMinutes(6)]));
        $this->refused(fn () => DB::table('mentorship_messages')->insert(['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'sender_id' => $manager->id, 'body' => 'Outsider', 'sent_at' => now()]));
        $this->refused(fn () => DB::table('mentorship_messages')->insert(['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'sender_id' => $mentee->id, 'body' => str_repeat('a', 2001), 'sent_at' => now()]));
        $announcement = MentorshipProgrammeAnnouncement::firstOrFail();
        $this->refused(fn () => DB::table('mentorship_programme_announcements')->where('id', $announcement->id)->update(['body' => 'Changed']));
        $this->refused(fn () => DB::table('mentorship_programme_announcements')->where('id', $announcement->id)->delete());
        $this->refused(fn () => DB::table('mentorship_programme_announcements')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id, 'audience' => 'everyone', 'body' => 'x', 'posted_at' => now()]));
        DB::table('mentorship_messages')->where('id', $message->id)->update(['withdrawn_at' => now()]);
        $this->refused(fn () => DB::table('mentorship_messages')->where('id', $message->id)->update(['withdrawn_at' => now()->addMinute()]));

        // Deletion: the messages stay for the other person, with "Deleted account" as the sender (Q15).
        app(AccountDeletionService::class)->delete($mentor->fresh());
        $this->assertSame(2, MentorshipMessage::where('mentorship_id', $m->id)->count());
        $this->actingAsFresh($mentee)->getJson($this->messages($m))->assertOk()->assertJsonPath('data.messages.1.sender', 'Deleted account')
            ->assertJsonPath('data.messages.1.body', 'The mentor writes back')->assertJsonPath('data.can_write', false);
        DB::table('mentorship_programme_announcements')->where('id', $announcement->id)->update(['author_id' => null]);
        $this->assertNull($announcement->fresh()->author_id);
        $this->assertSame(0, DB::table('mentorship_message_reads')->where('user_id', $mentor->id)->count());
    }
}
