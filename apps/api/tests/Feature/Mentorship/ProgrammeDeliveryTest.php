<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipModule;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorshipModuleItemProgress;
use App\Modules\Mentorship\Models\MentorshipProgramme;
use App\Modules\Mentorship\Models\MentorshipProgrammeApplication;
use App\Modules\Mentorship\Models\MentorshipProgrammeContribution;
use App\Modules\Mentorship\Models\MentorshipProgrammeMember;
use App\Modules\Mentorship\Models\MentorshipProgrammeMentor;
use App\Modules\Mentorship\Models\MentorshipProgrammeResource;
use App\Modules\Mentorship\Models\MentorshipProgrammeSupporter;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorTopic;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Mentorship\Models\OrganisationMentorshipProfile;
use App\Modules\Mentorship\Services\Programmes;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Opportunities\Services\Organisations;
use App\Modules\Talent\Models\Language;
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

/** M7.7b "Running a programme" (M7_7_PLAN §4.3 to §4.7, D-179, P10 to P14). */
class ProgrammeDeliveryTest extends IdentityTestCase
{
    private const NOW = '2027-01-11 06:00:00';

    /** P14: what the dashboard must never read (private records and module answers). Kept here, not in app/, so the H30 scan stays exact. */
    private const NEVER_READ = [
        'mentorship_private_notes', 'mentorship_shared_notes', 'mentorship_shared_note_versions', 'mentorship_reflections',
        'mentorship_session_agenda_items', 'mentorship_session_events', 'mentorship_request_events', 'answer',
    ];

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

