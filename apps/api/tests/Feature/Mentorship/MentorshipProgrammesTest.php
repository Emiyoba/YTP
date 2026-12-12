<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipProfileView;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication;
use App\Modules\Mentorship\Models\MentorshipProgrammeEvent;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Opportunities\Services\Organisations;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\TalentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.7a "Programmes and places" (M7_7_PLAN §4.2 to §4.7, D-179, P2 to P9, P15). */
class MentorshipProgrammesTest extends IdentityTestCase
{
    private const NOW = '2027-01-11 06:00:00';

    private string $topic;

    private string $language;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
        $this->topic = MentorTopic::active()->value('id');
        $this->language = Language::firstOrCreate(['slug' => 'english'], ['name' => 'English', 'status' => 'active'])->id;
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentee(): User
    {
        return $this->declared($this->user('youth'));
    }

    private function mentor(int $capacity = 3, array $roles = ['mentor']): User
    {
        $mentor = $this->declared($this->user(...$roles));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => $capacity, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    /**
     * A verified organisation that offers mentorship with a published profile; its owner holds $keys.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $roles
     * @return array{0: Organisation, 1: User, 2: OrganisationMember}
     */
    private function organisation(array $keys = [Key::PROGRAMME_MANAGER, Key::COORDINATOR], array $roles = ['employer']): array
    {
        $owner = $this->user(...$roles);
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->grant($member, $keys);
        $profile = OrganisationMentorshipProfile::create(['organisation_id' => $org->id, 'summary' => str_repeat('We mentor young people. ', 3)]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);
        $profile->languages()->sync([$this->language]);

        return [$org->refresh(), $owner, $member];
    }

    /** @param list<string> $keys */
    private function colleague(Organisation $org, array $keys): User
    {
        $user = $this->user('employer');
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $user->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->grant($member, $keys);

        return $user;
    }

    /** @param list<string> $keys */
    private function grant(OrganisationMember $member, array $keys): void
    {
        foreach ($keys as $key) {
            Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $member->user_id, 'granted_at' => now()]);
        }
    }

    private function affiliate(Organisation $org, User $mentor): void
    {
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
    }

    private function url(Organisation $org, string $path = ''): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship/programmes{$path}";
    }

    /** @param array<string, mixed> $extra */
    private function fields(array $extra = []): array
    {
        $today = CarbonImmutable::now(Programmes::ZONE);

        return $extra + [
            'title' => 'Graduate engineers programme', 'summary' => 'Six months of mentoring for new engineers.',
            'description' => str_repeat('Each participant is matched with an experienced engineer. ', 2),
            'objectives' => 'A first engineering job or a clear plan.', 'eligibility' => ['A recent engineering graduate', 'Living in Zambia'],
            'admission' => 'reviewed', 'places' => 10, 'per_mentor_limit' => null,
            'applications_open_on' => $today->toDateString(), 'applications_close_on' => $today->addDays(10)->toDateString(),
            'starts_on' => $today->addDays(14)->toDateString(), 'ends_on' => $today->addMonths(6)->toDateString(), 'topics' => [$this->topic],
        ];
    }

    private function create(Organisation $org, User $manager, array $extra = []): string
    {
        return (string) $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields($extra))->assertCreated()->json('data.id');
    }

    /** A published programme with an accepted mentor; applications open today. @return array{0: string, 1: User} */
    private function published(Organisation $org, User $manager, array $extra = [], ?User $mentor = null): array
    {
        $id = $this->create($org, $manager, $extra);
        $mentor ??= $this->mentor();
        $this->affiliate($org, $mentor);
        $this->addMentor($org, $manager, $id, $mentor);
        $this->act($org, $manager, $id, 'publish')->assertOk()->assertJsonPath('data.status', 'applications_open');

        return [$id, $mentor];
    }

    private function addMentor(Organisation $org, User $manager, string $id, User $mentor): void
    {
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/mentors"), ['user_id' => $mentor->id])->assertCreated();
        $row = MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $mentor->id)->where('status', 'invited')->firstOrFail();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$row->id}/accept")->assertOk();
    }

    private function act(Organisation $org, User $manager, string $id, string $action, ?string $note = null): TestResponse
    {
        return $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/actions/{$action}"), array_filter(['note' => $note]));
    }

    private function apply(User $mentee, string $id, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programmes/{$id}/applications", $extra + [
            'statement' => 'I graduated last year and want help finding my first job.', 'eligibility_confirmed' => true,
        ]);
    }

    /** Applies, is accepted and confirms. Returns the participant row. */
    private function participant(Organisation $org, User $manager, string $id, ?User $mentee = null): MentorshipProgrammeMember
    {
        $mentee ??= $this->mentee();
        $application = (string) $this->apply($mentee, $id)->assertCreated()->json('data.id');
        if (MentorshipProgrammeApplication::find($application)->status === 'submitted') {
            $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/applications/{$application}/accept"))->assertOk();
        }
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programme-applications/{$application}/confirm")->assertOk()
            ->assertJsonPath('data.participation.status', 'waiting_for_mentor');

        return MentorshipProgrammeMember::where('application_id', $application)->firstOrFail();
    }

    /** Offers the participant to the mentor, who accepts. */
    private function match(Organisation $org, User $coordinator, string $id, MentorshipProgrammeMember $member, User $mentor): Mentorship
    {
        $this->actingAsFresh($coordinator)->postJson($this->url($org, "/{$id}/members/{$member->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();
        $mentorshipId = $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$member->id}/accept")->assertCreated()->json('data.mentorship_id');

        return Mentorship::findOrFail($mentorshipId);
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

    /* The whole journey ------------------------------------------------------------------------ */

    public function test_a_programme_runs_from_draft_to_a_programme_mentorship(): void
    {
        [$org, $manager] = $this->organisation();
        $id = $this->create($org, $manager);
        $this->actingAsFresh($manager)->getJson($this->url($org))->assertOk()->assertJsonPath('data.0.status', 'draft')->assertJsonPath('data.0.you_manage', true);

        // Publishing needs a mentor who accepted (P6).
        $this->act($org, $manager, $id, 'publish')->assertJsonValidationErrors('programme');
        $mentor = $this->mentor();
        $this->affiliate($org, $mentor);
        $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}"))->assertOk()->assertJsonPath('data.invitable_mentors.0.name', $mentor->full_name);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/mentors"), ['user_id' => $mentor->id])->assertCreated();
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_mentor_invited');
        $this->act($org, $manager, $id, 'publish')->assertJsonValidationErrors('programme');
        $invitation = $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/programme-mentoring')->assertOk()->json('data.invitations.0.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$invitation}/accept")->assertOk()->assertJsonPath('data.invitations.0.status', 'active');

        // Applications open on publishing, because the opening date is today.
        $this->act($org, $manager, $id, 'publish')->assertOk()->assertJsonPath('data.status', 'applications_open');

        // A mentee finds it: no manager or mentor names on the public page.
        $mentee = $this->mentee();
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/programmes')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.places_left', null);
        $page = $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/programmes/{$id}")->assertOk()
            ->assertJsonPath('data.eligibility.0', 'A recent engineering graduate')->assertJsonPath('data.your_application', null);
        $this->assertStringNotContainsString($mentor->full_name, $page->getContent());
        $this->assertStringNotContainsString($manager->full_name, $page->getContent());

        // Applying needs the eligibility confirmation (P4).
        $this->apply($mentee, $id, ['eligibility_confirmed' => false])->assertJsonValidationErrors('eligibility_confirmed');
        $application = $this->apply($mentee, $id)->assertCreated()->assertJsonPath('data.status', 'submitted')->json('data.id');
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_application_received');
        Notification::assertNotSentTo($manager, OpportunityNotice::class);

        // The manager accepts; the mentee confirms within 7 days (P5).
        $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}"))->assertJsonPath('data.applications.0.applicant', $mentee->full_name)
            ->assertJsonPath('data.applications_waiting', 1);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/applications/{$application}/accept"), ['message' => 'Welcome aboard.'])->assertOk()
            ->assertJsonPath('data.places_taken', 1);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_application_accepted' && str_contains(implode(' ', $n->lines), 'Welcome aboard.'));
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/programme-applications')->assertJsonPath('data.0.status', 'accepted')->assertJsonPath('data.0.confirm_by', now()->addDays(7)->toIso8601ZuluString());
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programme-applications/{$application}/confirm")->assertOk()
            ->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.participation.status', 'waiting_for_mentor');
        $member = MentorshipProgrammeMember::where('application_id', $application)->firstOrFail();

        // Matching waits for the programme to start; then a coordinator offers the participant to the mentor.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$member->id}/offer"), ['mentor_id' => $mentor->id])->assertJsonValidationErrors('programme');
        $this->act($org, $manager, $id, 'start')->assertOk()->assertJsonPath('data.status', 'active');
        $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}/members/{$member->id}"))->assertOk()
            ->assertJsonPath('data.offerable_mentors.0.user_id', $mentor->id)->assertJsonPath('data.statement', 'I graduated last year and want help finding my first job.');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$member->id}/offer"), ['mentor_id' => $mentor->id])->assertOk()
            ->assertJsonPath('data.members.0.status', 'offered')->assertJsonPath('data.members.0.offered_to', $mentor->full_name);
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_participant_offered');
        // The participant never sees who it was offered to.
        $mine = $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/programme-applications')->assertJsonPath('data.0.participation.status', 'waiting_for_mentor');
        $this->assertStringNotContainsString($mentor->full_name, $mine->getContent());

        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/programme-mentoring')->assertJsonPath('data.offers.0.mentee', $mentee->full_name)
            ->assertJsonPath('data.offers.0.programme.title', 'Graduate engineers programme');
        $mentorshipId = $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$member->id}/accept")->assertCreated()->json('data.mentorship_id');
        $mentorship = Mentorship::findOrFail($mentorshipId);
        $this->assertSame([$org->id, $id, null], [$mentorship->organisation_id, $mentorship->programme_id, $mentorship->request_id]);
        Notification::assertSentTo($mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_matched' && str_contains($n->lines[0], $mentor->full_name));

        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/programme-applications')->assertJsonPath('data.0.participation.status', 'matched')
            ->assertJsonPath('data.0.participation.mentor', $mentor->full_name);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$mentorshipId}")->assertOk()
            ->assertJsonPath('data.programme.title', 'Graduate engineers programme')->assertJsonPath('data.organisation', 'Kabwe Mentors');
        $this->assertSame(1, MentorshipProgrammeEvent::where('programme_id', $id)->where('event', 'matched')->count());
        $this->assertTrue(AuditLog::where('action', 'mentorship.programme.matched')->exists());
    }

    /* Who sees what (P2) ----------------------------------------------------------------------- */

    public function test_permissions_managers_admins_and_coordinators(): void
    {
        [$org, $owner] = $this->organisation([Key::PROGRAMME_MANAGER]);
        $id = $this->create($org, $owner);
        $otherManager = $this->colleague($org, [Key::PROGRAMME_MANAGER]);
        $coordinator = $this->colleague($org, [Key::COORDINATOR]);
        $admin = $this->colleague($org, [Key::ADMIN]);
        $nobody = $this->colleague($org, []);
        $reporting = $this->colleague($org, [Key::REPORTING]);

        // Outsiders get 404; members without a programme key get 403 on the list.
        $this->actingAsFresh($this->user('employer'))->getJson($this->url($org))->assertNotFound();
        $this->actingAsFresh($nobody)->getJson($this->url($org))->assertForbidden();
        $this->actingAsFresh($reporting)->getJson($this->url($org))->assertForbidden();
        $this->actingAsFresh($nobody)->postJson($this->url($org), $this->fields())->assertForbidden();

        // A manager does not see programmes they do not manage (P2).
        $this->actingAsFresh($otherManager)->getJson($this->url($org))->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($otherManager)->getJson($this->url($org, "/{$id}"))->assertNotFound();
        $this->actingAsFresh($otherManager)->putJson($this->url($org, "/{$id}"), $this->fields())->assertNotFound();

        // Coordinators and admins see it but cannot change it.
        $this->actingAsFresh($coordinator)->getJson($this->url($org, "/{$id}"))->assertOk()->assertJsonPath('data.can', [])->assertJsonMissingPath('data.applications');
        $this->act($org, $coordinator, $id, 'publish')->assertForbidden();
        $this->actingAsFresh($admin)->getJson($this->url($org))->assertOk()->assertJsonCount(1, 'data');
        $this->actingAsFresh($admin)->putJson($this->url($org, "/{$id}"), $this->fields())->assertForbidden();

        // An admin adds the second manager, who then manages it; managers cannot be removed down to none.
        $otherMember = OrganisationMember::where('organisation_id', $org->id)->where('user_id', $otherManager->id)->value('id');
        $this->actingAsFresh($coordinator)->postJson($this->url($org, "/{$id}/managers"), ['member_id' => $otherMember])->assertForbidden();
        $this->actingAsFresh($admin)->postJson($this->url($org, "/{$id}/managers"), ['member_id' => OrganisationMember::where('user_id', $nobody->id)->value('id')])
            ->assertJsonValidationErrors('member_id');
        $managers = $this->actingAsFresh($admin)->postJson($this->url($org, "/{$id}/managers"), ['member_id' => $otherMember])->assertOk()->json('data.managers');
        $this->assertCount(2, $managers);
        $this->actingAsFresh($otherManager)->putJson($this->url($org, "/{$id}"), $this->fields(['title' => 'Renamed programme']))->assertOk()->assertJsonPath('data.title', 'Renamed programme');
        $this->actingAsFresh($otherManager)->deleteJson($this->url($org, "/{$id}/managers/{$managers[0]['id']}"))->assertForbidden();
        $this->actingAsFresh($admin)->deleteJson($this->url($org, "/{$id}/managers/{$managers[0]['id']}"))->assertOk()->assertJsonCount(1, 'data.managers');
        $this->actingAsFresh($admin)->deleteJson($this->url($org, "/{$id}/managers/{$managers[1]['id']}"))->assertJsonValidationErrors('manager');
        $this->actingAsFresh($owner)->getJson($this->url($org, "/{$id}"))->assertNotFound();

        // Losing the key ends managing at once.
        Key::where('organisation_member_id', $otherMember)->delete();
        $this->actingAsFresh($otherManager)->getJson($this->url($org, "/{$id}"))->assertNotFound();
    }

    /* Lifecycle and dates ---------------------------------------------------------------------- */

    public function test_lifecycle_rules_dates_and_the_daily_round(): void
    {
        [$org, $manager] = $this->organisation();
        $today = CarbonImmutable::now(Programmes::ZONE);

        // Dates and limits are checked.
        $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields(['applications_close_on' => $today->subDay()->toDateString()]))->assertJsonValidationErrors('applications_close_on');
        $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields(['ends_on' => $today->addMonths(19)->toDateString()]))->assertJsonValidationErrors('ends_on');
        $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields(['places' => 501]))->assertJsonValidationErrors('places');
        $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields(['eligibility' => array_fill(0, 9, 'A rule')]))->assertJsonValidationErrors('eligibility');
        $this->actingAsFresh($manager)->postJson($this->url($org), $this->fields(['topics' => []]))->assertJsonValidationErrors('topics');

        // A programme opening later is published, then opens, closes, starts and completes on its dates.
        [$id] = $this->published($org, $manager, [], null);
        $later = $this->create($org, $manager, ['applications_open_on' => $today->addDays(2)->toDateString(), 'applications_close_on' => $today->addDays(5)->toDateString(),
            'starts_on' => $today->addDays(7)->toDateString(), 'ends_on' => $today->addDays(40)->toDateString()]);
        $mentor = MentorshipProgrammeMentor::where('programme_id', $id)->value('user_id');
        $this->addMentor($org, $manager, $later, User::findOrFail($mentor));
        $this->act($org, $manager, $later, 'publish')->assertOk()->assertJsonPath('data.status', 'published');
        $this->apply($this->mentee(), $later)->assertJsonValidationErrors('application');

        $this->travel(2)->days();
        app(Programmes::class)->tick();
        $this->assertSame('applications_open', MentorshipProgramme::find($later)->status);
        $this->travel(4)->days();
        app(Programmes::class)->tick();
        $this->assertSame('applications_closed', MentorshipProgramme::find($later)->status);
        $this->travel(1)->days();
        app(Programmes::class)->tick();
        $this->assertSame('active', MentorshipProgramme::find($later)->status);
        $this->travel(20)->days();
        app(Programmes::class)->tick();
        $this->assertNotNull(MentorshipProgramme::find($later)->ending_notice_sent_at);
        $this->travel(14)->days();
        app(Programmes::class)->tick();
        $this->assertSame('completed', MentorshipProgramme::find($later)->status);
        $this->assertSame(['created', 'published', 'applications_opened', 'applications_closed', 'started', 'completed'],
            MentorshipProgrammeEvent::where('programme_id', $later)->where('subject', 'programme')->orderBy('id')->pluck('event')->all());
        $this->act($org, $manager, $later, 'archive')->assertOk()->assertJsonPath('data.status', 'archived');
        $this->actingAsFresh($manager)->putJson($this->url($org, "/{$later}"), $this->fields())->assertJsonValidationErrors('programme');
    }

    public function test_suspending_hiding_and_completing_early(): void
    {
        [$org, $manager] = $this->organisation();
        [$id] = $this->published($org, $manager);
        $mentee = $this->mentee();

        // Suspended: out of discovery, no applications; resumed where it was.
        $this->act($org, $manager, $id, 'suspend', 'Reviewing the programme.')->assertOk()->assertJsonPath('data.status', 'suspended')->assertJsonPath('data.can', ['resume']);
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/programmes')->assertJsonCount(0, 'data');
        $this->apply($mentee, $id)->assertNotFound();
        $this->act($org, $manager, $id, 'resume')->assertOk()->assertJsonPath('data.status', 'applications_open');

        // A suspended organisation hides its programmes (J3).
        DB::table('organisations')->where('id', $org->id)->update(['suspended_at' => now()]);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/programmes/{$id}")->assertNotFound();
        DB::table('organisations')->where('id', $org->id)->update(['suspended_at' => null]);

        // Completing before the end date needs a reason; a draft can be deleted, a published programme cannot.
        $this->act($org, $manager, $id, 'start')->assertOk();
        $this->act($org, $manager, $id, 'complete')->assertJsonValidationErrors('note');
        $this->act($org, $manager, $id, 'complete', 'Funding ended early.')->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.status_note', 'Funding ended early.');
        $this->actingAsFresh($manager)->deleteJson($this->url($org, "/{$id}"))->assertJsonValidationErrors('programme');
        $draft = $this->create($org, $manager);
        $this->actingAsFresh($manager)->deleteJson($this->url($org, "/{$draft}"))->assertNoContent();
        $this->assertNull(MentorshipProgramme::find($draft));

        // An organisation that has not been verified can prepare a draft but not publish it.
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'expired']);
        $another = $this->create($org, $manager);
        $this->act($org, $manager, $another, 'publish')->assertJsonValidationErrors('programme');
    }

    /* Applications (P3 to P5, P7) ------------------------------------------------------------ */

    public function test_application_limits_first_come_places_and_lapses(): void
    {
        [$org, $manager] = $this->organisation();
        [$first] = $this->published($org, $manager, ['admission' => 'first_come', 'places' => 2]);
        [$second] = $this->published($org, $manager);
        [$third] = $this->published($org, $manager);
        [$fourth] = $this->published($org, $manager);
        $mentee = $this->mentee();

        // First come: accepted at once while places remain, and the places left are shown.
        $this->apply($mentee, $first)->assertCreated()->assertJsonPath('data.status', 'accepted');
        $this->actingAsFresh($this->mentee())->getJson("/api/v1/mentorship/programmes/{$first}")->assertJsonPath('data.places_left', 1);
        $this->apply($mentee, $first)->assertJsonValidationErrors('application');
        $this->apply($this->mentee(), $first)->assertCreated();
        $late = $this->mentee();
        $this->apply($late, $first)->assertJsonValidationErrors('application');

        // At most 3 waiting applications (P7).
        $this->apply($mentee, $second)->assertCreated();
        $this->apply($mentee, $third)->assertCreated();
        $this->apply($mentee, $fourth)->assertJsonValidationErrors('application');

        // An accepted place not confirmed within 7 days lapses and is freed.
        $this->travel(7 * 24 * 60 + 1)->minutes();
        app(Programmes::class)->tick();
        $this->assertSame(2, MentorshipProgrammeApplication::where('programme_id', $first)->where('status', 'lapsed')->count());
        $this->apply($late, $first)->assertCreated()->assertJsonPath('data.status', 'accepted');

        // Reviewed: accepting stops at the number of places.
        [$small] = $this->published($org, $manager, ['places' => 1]);
        $a = $this->apply($this->mentee(), $small)->json('data.id');
        $b = $this->apply($this->mentee(), $small)->json('data.id');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$small}/applications/{$a}/accept"))->assertOk();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$small}/applications/{$b}/accept"))->assertJsonValidationErrors('application');
        $this->actingAsFresh($manager)->putJson($this->url($org, "/{$small}"), $this->fields(['places' => 0]))->assertJsonValidationErrors('places');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$small}/applications/{$b}/decline"), ['message' => 'The programme is full.'])->assertOk();
        Notification::assertSentTo(MentorshipProgrammeApplication::find($b)->applicant, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_application_declined');

        // A withdrawn application frees the person's limit; a confirmed one must be left instead.
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/programme-applications/'.MentorshipProgrammeApplication::where('programme_id', $second)->where('applicant_id', $mentee->id)->value('id').'/withdraw')
            ->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $this->apply($mentee, $fourth)->assertCreated();
    }

    public function test_a_shared_profile_is_filtered_recorded_and_shown_to_the_applicant(): void
    {
        [$org, $manager] = $this->organisation();
        [$id] = $this->published($org, $manager);
        $mentee = $this->mentee();
        $this->apply($mentee, $id, ['share_talent_profile' => true])->assertJsonValidationErrors('share_talent_profile');
        TalentProfile::forceCreate(['user_id' => $mentee->id, 'category' => 'graduate', 'availability' => 'immediately', 'province_id' => Province::value('id'),
            'town' => 'Kitwe', 'headline' => 'Civil engineering graduate']);
        $application = $this->apply($mentee, $id, ['share_talent_profile' => true])->assertCreated()->json('data.id');

        $shown = $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}/applications/{$application}"))->assertOk()
            ->assertJsonPath('data.talent_profile.headline', 'Civil engineering graduate');
        $this->assertStringNotContainsString('Kitwe', $shown->getContent());
        $this->assertStringNotContainsString($mentee->email, $shown->getContent());
        $this->actingAsFresh($mentee)->getJson('/api/v1/mentorship/profile-views')->assertJsonPath('data.0.by', 'Kabwe Mentors')
            ->assertJsonPath('data.0.programme_application_id', $application);

        // Once declined, the profile is no longer shown and no opening is recorded.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/applications/{$application}/decline"))->assertOk();
        $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}/applications/{$application}"))->assertOk()->assertJsonPath('data.talent_profile', null);
        $this->assertSame(1, MentorshipProfileView::whereNotNull('programme_application_id')->count());
    }

    /* Matching (P5, P6) ------------------------------------------------------------------------ */

    public function test_matching_checks_capacity_the_programme_limit_blocks_and_offers_lapse(): void
    {
        [$org, $manager] = $this->organisation();
        $mentor = $this->mentor(capacity: 2);
        [$id] = $this->published($org, $manager, ['per_mentor_limit' => 1], $mentor);
        $one = $this->participant($org, $manager, $id);
        $two = $this->participant($org, $manager, $id);
        $this->act($org, $manager, $id, 'start')->assertOk();

        // Only a coordinator matches.
        $pm = $this->colleague($org, [Key::PROGRAMME_MANAGER]);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/managers"), ['member_id' => OrganisationMember::where('user_id', $pm->id)->value('id')])->assertOk();
        $this->actingAsFresh($pm)->postJson($this->url($org, "/{$id}/members/{$one->id}/offer"), ['mentor_id' => $mentor->id])->assertForbidden();

        // An offer that is declined, or not answered in 7 days, comes back to the coordinators.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$one->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$one->id}/decline")->assertOk();
        $this->assertSame('waiting_for_mentor', $one->fresh()->status);
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_participant_waiting');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$one->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();
        $this->travel(7 * 24 * 60 + 1)->minutes();
        app(Programmes::class)->tick();
        $this->assertSame('waiting_for_mentor', $one->fresh()->status);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$one->id}/accept")->assertNotFound();

        // The programme's per-mentor limit (1) leaves no room after the first match, though capacity is 2.
        $this->match($org, $manager, $id, $one, $mentor);
        $this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}/members/{$two->id}"))->assertJsonCount(0, 'data.offerable_mentors');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$two->id}/offer"), ['mentor_id' => $mentor->id])->assertJsonValidationErrors('mentor_id');

        // A full mentor, or one the participant blocked, is never offered.
        $full = $this->mentor(capacity: 1);
        $this->affiliate($org, $full);
        $this->addMentor($org, $manager, $id, $full);
        Mentorship::create(['mentor_id' => $full->id, 'mentee_id' => $this->mentee()->id, 'status' => 'active', 'started_at' => now()]);
        $blocked = $this->mentor();
        $this->affiliate($org, $blocked);
        $this->addMentor($org, $manager, $id, $blocked);
        DB::table('mentorship_blocks')->insert(['id' => (string) Str::uuid(), 'blocker_id' => $two->mentee_id, 'blocked_id' => $blocked->id, 'created_at' => now()]);
        $free = $this->mentor();
        $this->affiliate($org, $free);
        $this->addMentor($org, $manager, $id, $free);
        $this->assertSame([$free->id], array_column($this->actingAsFresh($manager)->getJson($this->url($org, "/{$id}/members/{$two->id}"))->json('data.offerable_mentors'), 'user_id'));
        $this->match($org, $manager, $id, $two, $free);
    }

    /* Endings and hand-over (P8, P9) ------------------------------------------------------------ */

    public function test_hand_over_when_a_mentor_leaves_and_when_mentorships_end(): void
    {
        [$org, $manager] = $this->organisation();
        $mentor = $this->mentor();
        [$id] = $this->published($org, $manager, [], $mentor);
        $member = $this->participant($org, $manager, $id);
        $other = $this->participant($org, $manager, $id);
        $this->act($org, $manager, $id, 'start')->assertOk();
        $mentorship = $this->match($org, $manager, $id, $member, $mentor);

        // The mentor leaves the programme: the mentorship ends and the participant waits for a new mentor.
        $row = MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $mentor->id)->value('id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$row}/leave")->assertOk();
        $this->assertSame(['cancelled', 'mentor_left_programme'], [$mentorship->fresh()->status, $mentorship->fresh()->end_reason]);
        $this->assertSame(['waiting_for_mentor', null], [$member->fresh()->status, $member->fresh()->mentorship_id]);
        Notification::assertSentTo($member->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_mentor_left');
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_participant_waiting');
        // M7.8a (Q14): the managers' Employer list, without email.
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'programme_mentor_left_programme' && $n->workspace === 'employer' && $channels === ['database']);

        // A second mentor is matched; their affiliation ends: the same hand-over.
        $second = $this->mentor();
        $this->affiliate($org, $second);
        $this->addMentor($org, $manager, $id, $second);
        $next = $this->match($org, $manager, $id, $member->fresh(), $second);
        $affiliation = MentorAffiliation::where('organisation_id', $org->id)->where('user_id', $second->id)->value('id');
        $this->actingAsFresh($second)->postJson("/api/v1/mentorship/affiliations/{$affiliation}/leave")->assertOk();
        $this->assertSame('mentor_left_programme', $next->fresh()->end_reason);
        $this->assertSame('left', MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $second->id)->value('status'));
        $this->assertSame('waiting_for_mentor', $member->fresh()->status);

        // A third mentor; the mentee ends the mentorship in the ordinary way: back to waiting (P9).
        $third = $this->mentor();
        $this->affiliate($org, $third);
        $this->addMentor($org, $manager, $id, $third);
        $again = $this->match($org, $manager, $id, $member->fresh(), $third);
        $this->actingAsFresh($member->mentee)->postJson("/api/v1/mentorship/mentorships/{$again->id}/end")->assertOk();
        $this->assertSame('waiting_for_mentor', $member->fresh()->status);

        // Matched again, then the participant leaves the programme.
        $last = $this->match($org, $manager, $id, $member->fresh(), $third);
        $application = $member->application_id;
        $this->actingAsFresh($member->mentee)->postJson("/api/v1/mentorship/programme-applications/{$application}/leave")->assertOk()->assertJsonPath('data.participation.status', 'left');
        $this->assertSame(['cancelled', 'left_programme'], [$last->fresh()->status, $last->fresh()->end_reason]);
        Notification::assertSentTo($third, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_ended');
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'programme_participant_left' && $channels === ['database']);
        $this->apply($member->mentee, $id)->assertJsonValidationErrors('application');

        // A manager removes another participant, with a reason they see.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$other->id}/remove"), ['reason' => 'x'])->assertJsonValidationErrors('reason');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$other->id}/remove"), ['reason' => 'You asked to stop taking part.'])->assertOk();
        Notification::assertSentTo($other->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_removed' && str_contains(implode(' ', $n->lines), 'You asked to stop'));
        $this->actingAsFresh($other->mentee)->getJson('/api/v1/mentorship/programme-applications')->assertJsonPath('data.0.participation.status', 'removed')
            ->assertJsonPath('data.0.participation.removal_reason', 'You asked to stop taking part.');
    }

    public function test_losing_the_mentor_role_hands_participants_back(): void
    {
        [$org, $manager] = $this->organisation();
        $mentor = $this->mentor();
        [$id] = $this->published($org, $manager, [], $mentor);
        $member = $this->participant($org, $manager, $id);
        $this->act($org, $manager, $id, 'start')->assertOk();
        $mentorship = $this->match($org, $manager, $id, $member, $mentor);

        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/users/{$mentor->id}/roles", ['roles' => ['youth']])->assertOk();
        $this->assertSame('mentor_left_programme', $mentorship->fresh()->end_reason);
        $this->assertSame(['left', 'role_removed'], array_values(MentorshipProgrammeMentor::where('user_id', $mentor->id)->first(['status', 'end_reason'])->toArray()));
        $this->assertSame('waiting_for_mentor', $member->fresh()->status);
    }

    public function test_completion_ends_mentorships_participants_and_waiting_applications(): void
    {
        [$org, $manager] = $this->organisation();
        $mentor = $this->mentor();
        [$id] = $this->published($org, $manager, [], $mentor);
        $member = $this->participant($org, $manager, $id);
        $waiting = $this->participant($org, $manager, $id);
        $pending = $this->apply($this->mentee(), $id)->assertCreated()->json('data.id');
        $this->act($org, $manager, $id, 'start')->assertOk();
        $this->act($org, $manager, $id, 'open')->assertJsonValidationErrors('programme');
        $mentorship = $this->match($org, $manager, $id, $member, $mentor);

        // 14 days before the end date, both people are told (P8).
        $this->travelTo(MentorshipProgramme::find($id)->ends_on->copy()->subDays(14)->setTime(12, 0));
        app(Programmes::class)->tick();
        Notification::assertSentTo($member->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_ending');
        Notification::assertSentTo($mentor, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_ending');

        $this->travel(14)->days();
        app(Programmes::class)->tick();
        $this->assertSame(['completed', 'programme_completed'], [$mentorship->fresh()->status, $mentorship->fresh()->end_reason]);
        $this->assertSame(['completed', 'completed'], [$member->fresh()->status, $waiting->fresh()->status]);
        $this->assertSame('cancelled', MentorshipProgrammeApplication::find($pending)->status);
        $this->assertSame('left', MentorshipProgrammeMentor::where('programme_id', $id)->value('status'));
        Notification::assertSentTo($member->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_completed');
        // The end-of-mentorship summary is available as for any completed mentorship.
        $this->actingAsFresh($member->mentee)->getJson("/api/v1/mentorship/mentorships/{$mentorship->id}/summary")->assertOk();
    }

    /* Data download and deletion (§4.4) ------------------------------------------------------- */

    public function test_data_download_and_account_and_organisation_deletion(): void
    {
        // The data download is in the Talent workspace (D-098), so this manager also has the youth role.
        [$org, $manager] = $this->organisation(roles: ['employer', 'youth']);
        $mentor = $this->mentor(roles: ['mentor', 'youth']);
        [$id] = $this->published($org, $manager, [], $mentor);
        $member = $this->participant($org, $manager, $id);
        $waiting = $this->participant($org, $manager, $id);
        $this->act($org, $manager, $id, 'start')->assertOk();
        $mentorship = $this->match($org, $manager, $id, $member, $mentor);

        $this->actingAsFresh($member->mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.programme_applications.0.programme', 'Graduate engineers programme')
            ->assertJsonPath('mentorship.programme_applications.0.participation.0.status', 'matched')
            ->assertJsonPath('mentorship.mentorships.0.programme', 'Graduate engineers programme');
        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.programmes_mentored.0.status', 'active');
        $this->actingAsFresh($manager)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.programmes_created.0.title', 'Graduate engineers programme');

        // The mentor's account goes: the participant waits for a new mentor; offers to them come back.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/{$id}/members/{$waiting->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();
        app(AccountDeletionService::class)->delete($mentor);
        $this->assertSame('account_deleted', $mentorship->fresh()->end_reason);
        $this->assertSame(['waiting_for_mentor', 'waiting_for_mentor'], [$member->fresh()->status, $waiting->fresh()->status]);

        // The participant's account goes: their applications and participation go with it.
        app(AccountDeletionService::class)->delete($waiting->mentee);
        $this->assertNull(MentorshipProgrammeMember::find($waiting->id));
        $this->assertSame(0, MentorshipProgrammeApplication::where('applicant_id', $waiting->mentee_id)->count());

        // The organisation is deleted: open programme mentorships end first (`programme_closed`).
        $second = $this->mentor();
        $this->affiliate($org, $second);
        $this->addMentor($org, $manager, $id, $second);
        $last = $this->match($org, $manager, $id, $member->fresh(), $second);
        app(Organisations::class)->delete($manager, $org);
        $this->assertSame(['cancelled', 'programme_closed', null], [$last->fresh()->status, $last->fresh()->end_reason, $last->fresh()->programme_id]);
        $this->assertSame(0, MentorshipProgramme::count() + MentorshipProgrammeMember::count() + MentorshipProgrammeEvent::count());
        $this->actingAsFresh($member->mentee)->getJson('/api/v1/mentorship/mentorships')->assertOk()->assertJsonPath('data.0.status', 'cancelled');
    }

    /* Database guards -------------------------------------------------------------------------- */

    public function test_database_guards_and_no_location_columns(): void
    {
        [$org, $manager] = $this->organisation();
        [$id] = $this->published($org, $manager);
        $mentee = $this->mentee();
        $application = $this->apply($mentee, $id)->json('data.id');
        $event = MentorshipProgrammeEvent::where('programme_id', $id)->value('id');

        $this->refused(fn () => DB::table('mentorship_programmes')->where('id', $id)->update(['places' => 0]));
        $this->refused(fn () => DB::table('mentorship_programmes')->where('id', $id)->update(['status' => 'suspended']));
        $this->refused(fn () => DB::table('mentorship_programmes')->where('id', $id)->update(['ends_on' => DB::raw('starts_on')]));
        $this->refused(fn () => DB::table('mentorship_programmes')->where('id', $id)->update(['eligibility' => json_encode(array_fill(0, 9, 'x'))]));
        $this->refused(fn () => DB::table('mentorship_programme_applications')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id, 'applicant_id' => $mentee->id,
            'statement' => 'Again', 'eligibility_confirmed' => true, 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]));
        $this->refused(fn () => DB::table('mentorship_programme_applications')->where('id', $application)->update(['eligibility_confirmed' => false]));
        $this->refused(fn () => DB::table('mentorship_programme_applications')->where('id', $application)->update(['status' => 'accepted']));
        $this->refused(fn () => DB::table('mentorship_programme_events')->where('id', $event)->update(['event' => 'changed']));
        $this->refused(fn () => DB::table('mentorship_programme_events')->where('id', $event)->delete());
        $this->refused(fn () => DB::table('mentorship_programme_members')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id, 'application_id' => $application,
            'mentee_id' => $mentee->id, 'status' => 'matched', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]));
        $this->refused(fn () => DB::table('mentorship_profile_views')->insert(['viewer_id' => $manager->id, 'viewed_at' => now()]));
        $this->refused(fn () => DB::table('mentorships')->insert(['id' => (string) Str::uuid(), 'mentor_id' => $manager->id, 'mentee_id' => $mentee->id,
            'status' => 'cancelled', 'started_at' => now(), 'end_reason' => 'programme_paused']));

        foreach (['mentorship_programmes', 'mentorship_programme_managers', 'mentorship_programme_mentors', 'mentorship_programme_applications',
            'mentorship_programme_members', 'mentorship_programme_events', 'mentorship_programme_topics'] as $table) {
            foreach (['address', 'location', 'town', 'province_id', 'phone', 'email', 'date_of_birth', 'nrc', 'gender', 'meeting_link'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
    }
}
