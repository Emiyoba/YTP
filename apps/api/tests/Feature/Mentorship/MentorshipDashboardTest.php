<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipActionItem;
use App\Modules\Mentorship\Models\MentorshipAgendaItem;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipRequest;
use App\Modules\Mentorship\Models\MentorshipSession;
use App\Modules\Mentorship\Models\MentorshipSessionParticipant;
use App\Modules\Mentorship\Models\MentorTopic;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/** M7.10 "Mentor and mentee dashboards" (M7_PLAN §4.16, §4.17, D-205). */
class MentorshipDashboardTest extends IdentityTestCase
{
    private const NOW = '2027-03-01 08:00:00';

    /** Private content seeded next to the shared work: none of it may appear on a dashboard. */
    private const SECRETS = ['PRIVATE-NOTE-TEXT', 'MESSAGE-TEXT', 'AGENDA-TEXT', 'DONE-NOTE-TEXT'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    private function declared(User $user): User
    {
        $user->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return $user;
    }

    private function mentor(): User
    {
        $mentor = $this->declared($this->user('mentor', 'youth'));
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 10, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $profile->topics()->sync([MentorTopic::active()->value('id')]);

        return $mentor;
    }

    private function mentorship(User $mentor, ?User $mentee = null, string $status = 'active'): Mentorship
    {
        $mentee ??= $this->declared($this->user('youth'));

        return Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => $status, 'started_at' => now()->subDays(30)]);
    }

    private function goal(Mentorship $m, string $title): MentorshipGoal
    {
        $agreement = DB::table('mentorship_agreements')->where('mentorship_id', $m->id)->value('id') ?? (string) Str::uuid();
        if (! DB::table('mentorship_agreements')->where('id', $agreement)->exists()) {
            DB::table('mentorship_agreements')->insert(['id' => $agreement, 'mentorship_id' => $m->id, 'version' => 1, 'status' => 'proposed', 'frequency' => 'monthly',
                'expected_months' => 3, 'ground_rules' => 'We meet online only and keep to time.', 'goals' => json_encode([['title' => $title]]),
                'created_at' => now(), 'updated_at' => now()]);
        }

        return MentorshipGoal::forceCreate(['mentorship_id' => $m->id, 'agreement_id' => $agreement, 'title' => $title]);
    }

    /** @param array<string, mixed> $extra */
    private function milestone(MentorshipGoal $g, string $title, string $status, array $extra = []): MentorshipMilestone
    {
        return MentorshipMilestone::forceCreate(['mentorship_id' => $g->mentorship_id, 'goal_id' => $g->id, 'title' => $title, 'status' => $status] + $extra);
    }

    private function sessionAt(Mentorship $m, string $status, CarbonImmutable $starts, string $kind = 'one_to_one'): MentorshipSession
    {
        return MentorshipSession::forceCreate(['mentorship_id' => $kind === 'one_to_one' ? $m->id : null, 'kind' => $kind, 'organiser_id' => $m->mentor_id,
            'title' => "Session {$status} {$starts->toDateString()}", 'starts_at' => $starts, 'duration_minutes' => 60, 'ends_at' => $starts->addHour(), 'status' => $status] + ($status === 'cancelled' ? ['cancel_kind' => 'cancelled'] : []));
    }

    /** @return array<string, mixed> */
    private function dashboard(User $who, string $as = 'mentee'): array
    {
        $response = $this->actingAsFresh($who)->getJson("/api/v1/mentorship/dashboard?as={$as}")->assertOk();
        foreach (self::SECRETS as $secret) {
            $this->assertStringNotContainsString($secret, $response->getContent(), "the {$as} dashboard shows {$secret}");
        }

        return $response->json('data');
    }

    public function test_both_dashboards_show_progress_waiting_milestones_actions_and_upcoming_sessions(): void
    {
        $mentor = $this->mentor();
        $m = $this->mentorship($mentor);
        $mentee = $m->mentee;
        $cv = $this->goal($m, 'Write a strong CV');
        $this->goal($m, 'Prepare for interviews');
        // Achieved only by an update with the mentee's confirmation (the guard trigger, H23).
        $this->milestone($cv, 'First draft', 'in_progress')->forceFill(['status' => 'achieved', 'marked_done_by' => $mentee->id, 'marked_done_at' => now()->subDay(),
            'confirmed_by' => $mentee->id, 'confirmed_at' => now()->subDay()])->save();
        $this->milestone($cv, 'Second draft', 'marked_done', ['marked_done_by' => $mentor->id, 'marked_done_at' => now()->subHours(3), 'done_note' => 'DONE-NOTE-TEXT']);
        $late = $this->milestone($cv, 'Cover letter', 'in_progress', ['due_on' => '2027-02-20']);
        $this->milestone($cv, 'Dropped idea', 'dropped', ['drop_reason' => 'Not needed']);
        $this->milestone($cv, 'Suggested', 'suggested');
        MentorshipActionItem::forceCreate(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => 'Send CV draft', 'due_on' => '2027-02-25', 'created_by' => $mentor->id]);
        MentorshipActionItem::forceCreate(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => 'Read the guide', 'created_by' => $mentor->id]);
        MentorshipActionItem::forceCreate(['mentorship_id' => $m->id, 'owner' => 'mentor', 'title' => 'Share interview questions', 'due_on' => '2027-03-05', 'created_by' => $mentor->id]);
        MentorshipActionItem::forceCreate(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => 'Done already', 'done_at' => now(), 'created_by' => $mentor->id]);
        $this->sessionAt($m, 'completed', CarbonImmutable::now()->subDays(10));
        $this->sessionAt($m, 'completed', CarbonImmutable::now()->subDays(3));
        $this->sessionAt($m, 'missed', CarbonImmutable::now()->subDays(6));
        $next = $this->sessionAt($m, 'scheduled', CarbonImmutable::now()->addDays(2));
        $this->sessionAt($m, 'scheduled', CarbonImmutable::now()->addDays(20));
        $this->sessionAt($m, 'cancelled', CarbonImmutable::now()->addDays(3));
        MentorshipAgendaItem::forceCreate(['session_id' => $next->id, 'author_id' => $mentee->id, 'text' => 'AGENDA-TEXT', 'position' => 0]);
        MentorshipAgendaItem::forceCreate(['session_id' => $next->id, 'author_id' => $mentor->id, 'text' => 'AGENDA-TEXT', 'position' => 1]);
        DB::table('mentorship_private_notes')->insert(['id' => (string) Str::uuid(), 'author_id' => $mentee->id, 'mentorship_id' => $m->id,
            'body' => 'PRIVATE-NOTE-TEXT', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('mentorship_messages')->insert(['id' => (string) Str::uuid(), 'mentorship_id' => $m->id, 'sender_id' => $mentee->id,
            'body' => 'MESSAGE-TEXT', 'sent_at' => now()->subHour()]);
        // A group session the mentee takes part in, and one they declined.
        $group = $this->sessionAt($m, 'scheduled', CarbonImmutable::now()->addDays(5), 'group');
        MentorshipSessionParticipant::create(['session_id' => $group->id, 'user_id' => $mentee->id, 'role' => 'participant', 'response' => 'accepted']);
        $declined = $this->sessionAt($m, 'scheduled', CarbonImmutable::now()->addDays(6), 'group');
        MentorshipSessionParticipant::create(['session_id' => $declined->id, 'user_id' => $mentee->id, 'role' => 'participant', 'response' => 'declined']);
        // Materials: one shared this week, one withdrawn, one shared too long ago.
        foreach ([['CV guide', 2, null], ['Withdrawn guide', 3, now()], ['Old guide', 40, null]] as [$title, $days, $withdrawn]) {
            $material = MentorshipMaterial::forceCreate(['owner_user_id' => $mentor->id, 'kind' => 'link', 'title' => $title, 'usage' => 'own']);
            MentorshipMaterialShare::forceCreate(['material_id' => $material->id, 'mentorship_id' => $m->id, 'shared_by' => $mentor->id,
                'shared_at' => now()->subDays($days), 'withdrawn_at' => $withdrawn, 'withdraw_kind' => $withdrawn ? 'withdrawn' : null]);
        }

        $mine = $this->dashboard($mentee);
        $this->assertSame('mentee', $mine['as']);
        $this->assertCount(1, $mine['relationships']);
        $row = $mine['relationships'][0];
        $this->assertSame($mentor->full_name, $row['other']);
        $this->assertSame([2, 1], [$row['sessions_held'], $row['sessions_missed']]);
        $this->assertSame(['achieved' => 1, 'total' => 3, 'waiting' => 1, 'overdue' => 1], $row['milestones']);
        $this->assertSame([['Write a strong CV', 1, 3], ['Prepare for interviews', 0, 0]], array_map(fn ($g) => [$g['title'], $g['achieved'], $g['total']], $row['goals']));
        $this->assertSame(['open' => 3, 'overdue' => 1], $row['actions']);
        $this->assertNotNull($row['last_activity_at']);
        $this->assertSame(['Second draft'], array_column($mine['milestones_waiting'], 'title'));
        $this->assertSame([$late->id], array_column($mine['milestones_overdue'], 'id'));
        $this->assertSame(2, $mine['actions']['total']);
        $this->assertSame(['Send CV draft', 'Read the guide'], array_column($mine['actions']['items'], 'title'));
        $this->assertSame([true, false], array_column($mine['actions']['items'], 'overdue'));
        $this->assertSame([$next->id, $group->id], array_column($mine['upcoming'], 'id'));
        $this->assertSame([2, 1], [$mine['upcoming'][0]['agenda_items'], $mine['upcoming'][0]['my_agenda_items']]);
        $this->assertSame($mentor->full_name, $mine['upcoming'][0]['other']);
        $this->assertNull($mine['upcoming'][1]['mentorship_id']);
        $this->assertSame(['CV guide'], array_column($mine['materials'], 'title'));
        $this->assertArrayNotHasKey('requests_waiting', $mine);

        $theirs = $this->dashboard($mentor, 'mentor');
        $this->assertSame($mentee->full_name, $theirs['relationships'][0]['other']);
        // The mentee's own marking is their confirmation; the mentor acknowledges it (H23).
        $this->assertSame(['First draft'], array_column($theirs['milestones_waiting'], 'title'));
        $this->assertSame(['Share interview questions'], array_column($theirs['actions']['items'], 'title'));
        $this->assertSame([$next->id], array_column($theirs['upcoming'], 'id'));
        $this->assertArrayNotHasKey('materials', $theirs);
        $this->assertSame(0, $theirs['requests_waiting']);
    }

    public function test_only_the_viewers_open_mentorships_count_and_the_mentor_view_needs_the_role(): void
    {
        $mentor = $this->mentor();
        $open = $this->mentorship($mentor);
        $paused = $this->mentorship($mentor, null, 'paused');
        $ended = $this->mentorship($mentor, null, 'completed');
        $suspended = $this->mentorship($mentor, null, 'suspended');
        $someoneElse = $this->mentorship($this->mentor());
        foreach ([$ended, $suspended, $someoneElse] as $i => $hidden) {
            $this->sessionAt($hidden, 'scheduled', CarbonImmutable::now()->addDay()->addHours($i * 2));
            MentorshipActionItem::forceCreate(['mentorship_id' => $hidden->id, 'owner' => 'mentor', 'title' => 'Hidden action', 'created_by' => $hidden->mentor_id]);
        }
        MentorshipRequest::forceCreate(['mentee_id' => $this->declared($this->user('youth'))->id, 'mentor_id' => $mentor->id, 'status' => 'pending',
            'objectives' => 'Help with my CV please', 'frequency' => 'monthly', 'duration_months' => 3, 'expires_at' => now()->addDays(7)]);
        MentorshipRequest::forceCreate(['mentee_id' => $this->declared($this->user('youth'))->id, 'mentor_id' => $mentor->id, 'status' => 'declined',
            'objectives' => 'Help with my CV please', 'frequency' => 'monthly', 'duration_months' => 3, 'expires_at' => now()->addDays(7)]);

        $data = $this->dashboard($mentor, 'mentor');
        $this->assertEqualsCanonicalizing([$open->id, $paused->id], array_column($data['relationships'], 'id'));
        $this->assertSame([], $data['upcoming']);
        $this->assertSame(0, $data['actions']['total']);
        $this->assertSame(1, $data['requests_waiting']);
        // As a mentee, the mentor has no mentorships of their own.
        $this->assertSame([], $this->dashboard($mentor)['relationships']);

        $this->actingAsFresh($open->mentee)->getJson('/api/v1/mentorship/dashboard?as=mentor')->assertForbidden();
        $this->actingAsFresh($open->mentee)->getJson('/api/v1/mentorship/dashboard?as=staff')->assertUnprocessable();
        $this->assertSame([$open->id], array_column($this->dashboard($open->mentee)['relationships'], 'id'));
        $this->assertSame([], $this->dashboard($ended->mentee)['relationships']);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/mentorship/dashboard')->assertUnauthorized();
    }
}