    /** @param list<string> $roles */
    private function mentor(array $roles = ['mentor']): User
    {
        $mentor = $this->declared($this->user(...$roles));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    /**
     * A verified organisation in $mode; its owner holds $keys.
     *
     * @param  list<string>  $keys
     * @param  list<string>  $roles
     * @return array{0: Organisation, 1: User}
     */
    private function organisation(array $keys = [Key::PROGRAMME_MANAGER, Key::COORDINATOR], string $mode = 'offers', string $name = 'Kabwe Mentors', array $roles = ['employer']): array
    {
        $owner = $this->user(...$roles);
        $org = Organisation::create(['name' => $name, 'type' => 'ngo', 'contact_email' => Str::slug($name).'@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => $mode]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        $this->grant($member, $keys);
        $profile = OrganisationMentorshipProfile::create(['organisation_id' => $org->id, 'summary' => str_repeat('We mentor young people. ', 3)]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([$this->topic]);
        $profile->languages()->sync([$this->language]);

        return [$org->refresh(), $owner];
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

    private function url(Organisation $org, string $path = ''): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship{$path}";
    }

    /** A programme that has started, with one accepted mentor. @return array{0: string, 1: User} */
    private function running(Organisation $org, User $manager, ?User $mentor = null): array
    {
        $today = CarbonImmutable::now(Programmes::ZONE);
        $id = (string) $this->actingAsFresh($manager)->postJson($this->url($org, '/programmes'), [
            'title' => 'Graduate engineers programme', 'summary' => 'Six months of mentoring for new engineers.',
            'description' => str_repeat('Each participant is matched with an experienced engineer. ', 2), 'objectives' => null,
            'eligibility' => ['A recent engineering graduate'], 'admission' => 'first_come', 'places' => 20, 'per_mentor_limit' => null,
            'applications_open_on' => $today->toDateString(), 'applications_close_on' => $today->addDays(10)->toDateString(),
            'starts_on' => $today->addDays(14)->toDateString(), 'ends_on' => $today->addMonths(6)->toDateString(), 'topics' => [$this->topic],
        ])->assertCreated()->json('data.id');
        $mentor ??= $this->mentor();
        $this->addMentor($org, $manager, $id, $mentor);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/actions/publish"))->assertOk();

        return [$id, $mentor];
    }

    private function addMentor(Organisation $org, User $manager, string $id, User $mentor): void
    {
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/mentors"), ['user_id' => $mentor->id])->assertCreated();
        $row = MentorshipProgrammeMentor::where('programme_id', $id)->where('user_id', $mentor->id)->where('status', 'invited')->firstOrFail();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-invitations/{$row->id}/accept")->assertOk();
    }

    private function start(Organisation $org, User $manager, string $id): void
    {
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/actions/start"))->assertOk()->assertJsonPath('data.status', 'active');
    }

    /** Applies (first come: accepted at once) and confirms. */
    private function participant(string $id, ?User $mentee = null): MentorshipProgrammeMember
    {
        $mentee ??= $this->mentee();
        $application = (string) $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programmes/{$id}/applications", [
            'statement' => 'I graduated last year and want help finding my first job.', 'eligibility_confirmed' => true,
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/programme-applications/{$application}/confirm")->assertOk();

        return MentorshipProgrammeMember::where('application_id', $application)->firstOrFail();
    }

    private function match(Organisation $org, User $coordinator, string $id, MentorshipProgrammeMember $member, User $mentor): Mentorship
    {
        $this->actingAsFresh($coordinator)->postJson($this->url($org, "/programmes/{$id}/members/{$member->id}/offer"), ['mentor_id' => $mentor->id])->assertOk();

        return Mentorship::findOrFail($this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-offers/{$member->id}/accept")->assertCreated()->json('data.mentorship_id'));
    }

    private function module(Organisation $org, string $title = 'Writing a CV', string $status = 'published'): MentorshipModule
    {
        $module = MentorshipModule::create(['owner_organisation_id' => $org->id, 'title' => $title, 'status' => $status, 'revision' => 1,
            'published_at' => $status === 'draft' ? null : now()]);
        MentorshipModuleItem::create(['module_id' => $module->id, 'position' => 1, 'kind' => 'activity', 'title' => 'Draft your CV', 'required' => true]);

        return $module;
    }

    private function link(Organisation $org, string $title = 'Interview guide'): MentorshipMaterial
    {
        $material = MentorshipMaterial::create(['owner_organisation_id' => $org->id, 'kind' => 'link', 'title' => $title, 'usage' => 'own', 'status' => 'active', 'version' => 1]);
        MentorshipMaterialVersion::create(['material_id' => $material->id, 'version' => 1, 'url' => 'https://example.org/guide']);

        return $material;
    }

    private function attach(Organisation $org, User $manager, string $id, string $kind, string $itemId): TestResponse
    {
        return $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/resources"), ['kind' => $kind, 'item_id' => $itemId]);
    }

    /** An accepted agreement with one goal (agreed through the API, as in M7.5a). */
    private function goal(Mentorship $m): MentorshipGoal
    {
        $this->actingAsFresh(User::findOrFail($m->mentor_id))->postJson("/api/v1/mentorship/mentorships/{$m->id}/agreements", [
            'frequency' => 'fortnightly', 'expected_months' => 3, 'communication' => 'Messages in YTP between sessions.',
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => [['title' => 'Find a first engineering job']],
        ])->assertCreated();
        $this->actingAsFresh(User::findOrFail($m->mentee_id))->postJson('/api/v1/mentorship/agreements/'.MentorshipAgreement::where('mentorship_id', $m->id)->value('id').'/accept')->assertOk();

        return MentorshipGoal::where('mentorship_id', $m->id)->firstOrFail();
    }

    /** @param array<string, mixed> $extra */
    private function sessionFields(array $extra = []): array
    {
        return $extra + ['title' => 'Programme welcome session', 'starts_at' => now()->addDays(3)->setTime(14, 0)->toIso8601ZuluString(),
            'duration_minutes' => 60, 'audience' => 'all', 'include_mentors' => true];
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

    /* Resources (P10) ---------------------------------------------------------------------------- */

    public function test_resources_reach_programme_mentorships_and_only_managers_remove_them(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->running($org, $manager);
        $module = $this->module($org);
        $link = $this->link($org);
        $draft = $this->module($org, 'Unfinished', 'draft');

        // Who may attach: managers only; a coordinator who does not manage gets 403, an outsider 404.
        $coordinator = $this->colleague($org, [Key::COORDINATOR]);
        $this->attach($org, $coordinator, $id, 'module', $module->id)->assertForbidden();
        [$other, $otherOwner] = $this->organisation(name: 'Other Org');
        $this->attach($org, $otherOwner, $id, 'module', $module->id)->assertNotFound();
        $this->attach($org, $manager, $id, 'module', $draft->id)->assertJsonValidationErrors('item_id');
        $this->attach($org, $manager, $id, 'module', $this->module($other)->id)->assertJsonValidationErrors('item_id');

        $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/delivery"))->assertOk()
            ->assertJsonPath('data.resource_options.modules.0.id', $module->id)->assertJsonCount(1, 'data.resource_options.modules');
        $this->attach($org, $manager, $id, 'module', $module->id)->assertCreated()->assertJsonPath('data.resources.0.title', 'Writing a CV');
        $this->attach($org, $manager, $id, 'module', $module->id)->assertJsonValidationErrors('item_id');

        // The match brings the attached module; a link attached later reaches the open mentorship too.
        $member = $this->participant($id);
        $this->start($org, $manager, $id);
        $m = $this->match($org, $manager, $id, $member, $mentor);
        $assignment = MentorshipModuleAssignment::where('mentorship_id', $m->id)->sole();
        $this->assertNotNull($assignment->programme_resource_id);
        $this->attach($org, $manager, $id, 'material', $link->id)->assertCreated()->assertJsonCount(2, 'data.resources');
        $share = MentorshipMaterialShare::where('mentorship_id', $m->id)->sole();

        $mentee = User::findOrFail($m->mentee_id);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertOk()
            ->assertJsonPath('data.modules.0.from_programme', true)->assertJsonPath('data.materials.0.from_programme', true)
            ->assertJsonPath('data.programme_transparency', fn ($t) => str_contains($t, 'never see your notes'));
        $view = $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertOk();
        $this->assertSame([], $view->json('data.modules.0.can'));
        $this->assertNotContains('withdraw', $view->json('data.materials.0.can'));

        // The mentor cannot withdraw them; the managers' removal withdraws them for everyone.
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/module-assignments/{$assignment->id}")->assertStatus(422);
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/material-shares/{$share->id}")->assertStatus(422);
        $resource = MentorshipProgrammeResource::where('module_id', $module->id)->sole();
        $this->actingAsFresh($manager)->deleteJson($this->url($org, "/programmes/{$id}/resources/{$resource->id}"))->assertOk()->assertJsonCount(1, 'data.resources');
        $this->assertSame('resource_removed', $assignment->fresh()->withdraw_kind);
        $this->assertNull($share->fresh()->withdrawn_at);
        $this->assertTrue(AuditLog::where('action', 'mentorship.programme.resource_removed')->exists());
    }

    /* Programme sessions (P11) ------------------------------------------------------------------- */

    public function test_programme_sessions_hide_participants_names_and_follow_the_programme(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->running($org, $manager);
        $a = $this->participant($id);
        $b = $this->participant($id);
        $c = $this->participant($id);

        // Only while the programme is active.
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/sessions"), $this->sessionFields())->assertJsonValidationErrors('starts_at');
        $this->start($org, $manager, $id);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/sessions"), $this->sessionFields(['audience' => 'chosen', 'member_ids' => [(string) Str::uuid()]]))
            ->assertJsonValidationErrors('member_ids');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/sessions"), $this->sessionFields(['audience' => 'chosen',
            'member_ids' => array_map(fn () => (string) Str::uuid(), range(1, 50))]))->assertJsonValidationErrors('member_ids');

        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/sessions"), $this->sessionFields(['audience' => 'chosen', 'member_ids' => [$a->id, $b->id]]))
            ->assertCreated()->assertJsonPath('data.sessions.0.invited', 3)->assertJsonPath('data.sessions.0.attending', 0)
            ->assertJsonPath('data.sessions.0.organiser', $manager->full_name);
        $session = MentorshipSession::where('programme_id', $id)->sole();
        $this->assertSame(['programme', null], [$session->kind, $session->mentorship_id]);
        Notification::assertSentTo($a->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_session_programme_invited');
        Notification::assertNotSentTo($c->mentee, OpportunityNotice::class, fn ($n) => $n->kind === 'mentorship_session_programme_invited');

        // A participant sees the organiser and the counts, never other participants' names.
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/sessions/{$session->id}/respond", ['accept' => true])->assertOk();
        $this->actingAsFresh($b->mentee)->postJson("/api/v1/mentorship/sessions/{$session->id}/agenda", ['text' => 'How do I prepare for interviews?'])->assertCreated();
        $seen = $this->actingAsFresh($a->mentee)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertOk()
            ->assertJsonPath('data.names_hidden', true)->assertJsonPath('data.attending', 2)->assertJsonCount(2, 'data.participants')
            ->assertJsonPath('data.agenda.0.author', 'A participant')->assertJsonPath('data.programme.title', 'Graduate engineers programme');
        $this->assertStringNotContainsString($b->mentee->full_name, $seen->getContent());
        $this->assertStringNotContainsString($mentor->full_name, $seen->getContent());
        $this->assertStringContainsString($manager->full_name, $seen->getContent());
        $this->actingAsFresh($c->mentee)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertNotFound();
        // The organiser sees everyone; only the organiser cancels.
        $organiser = $this->actingAsFresh($manager)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertOk()->assertJsonPath('data.names_hidden', false);
        $this->assertStringContainsString($b->mentee->full_name, $organiser->getContent());
        $this->actingAsFresh($a->mentee)->postJson("/api/v1/mentorship/sessions/{$session->id}/cancel")->assertJsonValidationErrors('session');

        // A programme mentor organises one too, from the Mentor workspace.
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/programme-mentoring/{$id}/sessions")->assertOk()->assertJsonCount(3, 'data.session_invitees.participants');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-mentoring/{$id}/sessions", $this->sessionFields(['title' => 'Mentor question time',
            'starts_at' => now()->addDays(4)->setTime(9, 0)->toIso8601ZuluString()]))->assertCreated()->assertJsonCount(2, 'data.sessions');
        $this->actingAsFresh($a->mentee)->getJson("/api/v1/mentorship/programme-mentoring/{$id}/sessions")->assertForbidden();

        // A participant who leaves the programme leaves its sessions; completing the programme cancels them.
        $this->actingAsFresh($b->mentee)->postJson("/api/v1/mentorship/programme-applications/{$b->application_id}/leave")->assertOk();
        $this->actingAsFresh($b->mentee)->getJson("/api/v1/mentorship/sessions/{$session->id}")->assertNotFound();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/actions/complete"), ['note' => 'Funding ended early.'])->assertOk();
        $this->assertSame(['cancelled', 'programme_ended'], [$session->fresh()->status, $session->fresh()->cancel_kind]);
        $this->assertSame(0, MentorshipSession::where('programme_id', $id)->upcoming()->count());
    }

    /* Suggested milestones (P12) ------------------------------------------------------------------ */

    public function test_suggested_milestones_are_adopted_by_the_mentor_and_confirmed_by_the_mentee(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->running($org, $manager);
        $base = $this->url($org, "/programmes/{$id}/milestone-templates");
        $this->actingAsFresh($manager)->postJson($base, ['title' => 'Send five applications', 'done_means' => 'Five sent', 'suggested_week' => 4])->assertCreated();
        $this->actingAsFresh($manager)->postJson($base, ['title' => 'Mock interview', 'suggested_week' => 79])->assertJsonValidationErrors('suggested_week');
        $second = $this->actingAsFresh($manager)->postJson($base, ['title' => 'Mock interview', 'suggested_week' => 8])->assertCreated()->json('data.templates.1.id');
        $third = $this->actingAsFresh($manager)->postJson($base, ['title' => 'Old idea'])->assertCreated()->json('data.templates.2.id');
        $this->actingAsFresh($manager)->postJson("{$base}/{$second}/up")->assertOk()->assertJsonPath('data.templates.0.title', 'Mock interview');
        $this->actingAsFresh($manager)->putJson("{$base}/{$second}", ['title' => 'Two mock interviews', 'suggested_week' => 8])->assertOk()
            ->assertJsonPath('data.templates.0.title', 'Two mock interviews');
        $this->actingAsFresh($manager)->postJson("{$base}/{$third}/archive")->assertOk()->assertJsonCount(2, 'data.templates');
        $this->actingAsFresh($this->colleague($org, [Key::COORDINATOR]))->postJson($base, ['title' => 'Not mine'])->assertForbidden();

        $member = $this->participant($id);
        $this->start($org, $manager, $id);
        $m = $this->match($org, $manager, $id, $member, $mentor);
        $goal = $this->goal($m);
        $suggested = $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertOk()
            ->assertJsonCount(2, 'data.suggested_milestones')->assertJsonPath('data.suggested_milestones.0.adopted', false)->json('data.suggested_milestones');
        $this->actingAsFresh($member->mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertJsonCount(0, 'data.suggested_milestones');

        // Only the mentor adopts; once per template.
        $first = collect($suggested)->firstWhere('title', 'Send five applications')['id'];
        $this->actingAsFresh($member->mentee)->postJson("/api/v1/mentorship/goals/{$goal->id}/milestones/adopt", ['template_id' => $first])->assertForbidden();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/goals/{$goal->id}/milestones/adopt", ['template_id' => $third])->assertJsonValidationErrors('template_id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/goals/{$goal->id}/milestones/adopt", ['template_id' => $first])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/goals/{$goal->id}/milestones/adopt", ['template_id' => $first])->assertJsonValidationErrors('template_id');
        $milestone = MentorshipMilestone::where('template_id', $first)->sole();
        $this->assertSame(['planned', 'Five sent', CarbonImmutable::now(Programmes::ZONE)->startOfDay()->addWeeks(4)->toDateString()],
            [$milestone->status, $milestone->done_means, $milestone->due_on->toDateString()]);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$m->id}")->assertJsonPath('data.suggested_milestones.1.adopted', true)
            ->assertJsonPath('data.goals.0.milestones.0.from_programme', true);

        // H23 still holds: the mentor marks it done, and it is achieved only when the mentee confirms.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/milestones/{$milestone->id}/mark-done")->assertOk();
        $this->assertSame('marked_done', $milestone->fresh()->status);
        $this->actingAsFresh($member->mentee)->postJson("/api/v1/mentorship/milestones/{$milestone->id}/confirm")->assertOk();
        $this->assertSame('achieved', $milestone->fresh()->status);
    }

    /* Supporters (P13) ---------------------------------------------------------------------------- */

    public function test_supporters_accept_offer_links_and_never_see_participants(): void
    {
        [$org, $manager] = $this->organisation([Key::PROGRAMME_MANAGER, Key::COORDINATOR, Key::CONTENT_MANAGER]);
        [$id] = $this->running($org, $manager);
        $member = $this->participant($id);
        [$sponsor, $sponsorAdmin] = $this->organisation([Key::ADMIN], 'supports', 'Copper Foundation');
        $sponsorStaff = $this->colleague($sponsor, [Key::CONTENT_MANAGER]);
        $this->organisation([Key::ADMIN], 'none', 'Not In Mentorship');

        $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/supporter-candidates?q=copper"))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Copper Foundation');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/supporters"), ['organisation_id' => $org->id])->assertJsonValidationErrors('organisation_id');
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/supporters"), ['organisation_id' => $sponsor->id])->assertCreated()
            ->assertJsonPath('data.supporters.0.status', 'invited');
        Notification::assertSentTo($sponsorAdmin, OpportunityNotice::class, fn ($n) => $n->kind === 'programme_supporter_invited');
        $row = MentorshipProgrammeSupporter::sole();

        // The supporter's administrator answers; a content manager cannot.
        $this->actingAsFresh($sponsorStaff)->postJson($this->url($sponsor, "/supported-programmes/{$row->id}/accept"), ['statement' => 'We fund ten places.'])->assertForbidden();
        $this->actingAsFresh($sponsorAdmin)->postJson($this->url($sponsor, "/supported-programmes/{$row->id}/accept"), ['statement' => 'Short'])->assertJsonValidationErrors('statement');
        $seen = $this->actingAsFresh($sponsorAdmin)->postJson($this->url($sponsor, "/supported-programmes/{$row->id}/accept"), ['statement' => 'We fund ten places for graduates.', 'sponsored_places' => 10])
            ->assertOk()->assertJsonPath('data.0.status', 'active')->assertJsonPath('data.0.programme.title', 'Graduate engineers programme');
        $this->assertStringNotContainsString($member->mentee->full_name, $seen->getContent());
        $this->assertStringNotContainsString($manager->full_name, $seen->getContent());
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'programme_supporter_answered' && $n->workspace === 'employer' && $channels === ['database']);
        $this->actingAsFresh($member->mentee)->getJson("/api/v1/mentorship/programmes/{$id}")->assertOk()
            ->assertJsonPath('data.supporters.0.name', 'Copper Foundation')->assertJsonPath('data.supporters.0.sponsored_places', 10);

