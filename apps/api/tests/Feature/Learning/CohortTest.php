<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCohort as Cohort;
use App\Modules\Learning\Models\LearningCohortEvent;
use App\Modules\Learning\Models\LearningCohortInvitation as Invitation;
use App\Modules\Learning\Models\LearningCohortMember as Member;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Services\Cohorts;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Learning\Services\SmallCounts;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * M8.9 cohorts and sponsored learning (M8_9_PLAN §4.5, D-258, S1 to S16): who runs cohorts, invitations that give
 * nothing away, joining within places, sponsored cohorts, counts-only reports with small numbers suppressed, and the
 * database guards.
 */
class CohortTest extends IdentityTestCase
{
    private const API = '/api/v1/learning/authoring';

    private const CHECKLIST = ['accurate' => true, 'safe' => true, 'no_collection' => true, 'fits' => true, 'summaries' => true, 'rights' => true];

    private User $owner;

    private User $manager;

    private User $reporter;

    private User $instructor;

    private User $reviewer;

    private Organisation $org;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->owner = $this->user('employer');
        $this->manager = $this->user('employer');
        $this->reporter = $this->user('employer');
        $this->instructor = $this->user('employer');
        $this->reviewer = $this->user('learning_reviewer');
        $this->org = $this->organisation('Kitwe Skills Trust');
        foreach ([[$this->owner, 'owner', null], [$this->manager, 'recruiter', LearningKeys::MANAGER], [$this->reporter, 'recruiter', LearningKeys::REPORTING],
            [$this->instructor, 'recruiter', LearningKeys::INSTRUCTOR]] as [$user, $role, $key]) {
            $member = OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
            if ($key !== null) {
                Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $this->owner->id, 'granted_at' => now()]);
            }
        }
        LearningProvider::create(['organisation_id' => $this->org->id, 'public_name' => 'Kitwe Skills Academy', 'status' => 'approved']);
        $this->base = "/api/v1/employer/organisations/{$this->org->id}/learning";
    }

    private function organisation(string $name): Organisation
    {
        $org = Organisation::create(['name' => $name, 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);

        return $org;
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** A published course of the organisation, with one required text item. */
    private function course(string $title, string $access = 'open'): string
    {
        $m = $this->manager;
        $provider = LearningProvider::where('organisation_id', $this->org->id)->value('id');
        $course = $this->actingAsFresh($m)->postJson(self::API.'/courses', ['provider_id' => $provider, 'title' => $title])->assertCreated()->json('data.id');
        $this->actingAsFresh($m)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'summary' => 'Keep simple books for a market stall.', 'objectives' => ['Record sales'], 'access' => $access,
            'category_id' => LearningCategory::where('active', true)->value('id'), 'level' => 'beginner', 'estimated_hours' => 2,
        ])->assertOk();
        $module = $this->actingAsFresh($m)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($m)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');
        $this->actingAsFresh($m)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'text', 'title' => 'Welcome', 'body' => 'Books show where money goes.', 'required' => true])->assertCreated();
        $revision = $this->actingAsFresh($m)->getJson($this->c($course))->json('data.version.revision');
        $this->actingAsFresh($m)->putJson($this->c($course, '/rights'), ['revision' => $revision, 'confirmed' => true])->assertOk();
        $revision = $this->actingAsFresh($m)->getJson($this->c($course))->json('data.version.revision');
        $version = $this->actingAsFresh($m)->postJson($this->c($course, '/submit'), ['revision' => $revision])->assertOk()->json('data.version.id');
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/claim")->assertOk();
        $this->actingAsFresh($this->reviewer)->postJson("/api/v1/admin/learning/reviews/{$version}/approve", ['checklist' => self::CHECKLIST])->assertOk();

        return $course;
    }

    /** @param list<string> $courses */
    private function cohort(array $courses, array $extra = [], bool $open = true): string
    {
        $id = $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts", $extra + [
            'name' => 'Ndola market traders 2027', 'places' => 3, 'starts_on' => now()->toDateString(), 'course_ids' => $courses,
        ])->assertCreated()->json('data.id');
        if ($open) {
            $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/open")->assertOk();
        }

        return $id;
    }

    private function invite(string $cohort, array $emails): TestResponse
    {
        $this->resetRateLimits();

        return $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$cohort}/invitations", ['emails' => $emails]);
    }

    private function invitationFor(User $user): string
    {
        return $this->actingAsFresh($user)->getJson('/api/v1/learning/invitations')->assertOk()->json('data.0.id');
    }

    /** An approved partner agreement covering these organisations, made by two finance officers (M5a). */
    private function agreement(array $organisations, string $reference = 'IAZ-2027-01'): string
    {
        [$officer, $second] = [$this->user('finance_officer'), $this->user('finance_officer')];
        $id = $this->actingAsFresh($officer)->postJson('/api/v1/admin/entitlements/agreements', [
            'reference' => $reference, 'partner_name' => 'Copperbelt Youth Fund', 'starts_on' => now('Africa/Lusaka')->toDateString(),
            'ends_on' => now('Africa/Lusaka')->addDays(180)->toDateString(), 'max_organisations' => 3, 'contact_name' => 'Programme lead',
            'contact_email' => 'programme@example.org', 'notes' => 'Sponsored learning for market traders.', 'terms' => [['feature' => 'employer.invitations', 'value' => 60]],
        ])->assertCreated()->json('data.id');
        $this->actingAsFresh($second)->postJson("/api/v1/admin/entitlements/agreements/{$id}/approve", ['note' => 'Signed copy checked.'])->assertOk();
        if ($organisations !== []) {
            $this->actingAsFresh($officer)->postJson("/api/v1/admin/entitlements/agreements/{$id}/organisations", ['organisation_ids' => $organisations, 'reason' => 'Member of the 2027 traders drive.'])->assertCreated();
        }

        return $id;
    }

    private function assertDatabaseRefuses(callable $statement): void
    {
        DB::beginTransaction();
        try {
            $statement();
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
            $this->fail('The database accepted a change it must refuse.');
        } catch (QueryException $e) {
            $this->assertContains($e->getCode(), ['23514', '23505', '23503', 'P0001'], $e->getMessage());
        } finally {
            DB::rollBack();
        }
    }

    public function test_only_learning_managers_run_cohorts_through_their_states(): void
    {
        $course = $this->course('Bookkeeping basics');
        foreach ([$this->owner, $this->reporter, $this->instructor] as $notManager) {
            $this->actingAsFresh($notManager)->getJson("{$this->base}/cohorts")->assertForbidden();
            $this->actingAsFresh($notManager)->postJson("{$this->base}/cohorts", ['name' => 'Mine', 'places' => 5, 'starts_on' => now()->toDateString(), 'course_ids' => [$course]])->assertForbidden();
        }
        $this->actingAsFresh($this->user('employer'))->getJson("{$this->base}/cohorts")->assertNotFound();
        $this->actingAsFresh($this->user('youth'))->getJson("{$this->base}/cohorts")->assertForbidden(); // no Employer workspace

        // S2: own published courses only, 1 to 10; a trainer's course is refused.
        $trainer = $this->user('training_partner');
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $theirs = $this->actingAsFresh($trainer)->postJson(self::API.'/courses', ['provider_id' => LearningProvider::where('user_id', $trainer->id)->value('id'), 'title' => 'Not ours at all'])->json('data.id');
        $post = fn (array $d) => $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts", $d + ['name' => 'Ndola traders', 'places' => 5, 'starts_on' => now()->toDateString()]);
        $post(['course_ids' => [$theirs]])->assertJsonValidationErrors('course_ids');
        $post(['course_ids' => []])->assertJsonValidationErrors('course_ids');
        $post(['course_ids' => [$course], 'places' => 0])->assertJsonValidationErrors('places');
        $post(['course_ids' => [$course], 'ends_on' => now()->subDay()->toDateString()])->assertJsonValidationErrors('ends_on');

        $index = $this->actingAsFresh($this->manager)->getJson("{$this->base}/cohorts")->assertOk();
        $this->assertSame([['id' => $course, 'title' => 'Bookkeeping basics', 'access' => 'open']], $index->json('courses'));
        $this->assertSame([], $index->json('agreements'));

        $id = $this->cohort([$course], open: false);
        $cohort = $this->actingAsFresh($this->manager)->getJson("{$this->base}/cohorts/{$id}")->assertOk();
        $cohort->assertJsonPath('data.status', 'draft')->assertJsonPath('data.courses', [['id' => $course]])->assertJsonPath('data.link.enabled', false);
        // S4: no invitations while draft.
        $this->invite($id, ['someone@example.org'])->assertStatus(409);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/open")->assertOk()->assertJsonPath('data.status', 'open');
        // S2: dates are fixed once open; name and places still change.
        $this->actingAsFresh($this->manager)->patchJson("{$this->base}/cohorts/{$id}", ['ends_on' => now()->addMonth()->toDateString()])->assertStatus(409);
        $this->actingAsFresh($this->manager)->patchJson("{$this->base}/cohorts/{$id}", ['name' => 'Ndola traders, first group', 'places' => 4])->assertOk()
            ->assertJsonPath('data.name', 'Ndola traders, first group')->assertJsonPath('data.places', 4);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/archive")->assertStatus(409);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->actingAsFresh($this->manager)->patchJson("{$this->base}/cohorts/{$id}", ['name' => 'Too late'])->assertStatus(409);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->assertEqualsCanonicalizing(['created', 'opened', 'edited', 'closed', 'archived'], LearningCohortEvent::where('cohort_id', $id)->pluck('event')->all());
        $this->assertSame(2, DB::table('audit_logs')->whereIn('action', ['learning.cohort.created', 'learning.cohort.closed'])->count());

        // S15: suspending the provider closes its open cohorts and stops their link.
        $open = $this->cohort([$course]);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$open}/link", ['action' => 'on'])->assertOk();
        $staff = $this->user('iaz_admin');
        $this->actingAsFresh($staff)->postJson('/api/v1/admin/learning/providers/'.LearningProvider::where('organisation_id', $this->org->id)->value('id').'/suspend', ['reason' => 'Checking a complaint about the courses.'])->assertOk();
        $this->assertSame(['closed', false], [Cohort::find($open)->status, Cohort::find($open)->link_enabled]);
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts", ['name' => 'Another group', 'places' => 5, 'starts_on' => now()->toDateString(), 'course_ids' => [$course]])->assertStatus(409);
    }

    public function test_invitations_give_nothing_away_and_reach_the_right_person(): void
    {
        $course = $this->course('Bookkeeping basics');
        $id = $this->cohort([$course]);
        $learner = $this->user('youth');
        $other = $this->user('youth');

        // S4: the same answer whether or not an account exists; addresses are kept lower-case.
        $this->invite($id, [strtoupper($learner->email), 'nobody.yet@example.org'])->assertOk()->assertJsonPath('data.sent', 2);
        $this->invite($id, ['nobody.yet@example.org'])->assertOk()->assertJsonPath('data.sent', 0); // already open
        $this->invite($id, ['not-an-email'])->assertJsonValidationErrors('emails.0');
        $this->invite($id, array_map(fn ($i) => "p{$i}@example.org", range(1, 101)))->assertJsonValidationErrors('emails');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'learning.cohort.invited')->count());

        // S11: only the existing account hears about it, in the app and by email.
        Notification::assertSentTo($learner, OpportunityNotice::class, fn (OpportunityNotice $n) => $n->kind === 'learning_cohort_invited');
        Notification::assertNotSentTo($other, OpportunityNotice::class);

        $seen = $this->actingAsFresh($learner)->getJson('/api/v1/learning/invitations')->assertOk();
        $seen->assertJsonPath('data.0.cohort.name', 'Ndola market traders 2027')->assertJsonPath('data.0.cohort.organisation', 'Kitwe Skills Trust')
            ->assertJsonPath('data.0.cohort.courses.0.title', 'Bookkeeping basics')
            ->assertJsonPath('data.0.cohort.shared', ['Kitwe Skills Trust will see your first name and your progress in these courses.']);
        $this->actingAsFresh($other)->getJson('/api/v1/learning/invitations')->assertOk()->assertJsonPath('data', []);
        $invitation = $seen->json('data.0.id');
        $this->actingAsFresh($other)->postJson("/api/v1/learning/invitations/{$invitation}/accept")->assertNotFound();

        // S4: someone who registers later with the invited address finds their invitation.
        $later = User::factory()->withRoles('youth')->create(['email' => 'Nobody.Yet@example.org']);
        $laterInvitation = $this->invitationFor($later);

        // S10: declining is never explained; the organisation sees "not joined".
        $this->actingAsFresh($later)->postJson("/api/v1/learning/invitations/{$laterInvitation}/decline")->assertOk();
        $list = collect($this->actingAsFresh($this->manager)->getJson("{$this->base}/cohorts/{$id}")->json('data.invitations'))->pluck('status', 'email');
        $this->assertSame(['sent', 'not_joined'], [$list[mb_strtolower($learner->email)], $list['nobody.yet@example.org']]);
        $this->actingAsFresh($later)->postJson("/api/v1/learning/invitations/{$laterInvitation}/accept")->assertStatus(409);
        $this->actingAsFresh($later)->getJson('/api/v1/learning/invitations')->assertJsonPath('data', []);
        $this->assertSame(Invitation::DECLINED, Invitation::find($laterInvitation)->status);

        // A cancelled invitation can't be accepted.
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/invitations/{$invitation}/cancel")->assertOk();
        $this->actingAsFresh($learner)->postJson("/api/v1/learning/invitations/{$invitation}/accept")->assertStatus(409);

        // Expiry: past 30 days it ends; the daily sweep later clears the email (S14).
        $this->invite($id, ['late@example.org'])->assertOk();
        $this->travel(31)->days();
        app(Cohorts::class)->sweepInvitations();
        $this->assertSame(Invitation::EXPIRED, Invitation::where('email', 'late@example.org')->value('status'));
        $this->assertSame(0, Invitation::where('cohort_id', $id)->where('status', Invitation::SENT)->count());
        $this->travel(91)->days();
        app(Cohorts::class)->sweepInvitations();
        $this->assertSame(0, Invitation::where('cohort_id', $id)->whereNotNull('email')->count());
        $this->assertSame(3, Invitation::where('cohort_id', $id)->count()); // cancelled, declined, expired
    }

    public function test_joining_enrols_the_cohorts_courses_within_its_places(): void
    {
        $open = $this->course('Bookkeeping basics');
        $only = $this->course('Pricing for traders', 'cohort');
        $id = $this->cohort([$open, $only], ['ends_on' => now()->addMonths(2)->toDateString(), 'places' => 2]);
        [$a, $b, $c] = [$this->user('youth'), $this->user('youth'), $this->user('youth')];

        // S3: a cohort-only course takes no open enrolment and says so in the catalogue.
        $slug = LearningCourse::findOrFail($only)->slug;
        $this->actingAsFresh($a)->postJson("/api/v1/learning/courses/{$slug}/enrol")->assertStatus(409)
            ->assertJsonPath('message', "This course takes learners only through an organisation's cohort.");
        $this->getJson("/api/v1/public/learning/courses/{$slug}")->assertOk()->assertJsonPath('data.access', 'cohort');

        // S6: an earlier open enrolment is kept and linked; the rest are made by the cohort, with its end date.
        $openSlug = LearningCourse::findOrFail($open)->slug;
        $earlier = $this->actingAsFresh($a)->postJson("/api/v1/learning/courses/{$openSlug}/enrol")->assertCreated()->json('data.id');
        $this->invite($id, [$a->email, $b->email, $c->email])->assertOk();
        $this->actingAsFresh($a)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($a).'/accept')->assertOk()
            ->assertJsonPath('data.cohort.name', 'Ndola market traders 2027');
        $mine = Enrolment::where('user_id', $a->id)->get()->keyBy('course_id');
        $this->assertSame([$earlier, 'open', null], [$mine[$open]->id, $mine[$open]->source, $mine[$open]->access_ends_at]);
        $this->assertSame(['cohort', null], [$mine[$only]->source, $mine[$only]->partner_agreement_id]);
        $this->assertNotNull($mine[$only]->access_ends_at);
        $this->actingAsFresh($a)->getJson('/api/v1/learning/cohorts')->assertOk()->assertJsonCount(1, 'data');

        // Places: two join, the third is told it is full.
        $this->actingAsFresh($b)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($b).'/accept')->assertOk();
        $this->actingAsFresh($c)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($c).'/accept')->assertStatus(409)->assertJsonPath('message', 'This cohort is full.');
        $this->actingAsFresh($this->manager)->patchJson("{$this->base}/cohorts/{$id}", ['places' => 1])->assertJsonValidationErrors('places');

        // R14: the organisation sees first names and progress only.
        $members = $this->actingAsFresh($this->manager)->getJson("{$this->base}/cohorts/{$id}")->assertOk()->json('data.members');
        $this->assertSame([$a->first_name, $b->first_name], array_column($members, 'first_name'));
        $this->assertSame(['first_name', 'joined_on', 'left', 'courses'], array_keys($members[0]));
        $this->assertStringNotContainsString($a->email, json_encode($members));

        // S7: leaving withdraws what the cohort made and keeps the earlier enrolment; a place frees up.
        $this->actingAsFresh($a)->postJson("/api/v1/learning/cohorts/{$id}/leave")->assertOk();
        $this->assertSame(['active', 'withdrawn'], [Enrolment::find($earlier)->status, Enrolment::where('user_id', $a->id)->where('course_id', $only)->value('status')]);
        $this->actingAsFresh($a)->postJson("/api/v1/learning/cohorts/{$id}/leave")->assertNotFound();

        // S5: the cohort link, off by default; on, it shows the cohort and lets a signed-in person join.
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/link", ['action' => 'on'])->assertOk();
        $code = Cohort::findOrFail($id)->link_code;
        $this->assertMatchesRegularExpression('/^[2-9A-HJ-NP-Za-km-z]{24}$/', $code);
        $this->actingAsFresh($c)->getJson("/api/v1/learning/cohorts/join/{$code}")->assertOk()->assertJsonPath('data.joined', false)
            ->assertJsonPath('data.cohort.organisation', 'Kitwe Skills Trust');
        $this->actingAsFresh($c)->postJson("/api/v1/learning/cohorts/join/{$code}")->assertOk();
        $this->assertSame('link', Member::where('user_id', $c->id)->value('through'));
        $this->assertSame(Invitation::JOINED, Invitation::where('email', mb_strtolower($c->email))->value('status')); // the open invitation is used up
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts/{$id}/link", ['action' => 'replace'])->assertOk();
        $this->actingAsFresh($a)->getJson("/api/v1/learning/cohorts/join/{$code}")->assertNotFound();
        $this->actingAsFresh($a)->getJson('/api/v1/learning/cohorts/join/short')->assertNotFound();
    }

    public function test_sponsored_cohorts_and_counts_only_reports(): void
    {
        $course = $this->course('Bookkeeping basics');
        $other = $this->organisation('Lusaka Youth Hub');
        $covering = $this->agreement([$this->org->id]);
        $elsewhere = $this->agreement([$other->id], 'IAZ-2027-02');

        // S8: the organisation sees agreements covering it, by partner name only.
        $options = $this->actingAsFresh($this->manager)->getJson("{$this->base}/cohorts")->json('agreements');
        $this->assertSame([$covering], array_column($options, 'id'));
        $this->assertSame(['id', 'partner_name', 'ends_at'], array_keys($options[0]));
        $this->actingAsFresh($this->manager)->postJson("{$this->base}/cohorts", ['name' => 'Sponsored group', 'places' => 20, 'starts_on' => now()->toDateString(),
            'course_ids' => [$course], 'agreement_id' => $elsewhere])->assertJsonValidationErrors('agreement_id');
        $id = $this->cohort([$course], ['agreement_id' => $covering, 'places' => 20]);
        $this->actingAsFresh($this->manager)->patchJson("{$this->base}/cohorts/{$id}", ['agreement_id' => null])->assertStatus(409); // fixed once open

        $learners = collect(range(1, 6))->map(fn () => $this->user('youth'));
        $this->invite($id, [...$learners->pluck('email')->all(), 'x@example.org'])->assertOk();
        $seen = $this->actingAsFresh($learners[0])->getJson('/api/v1/learning/invitations')->json('data.0.cohort');
        $this->assertSame('Copperbelt Youth Fund', $seen['sponsor']);
        $this->assertContains('This cohort is supported by Copperbelt Youth Fund. They see only totals, never your name.', $seen['shared']);
        foreach ($learners as $learner) {
            $this->actingAsFresh($learner)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($learner).'/accept')->assertOk();
        }
        $enrolment = Enrolment::where('user_id', $learners[0]->id)->firstOrFail();
        $this->assertSame(['sponsored', $covering], [$enrolment->source, $enrolment->partner_agreement_id]);
        // Two complete the course.
        foreach ([$learners[0], $learners[1]] as $learner) {
            $e = Enrolment::where('user_id', $learner->id)->firstOrFail();
            $item = $this->actingAsFresh($learner)->getJson("/api/v1/learning/enrolments/{$e->id}")->json('data.modules.0.lessons.0.items.0.id');
            $this->actingAsFresh($learner)->postJson("/api/v1/learning/enrolments/{$e->id}/items/{$item}/complete")->assertOk();
        }

        // S12, S13: counts only; 1 to 4 show as "fewer than 5".
        foreach ([$this->manager, $this->reporter] as $reader) {
            $report = $this->actingAsFresh($reader)->getJson("{$this->base}/reports")->assertOk();
            $report->assertJsonPath('data.cohorts.0.counts', ['invited' => 7, 'joined' => 6, 'started' => SmallCounts::FEWER, 'completed' => SmallCounts::FEWER, 'certificates' => 0]);
            $report->assertJsonPath('data.courses.0.counts', ['joined' => 6, 'started' => SmallCounts::FEWER, 'completed' => SmallCounts::FEWER, 'certificates' => 0]);
            $report->assertJsonPath('data.totals.completed', SmallCounts::HIDDEN);
            foreach ($learners as $learner) {
                $this->assertStringNotContainsString($learner->first_name, $report->getContent());
            }
        }
        $this->actingAsFresh($this->instructor)->getJson("{$this->base}/reports")->assertForbidden();
        $csv = $this->actingAsFresh($this->reporter)->get("{$this->base}/reports.csv")->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('"Ndola market traders 2027",,"All courses",7,6,"fewer than 5","fewer than 5",0', $csv->getContent());

        // X27: finance staff see the agreement's counts; an organisation member can't.
        $finance = $this->user('finance_officer');
        $agreement = $this->actingAsFresh($finance)->getJson("/api/v1/admin/entitlements/agreements/{$covering}/learning")->assertOk();
        $agreement->assertJsonPath('data.agreement.partner_name', 'Copperbelt Youth Fund')->assertJsonPath('data.cohorts.0.organisation', 'Kitwe Skills Trust')
            ->assertJsonPath('data.cohorts.0.counts.joined', 6)->assertJsonPath('data.cohorts.0.counts.completed', SmallCounts::FEWER);
        $this->actingAsFresh($finance)->get("/api/v1/admin/entitlements/agreements/{$covering}/learning/csv")->assertOk();
        $this->actingAsFresh($this->manager)->getJson("/api/v1/admin/entitlements/agreements/{$covering}/learning")->assertForbidden();
        $this->actingAsFresh($this->user('learning_reviewer'))->getJson("/api/v1/admin/entitlements/agreements/{$covering}/learning")->assertForbidden();

        // S13: the Learners tab shows the cohort.
        $learnersTab = $this->actingAsFresh($this->manager)->getJson(self::API."/courses/{$course}/learners")->assertOk()->json('data');
        $this->assertSame(['Ndola market traders 2027'], collect($learnersTab)->pluck('cohort')->unique()->values()->all());
    }

    public function test_small_counts(): void
    {
        $this->assertSame([0, SmallCounts::FEWER, SmallCounts::FEWER, 5, 120], array_map([SmallCounts::class, 'show'], [0, 1, 4, 5, 120]));
        $this->assertSame(SmallCounts::HIDDEN, SmallCounts::total([10, 3]));      // 13 - 10 would give away the 3
        $this->assertSame(10, SmallCounts::total([2, 3, 5]));                     // the hidden ones add up to 5: nothing given away
        $this->assertSame(SmallCounts::HIDDEN, SmallCounts::total([0, 3]));
        $this->assertSame(17, SmallCounts::total([10, 7]));
        $this->assertSame(0, SmallCounts::total([]));
    }

    public function test_the_database_keeps_cohorts_honest(): void
    {
        $course = $this->course('Bookkeeping basics');
        $id = $this->cohort([$course], ['places' => 1]);
        $learner = $this->user('youth');
        $this->invite($id, [$learner->email])->assertOk();
        $this->actingAsFresh($learner)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($learner).'/accept')->assertOk();
        $agreement = $this->agreement([$this->org->id]);

        $this->assertDatabaseRefuses(fn () => Cohort::whereKey($id)->update(['status' => 'draft']));
        $this->assertDatabaseRefuses(fn () => Cohort::whereKey($id)->update(['partner_agreement_id' => $agreement]));
        $this->assertDatabaseRefuses(fn () => Cohort::whereKey($id)->update(['places' => 0]));
        $this->assertDatabaseRefuses(fn () => Cohort::whereKey($id)->delete());
        $this->assertDatabaseRefuses(fn () => Cohort::whereKey($id)->update(['link_enabled' => true]));
        $this->assertDatabaseRefuses(fn () => Member::create(['cohort_id' => $id, 'user_id' => $this->user('youth')->id, 'through' => 'link', 'joined_at' => now()])); // full
        $this->assertDatabaseRefuses(fn () => Invitation::where('cohort_id', $id)->update(['status' => 'sent']));
        $this->assertDatabaseRefuses(fn () => LearningCohortEvent::where('cohort_id', $id)->update(['event' => 'opened']));
        $this->assertDatabaseRefuses(fn () => LearningCohortEvent::where('cohort_id', $id)->delete());
        $this->assertDatabaseRefuses(fn () => Enrolment::where('user_id', $learner->id)->update(['partner_agreement_id' => $agreement]));
        $trainer = $this->user('training_partner');
        $this->actingAsFresh($trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();
        $theirs = $this->actingAsFresh($trainer)->postJson(self::API.'/courses', ['provider_id' => LearningProvider::where('user_id', $trainer->id)->value('id'), 'title' => 'Not ours at all'])->json('data.id');
        $this->assertDatabaseRefuses(fn () => DB::table('learning_cohort_courses')->insert(['id' => (string) Str::uuid(), 'cohort_id' => $id, 'course_id' => $theirs, 'position' => 2]));
        $this->assertDatabaseRefuses(fn () => DB::table('learning_cohort_enrolments')->insert(['id' => (string) Str::uuid(),
            'member_id' => Member::where('cohort_id', $id)->value('id'), 'enrolment_id' => Enrolment::where('user_id', $learner->id)->value('id'), 'made_by_cohort' => true, 'created_at' => now()]));
        // A cohort is created only as a draft of an approved organisation provider.
        $this->assertDatabaseRefuses(fn () => Cohort::create(['organisation_id' => $this->org->id, 'provider_id' => LearningProvider::where('organisation_id', $this->org->id)->value('id'),
            'name' => 'Opened at once', 'places' => 5, 'starts_on' => now()->toDateString(), 'status' => 'open']));
    }

    public function test_data_download_and_account_deletion(): void
    {
        $course = $this->course('Bookkeeping basics');
        $id = $this->cohort([$course]);
        $learner = $this->user('youth');
        $this->invite($id, [$learner->email, 'stranger@example.org'])->assertOk();
        $this->actingAsFresh($learner)->postJson('/api/v1/learning/invitations/'.$this->invitationFor($learner).'/accept')->assertOk();

        $export = app(LearningExport::class)->for($learner->fresh());
        $this->assertSame('Ndola market traders 2027', $export['cohorts'][0]['cohort']);
        $this->assertSame('invitation', $export['cohorts'][0]['joined_through']);
        $this->assertSame(['joined'], array_column($export['cohort_invitations'], 'status'));

        // S14: the account goes with its membership and invitations; the counts drop with it.
        app(AccountDeletionService::class)->delete($learner->fresh(), $learner->fresh());
        $this->assertSame(0, Member::where('cohort_id', $id)->count());
        $this->assertSame(['stranger@example.org'], Invitation::where('cohort_id', $id)->pluck('email')->all());
        $this->assertSame(0, Enrolment::count());
        $this->actingAsFresh($this->manager)->getJson("{$this->base}/reports")->assertJsonPath('data.cohorts.0.counts.joined', 0);
    }
}
