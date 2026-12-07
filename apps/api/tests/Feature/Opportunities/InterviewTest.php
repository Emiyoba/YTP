<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Interview;
use App\Modules\Opportunities\Models\OrganisationMember;

/**
 * M3.9.3 (M3_9_PLAN §2C, D-128 J6): the organisation proposes an interview for a shortlisted
 * application; the applicant accepts or asks for another time; open interviews are cancelled when
 * the application is decided or withdrawn.
 */
class InterviewTest extends M39TestCase
{
    private function appUrl(string $application): string
    {
        return $this->postingUrl()."/applications/{$application}";
    }

    private function move(string $application, string $to): void
    {
        $this->actingAs($this->owner)->postJson($this->appUrl($application).'/status', ['status' => $to])->assertOk();
    }

    /** @param array<string, mixed> $overrides */
    private function propose(string $application, array $overrides = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->owner)->postJson($this->appUrl($application).'/interviews', $overrides + [
            'date' => now('Africa/Lusaka')->addDays(5)->toDateString(), 'time' => '10:30', 'duration_minutes' => 45,
            'mode' => 'video', 'video_link' => 'https://meet.example.com/abc-123', 'note' => 'Bring your certificate.',
        ]);
    }

    /** @return array{0: User, 1: string} */
    private function shortlisted(): array
    {
        [$user, $application] = $this->applied();
        $this->move($application, 'shortlisted');

        return [$user, $application];
    }

    public function test_an_interview_is_proposed_only_for_a_shortlisted_application(): void
    {
        [$user, $application] = $this->applied();
        $this->propose($application)->assertConflict();
        $this->move($application, 'shortlisted');

        // Each kind needs its own details; times are in the future and at most 180 days ahead.
        $this->propose($application, ['mode' => 'in_person', 'video_link' => null])->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->propose($application, ['video_link' => 'http://meet.example.com/x'])->assertUnprocessable()->assertJsonValidationErrors('video_link');
        $this->propose($application, ['video_link' => null])->assertUnprocessable()->assertJsonValidationErrors('video_link');
        $this->propose($application, ['duration_minutes' => 10])->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        $this->propose($application, ['date' => now('Africa/Lusaka')->subDay()->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->propose($application, ['date' => now('Africa/Lusaka')->addDays(200)->toDateString()])->assertUnprocessable()->assertJsonValidationErrors('starts_at');

        $interview = $this->propose($application)->assertCreated()->assertJsonPath('data.status', 'proposed')
            ->assertJsonPath('data.mode', 'video')->assertJsonPath('data.duration_minutes', 45)->json('data');
        // 10:30 in Lusaka is 08:30 UTC.
        $this->assertStringEndsWith('T08:30:00Z', $interview['starts_at']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.proposed']);

        // Both sides see it on the application.
        $this->actingAs($user)->getJson("/api/v1/me/applications/{$application}")->assertJsonPath('data.interviews.0.video_link', 'https://meet.example.com/abc-123');
        $this->actingAs($this->owner)->getJson($this->appUrl($application))->assertJsonPath('data.interviews.0.id', $interview['id']);

        // The applicant hears about it (no link or place in the notice).
        $notice = collect($this->notices($user, 'talent'))->firstWhere('kind', 'interview_proposed');
        $this->assertSame('interview_proposed', $notice['kind']);
        $this->assertStringContainsString('10:30 (Lusaka time)', $notice['body']);
        $this->assertStringNotContainsString('meet.example.com', $notice['body']);
    }

    public function test_only_members_who_may_handle_the_application_arrange_interviews(): void
    {
        [, $application] = $this->shortlisted();
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->propose($application, as: $recruiter)->assertForbidden();
        $this->propose($application, as: User::factory()->withRoles('employer')->create())->assertNotFound();
        $this->propose($application, as: $this->youth())->assertForbidden();

        // The applicant answers only their own.
        $id = $this->propose($application)->assertCreated()->json('data.id');
        [$other] = $this->applied();
        $this->actingAs($other)->postJson("/api/v1/me/applications/{$application}/interviews/{$id}/answer", ['answer' => 'accept'])->assertNotFound();
    }

    public function test_the_applicant_accepts_or_asks_for_another_time_and_the_organisation_proposes_again(): void
    {
        [$user, $application] = $this->shortlisted();
        $first = $this->propose($application, ['mode' => 'in_person', 'location' => 'Plot 12, Kitwe', 'video_link' => null])->assertCreated()->json('data.id');
        $answer = fn (string $id, array $body) => $this->actingAs($user)->postJson("/api/v1/me/applications/{$application}/interviews/{$id}/answer", $body);

        $answer($first, ['answer' => 'another_time'])->assertUnprocessable()->assertJsonValidationErrors('message');
        $answer($first, ['answer' => 'another_time', 'message' => 'I sit an exam that morning; any afternoon suits me.'])->assertOk()
            ->assertJsonPath('data.status', 'change_requested');
        $answer($first, ['answer' => 'accept'])->assertConflict();
        $this->assertContains('interview_answered', array_column($this->notices($this->owner, 'employer'), 'kind'));

        // A new time replaces the old one; the applicant accepts it.
        $second = $this->propose($application, ['time' => '14:00'])->assertCreated()->json('data.id');
        $this->assertSame('replaced', Interview::find($first)->status);
        $this->assertContains('New interview time for Solar technician', array_column($this->notices($user, 'talent'), 'title'));
        $answer($second, ['answer' => 'accept'])->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->assertContains('Interview accepted: Solar technician', array_column($this->notices($this->owner, 'employer'), 'title'));
        $this->actingAs($user)->getJson("/api/v1/me/applications/{$application}")->assertJsonCount(2, 'data.interviews')
            ->assertJsonPath('data.interviews.0.status', 'accepted')->assertJsonPath('data.interviews.1.status', 'replaced');

        // After accepting, the applicant may still ask for another time.
        $answer($second, ['answer' => 'another_time', 'message' => 'Something came up, sorry.'])->assertOk();
    }

    public function test_the_organisation_cancels_and_decisions_or_withdrawals_cancel_automatically(): void
    {
        [$user, $application] = $this->shortlisted();
        $id = $this->propose($application)->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->postJson($this->appUrl($application)."/interviews/{$id}/cancel", [])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($this->appUrl($application)."/interviews/{$id}/cancel", ['reason' => 'The role was filled internally.'])->assertOk()
            ->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancelled_by', 'organisation');
        $this->assertContains('Interview cancelled: Solar technician', array_column($this->notices($user, 'talent'), 'title'));
        $this->actingAs($this->owner)->postJson($this->appUrl($application)."/interviews/{$id}/cancel", ['reason' => 'Again.'])->assertConflict();

        // Deciding the application cancels the open interview.
        $open = $this->propose($application)->assertCreated()->json('data.id');
        $this->move($application, 'selected');
        $this->assertSame('automatic', Interview::find($open)->cancelled_by);

        // Withdrawing cancels it too, and the organisation is told.
        [$second, $other] = $this->shortlisted();
        $three = $this->propose($other)->assertCreated()->json('data.id');
        $this->actingAs($second)->postJson("/api/v1/me/applications/{$other}/withdraw")->assertOk();
        $this->assertSame('The applicant withdrew the application.', Interview::find($three)->cancel_reason);
        $this->assertContains('interview_cancelled', array_column($this->notices($this->owner, 'employer'), 'kind'));
        $this->propose($other)->assertConflict();
    }
}