        // Links only, https only; the programme's content managers review them.
        $contribute = fn (array $extra) => $this->actingAsFresh($sponsorStaff)->postJson($this->url($sponsor, "/supported-programmes/{$row->id}/contributions"), $extra + [
            'title' => 'Interview practice videos', 'description' => 'Short videos.', 'url' => 'https://example.org/videos', 'usage' => 'permission',
        ]);
        $contribute(['url' => 'http://example.org/videos'])->assertJsonValidationErrors('url');
        $contribute(['usage' => 'open_licence'])->assertJsonValidationErrors('licence');
        $contribute([])->assertCreated()->assertJsonPath('data.0.contributions.0.status', 'submitted');
        Notification::assertSentTo($manager, OpportunityNotice::class, fn ($n, array $channels) => $n->kind === 'programme_contribution_offered' && $channels === ['database']);
        $contribute(['title' => 'A second link'])->assertCreated();
        $this->actingAsFresh($this->colleague($org, [Key::COORDINATOR]))->getJson($this->url($org, '/programme-contributions'))->assertForbidden();
        $list = $this->actingAsFresh($manager)->getJson($this->url($org, '/programme-contributions'))->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.supporter', 'Copper Foundation');
        $accepted = collect($list->json('data'))->firstWhere('title', 'Interview practice videos')['id'];
        $declined = collect($list->json('data'))->firstWhere('title', 'A second link')['id'];
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programme-contributions/{$accepted}/accept"))->assertOk();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programme-contributions/{$declined}/decline"), ['message' => 'We already have this.'])->assertOk();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programme-contributions/{$accepted}/decline"))->assertJsonValidationErrors('contribution');
        $material = MentorshipMaterial::findOrFail(MentorshipProgrammeContribution::findOrFail($accepted)->material_id);
        $this->assertSame([$org->id, $sponsor->id, 'link', 'permission'], [$material->owner_organisation_id, $material->contributed_by_organisation_id, $material->kind, $material->usage]);
        $this->assertSame('https://example.org/videos', MentorshipMaterialVersion::where('material_id', $material->id)->value('url'));
        $this->actingAsFresh($sponsorStaff)->getJson($this->url($sponsor, '/supported-programmes'))->assertOk()
            ->assertJsonPath('data.0.contributions.0.status', 'declined')->assertJsonPath('data.0.contributions.0.review_message', 'We already have this.');

        // Either side ends it; the programme page no longer shows the supporter.
        $this->actingAsFresh($sponsorAdmin)->postJson($this->url($sponsor, "/supported-programmes/{$row->id}/end"))->assertOk()->assertJsonPath('data.0.status', 'ended');
        $this->actingAsFresh($member->mentee)->getJson("/api/v1/mentorship/programmes/{$id}")->assertJsonCount(0, 'data.supporters');
        $contribute([])->assertNotFound();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/supporters"), ['organisation_id' => $sponsor->id])->assertCreated();
        $again = MentorshipProgrammeSupporter::where('status', 'invited')->sole();
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/supporters/{$again->id}/end"))->assertOk();
        $this->assertSame(['ended', 'programme'], [$again->fresh()->status, $again->fresh()->ended_side]);
    }

    /* The dashboard (P14) ---------------------------------------------------------------------- */

    public function test_the_dashboard_shows_states_and_counts_with_no_private_content(): void
    {
        [$org, $manager] = $this->organisation();
        [$id, $mentor] = $this->running($org, $manager);
        $module = $this->module($org);
        $this->attach($org, $manager, $id, 'module', $module->id)->assertCreated();
        $member = $this->participant($id);
        $this->participant($id);
        $this->start($org, $manager, $id);
        $m = $this->match($org, $manager, $id, $member, $mentor);
        $mentee = $member->mentee;

        // Work the dashboard must count, and private content it must never read.
        $goal = $this->goal($m);
        $stone = MentorshipMilestone::create(['mentorship_id' => $m->id, 'goal_id' => $goal->id, 'title' => 'Send five applications', 'status' => 'planned', 'created_by' => $mentor->id]);
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/milestones/{$stone->id}/mark-done", ['comment' => 'Done'])->assertOk();
        MentorshipMilestone::create(['mentorship_id' => $m->id, 'goal_id' => $goal->id, 'title' => 'Late one', 'status' => 'planned', 'created_by' => $mentor->id, 'due_on' => now()->subDays(3)]);
        $held = MentorshipSession::create(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $mentor->id, 'title' => 'First', 'starts_at' => now()->subDays(2),
            'duration_minutes' => 60, 'ends_at' => now()->subDays(2)->addHour(), 'status' => 'completed', 'booked' => false, 'proposed_by' => $mentor->id]);
        $assignment = MentorshipModuleAssignment::where('mentorship_id', $m->id)->sole();
        MentorshipModuleItemProgress::create(['assignment_id' => $assignment->id, 'item_id' => MentorshipModuleItem::where('module_id', $module->id)->value('id'), 'mentee_id' => $mentee->id])
            ->forceFill(['done_at' => now(), 'answer' => 'SECRET ANSWER'])->save();
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$m->id}/reflections", ['body' => 'SECRET REFLECTION about my week', 'shared' => false]);
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/private-notes', ['mentorship_id' => $m->id, 'body' => 'SECRET NOTE about the mentee']);

        $queries = [];
        DB::listen(function ($q) use (&$queries) {
            $queries[] = mb_strtolower($q->sql);
        });
        $page = $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/dashboard"))->assertOk()
            ->assertJsonPath('data.mentorships_active', 1)->assertJsonPath('data.waiting_for_mentor', 1)->assertJsonPath('data.participants', 2)
            ->assertJsonPath('data.mentorships.0.mentor', $mentor->full_name)->assertJsonPath('data.mentorships.0.mentee', $mentee->full_name)
            ->assertJsonPath('data.mentorships.0.sessions_held', 1)->assertJsonPath('data.mentorships.0.milestones_achieved', 1)
            ->assertJsonPath('data.mentorships.0.milestones_overdue', 1)->assertJsonPath('data.mentorships.0.modules_completed', 1)
            ->assertJsonPath('data.mentorships.0.quiet', false);
        $reporter = $this->colleague($org, [Key::REPORTING]);
        $totals = $this->actingAsFresh($reporter)->getJson($this->url($org, '/programme-dashboard'))->assertOk()
            ->assertJsonPath('data.totals.programmes', 1)->assertJsonPath('data.totals.sessions_held', 1)->assertJsonPath('data.managed', []);
        foreach ([$page->getContent(), $totals->getContent()] as $content) {
            $this->assertStringNotContainsString('SECRET', $content);
        }
        $this->assertStringNotContainsString($mentee->full_name, $totals->getContent());
        $this->assertStringNotContainsString($mentor->full_name, $totals->getContent());
        foreach ($queries as $sql) {
            foreach (self::NEVER_READ as $forbidden) {
                $this->assertStringNotContainsString($forbidden, $sql, $sql);
            }
            $this->assertFalse(str_contains($sql, 'mentorship_module_item_progress') && str_contains($sql, 'select *'), $sql);
        }
        $this->assertNotEmpty($queries);

        // Reporting officers see totals only: the programme's own dashboard is closed to them; managers see theirs.
        $this->actingAsFresh($reporter)->getJson($this->url($org, "/programmes/{$id}/dashboard"))->assertNotFound();
        $this->actingAsFresh($this->colleague($org, [Key::CONTENT_MANAGER]))->getJson($this->url($org, '/programme-dashboard'))->assertForbidden();
        $this->actingAsFresh($manager)->getJson($this->url($org, '/programme-dashboard'))->assertOk()
            ->assertJsonPath('data.managed.0.mentorships_active', 1)->assertJsonPath('data.totals', null);
        $this->assertSame(3, AuditLog::where('action', 'mentorship.programme.dashboard_viewed')->count());

        // Quiet after 21 days without activity.
        $this->travel(22)->days();
        $this->actingAsFresh($manager)->getJson($this->url($org, "/programmes/{$id}/dashboard"))->assertJsonPath('data.mentorships.0.quiet', true)
            ->assertJsonPath('data.mentorships_quiet', 1);
        $this->assertNotNull($held->id);
    }

    /* Data download, deletion and guards -------------------------------------------------------- */

    public function test_data_download_deletion_and_database_guards(): void
    {
        [$org, $manager] = $this->organisation([Key::PROGRAMME_MANAGER, Key::COORDINATOR, Key::CONTENT_MANAGER], roles: ['employer', 'youth']);
        $mentor = $this->mentor(['mentor', 'youth']);
        [$id] = $this->running($org, $manager, $mentor);
        $this->actingAsFresh($manager)->postJson($this->url($org, "/programmes/{$id}/milestone-templates"), ['title' => 'Send five applications'])->assertCreated();
        $module = $this->module($org);
        $this->attach($org, $manager, $id, 'module', $module->id)->assertCreated();
        $this->attach($org, $manager, $id, 'material', $this->link($org)->id)->assertCreated();
        $member = $this->participant($id);
        $this->start($org, $manager, $id);
        $m = $this->match($org, $manager, $id, $member, $mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/programme-mentoring/{$id}/sessions", $this->sessionFields())->assertCreated();
        $mentorSession = MentorshipSession::where('organiser_id', $mentor->id)->sole();

        $this->actingAsFresh($member->mentee)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.programme_sessions.0.title', 'Programme welcome session')->assertJsonPath('mentorship.programme_sessions.0.your_response', 'invited');
        $this->actingAsFresh($manager)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.programme_milestone_templates.0.title', 'Send five applications');

        // An organiser's account goes: their upcoming programme sessions are cancelled for the invitees.
        app(AccountDeletionService::class)->delete($mentor);
        $this->assertSame(['cancelled', 'cancelled'], [$mentorSession->fresh()->status, $mentorSession->fresh()->cancel_kind]);

        // The organisation is deleted with resources attached: links are cleared before the cascades.
        $second = $this->mentor();
        $this->addMentor($org, $manager, $id, $second);
        $last = $this->match($org, $manager, $id, $member->fresh(), $second);
        $this->assertSame(2, MentorshipModuleAssignment::where('mentorship_id', $last->id)->count() + MentorshipMaterialShare::where('mentorship_id', $last->id)->count());
        app(Organisations::class)->delete($manager, $org);
        $this->assertSame(['cancelled', 'programme_closed'], [$last->fresh()->status, $last->fresh()->end_reason]);
        $this->assertSame(0, MentorshipProgramme::count() + MentorshipProgrammeResource::count() + MentorshipSession::where('kind', 'programme')->count());
        $this->assertNotNull($m->fresh());

        // Database guards.
        [$org2, $manager2] = $this->organisation(name: 'Guards Org');
        [$id2] = $this->running($org2, $manager2);
        $mod = $this->module($org2);
        $mat = $this->link($org2);
        $this->refused(fn () => DB::table('mentorship_programme_resources')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id2, 'module_id' => $mod->id,
            'material_id' => $mat->id, 'added_at' => now()]));
        $this->refused(fn () => DB::table('mentorship_programme_resources')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id2, 'added_at' => now()]));
        $session = fn (array $extra) => DB::table('mentorship_sessions')->insert($extra + ['id' => (string) Str::uuid(), 'title' => 'X', 'starts_at' => now()->addDays(2),
            'duration_minutes' => 60, 'ends_at' => now()->addDays(2)->addHour(), 'status' => 'scheduled']);
        $this->refused(fn () => $session(['kind' => 'programme']));
        $this->refused(fn () => $session(['kind' => 'group', 'programme_id' => $id2]));
        $this->refused(fn () => DB::table('mentorship_programme_milestone_templates')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id2, 'title' => 'Week zero', 'suggested_week' => 0]));
        [$sponsor] = $this->organisation([Key::ADMIN], 'supports', 'Guard Sponsor');
        $supporter = ['programme_id' => $id2, 'organisation_id' => $sponsor->id, 'status' => 'invited', 'invited_at' => now()];
        DB::table('mentorship_programme_supporters')->insert($supporter + ['id' => (string) Str::uuid()]);
        $this->refused(fn () => DB::table('mentorship_programme_supporters')->insert($supporter + ['id' => (string) Str::uuid()]));
        $this->refused(fn () => DB::table('mentorship_programme_supporters')->where('programme_id', $id2)->update(['status' => 'active']));
        $this->refused(fn () => DB::table('mentorship_programme_contributions')->insert(['id' => (string) Str::uuid(), 'programme_id' => $id2, 'organisation_id' => $sponsor->id,
            'title' => 'Link', 'url' => 'http://example.org', 'usage' => 'own', 'status' => 'submitted']));

        foreach (['mentorship_programme_resources', 'mentorship_programme_milestone_templates', 'mentorship_programme_supporters', 'mentorship_programme_contributions'] as $table) {
            foreach (['address', 'location', 'town', 'province_id', 'phone', 'email', 'date_of_birth', 'nrc', 'gender', 'meeting_link'] as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "{$table}.{$column}");
            }
        }
        $this->assertSame(0, MentorshipProgrammeApplication::where('applicant_id', $mentor->id)->count());
    }
}
