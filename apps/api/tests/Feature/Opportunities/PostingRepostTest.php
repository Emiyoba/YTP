<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingSkill;
use App\Modules\Opportunities\Services\Postings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M3.9.2 (M3_9_PLAN §2B, D-128 J5): copying a posting, extending its closing date, and reopening a
 * posting closed early (once, within 30 days, with a new closing date).
 */
class PostingRepostTest extends M39TestCase
{
    private function day(int $days): string
    {
        return now('Africa/Lusaka')->addDays($days)->toDateString();
    }

    private function recruiter(): User
    {
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $this->org, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);

        return $recruiter;
    }

    public function test_a_posting_is_copied_into_a_new_draft_without_its_dates(): void
    {
        $source = $this->publishPosting($this->owner, ['title' => 'Solar installer', 'skills' => [['custom_name' => 'Wiring']],
            'questions' => ['Do you hold a licence?']]);
        $this->actingAs($this->owner)->postJson($this->postingUrl($source).'/close')->assertOk();

        $copy = $this->actingAs($this->owner)->postJson($this->postingUrl($source).'/copy')->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.title', 'Solar installer')
            ->assertJsonPath('data.closing_date', null)->assertJsonPath('data.skills.0.name', 'Wiring')->json('data');
        $this->assertNotSame($source, $copy['id']);
        $model = Posting::find($copy['id']);
        $this->assertSame(['Do you hold a licence?'], $model->questions);
        $this->assertNull($model->published_at);
        $this->assertNull($model->opens_on);
        $this->assertSame(1, PostingSkill::where('posting_id', $model->id)->count());
        $this->assertSame($this->owner->id, $model->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'posting.copied']);

        // A recruiter copies only postings they may manage; a posting removed by YTP is never copied.
        $recruiter = $this->recruiter();
        $this->actingAs($recruiter)->postJson($this->postingUrl($source).'/copy')->assertForbidden();
        DB::table('postings')->where('id', $source)->update(['moderation_status' => 'removed']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($source).'/copy')->assertConflict();
        $outsider = User::factory()->withRoles('employer')->create();
        $this->actingAs($outsider)->postJson($this->postingUrl().'/copy')->assertNotFound();
    }

    public function test_copies_count_towards_the_open_postings_limit(): void
    {
        $rows = [];
        $source = Posting::find($this->posting);
        for ($i = 1; $i < Posting::MAX_OPEN_PER_ORGANISATION; $i++) {
            $rows[] = ['id' => (string) Str::uuid(), 'organisation_id' => $this->org, 'created_by' => $this->owner->id, 'type' => 'job',
                'title' => "Draft {$i}", 'status' => 'draft', 'questions' => '[]', 'moderation_status' => 'visible', 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('postings')->insert($rows);
        $this->actingAs($this->owner)->postJson($this->postingUrl($source->id).'/copy')->assertUnprocessable()->assertJsonValidationErrors('limit');
    }

    public function test_an_open_posting_is_extended_and_the_change_is_recorded(): void
    {
        $url = $this->postingUrl().'/extend';
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(10)])->assertUnprocessable()->assertJsonValidationErrors('closing_date');
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(200)])->assertUnprocessable()->assertJsonValidationErrors('closes_at');
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => 'soon'])->assertUnprocessable();
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(60)])->assertOk()
            ->assertJsonPath('data.closing_date', $this->day(60))->assertJsonPath('data.revisions.0.fields', ['closes_at']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'posting.terms_changed']);

        // Applicants see that the terms changed; a recruiter who did not create it cannot extend it.
        $this->actingAs($this->recruiter())->postJson($url, ['closing_date' => $this->day(90)])->assertForbidden();
        $this->actingAs($this->owner)->postJson($this->postingUrl().'/close')->assertOk();
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(90)])->assertConflict();
    }

    public function test_a_posting_closed_early_is_reopened_once_within_30_days(): void
    {
        [$applicant] = $this->applied();
        $this->actingAs($this->owner)->postJson($this->postingUrl().'/close')->assertOk()
            ->assertJsonPath('data.closed_reason', 'by_hand')->assertJsonPath('data.reopen_refusal', null);
        $published = Posting::find($this->posting)->published_at;

        $url = $this->postingUrl().'/reopen';
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(200)])->assertUnprocessable()->assertJsonValidationErrors('closing_date');
        $this->actingAs($this->recruiter())->postJson($url, ['closing_date' => $this->day(20)])->assertForbidden();
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(20)])->assertOk()
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.closing_date', $this->day(20))
            ->assertJsonPath('data.closed_reason', null)->assertJsonPath('data.revisions.0.fields', ['closes_at']);
        $posting = Posting::find($this->posting);
        $this->assertSame(1, $posting->reopen_count);
        $this->assertTrue($posting->published_at->equalTo($published), 'Reopening keeps the publication date (no new alerts)');
        $this->assertDatabaseHas('audit_logs', ['action' => 'posting.reopened']);
        $this->getJson("/api/v1/opportunities/{$this->posting}")->assertOk()->assertJsonPath('data.status', 'open');

        // Once only.
        $this->actingAs($this->owner)->postJson($this->postingUrl().'/close')->assertOk()
            ->assertJsonPath('data.reopen_refusal', 'A posting can be reopened only once. Copy this posting to advertise it again.');
        $this->actingAs($this->owner)->postJson($url, ['closing_date' => $this->day(20)])->assertConflict();
        $this->assertNotNull($applicant);
    }

    public function test_postings_closed_by_deadline_long_ago_hidden_or_of_unverified_organisations_are_not_reopened(): void
    {
        $url = fn (string $id) => $this->postingUrl($id).'/reopen';
        $body = ['closing_date' => $this->day(20)];

        // Closed by its deadline.
        $deadline = $this->publishPosting($this->owner, ['title' => 'Deadline'], days: 1);
        $this->travel(2)->days();
        app(Postings::class)->closeExpired();
        $this->actingAs($this->owner)->postJson($url($deadline), ['closing_date' => $this->day(20)])->assertConflict()
            ->assertJsonPath('message', 'Only a posting closed early can be reopened. Copy this posting to advertise it again.');
        $this->travelBack();

        // More than 30 days after closing.
        $old = $this->publishPosting($this->owner, ['title' => 'Old']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($old).'/close')->assertOk();
        $this->travel(31)->days();
        $this->actingAs($this->owner)->postJson($url($old), $body)->assertConflict();
        $this->travelBack();

        // Hidden by YTP.
        $hidden = $this->publishPosting($this->owner, ['title' => 'Hidden']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($hidden).'/close')->assertOk();
        DB::table('postings')->where('id', $hidden)->update(['moderation_status' => 'hidden']);
        $this->actingAs($this->owner)->postJson($url($hidden), $body)->assertConflict();

        // The organisation is suspended.
        $closed = $this->publishPosting($this->owner, ['title' => 'Closed']);
        $this->actingAs($this->owner)->postJson($this->postingUrl($closed).'/close')->assertOk();
        DB::table('organisations')->where('id', $this->org)->update(['suspended_at' => now()]);
        $this->actingAs($this->owner)->postJson($url($closed), $body)->assertConflict();
        $this->assertSame('closed', Posting::find($closed)->status);
    }
}
