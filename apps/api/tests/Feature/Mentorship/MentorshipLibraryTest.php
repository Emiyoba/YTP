<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipAgreement;
use App\Modules\Mentorship\Models\MentorshipGoal;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialProgress;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion;
use App\Modules\Mentorship\Models\MentorshipMilestone;
use App\Modules\Mentorship\Models\MentorshipMilestoneEvidence;
use App\Modules\Mentorship\Services\MentorshipWork;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M7.6a "Personal library" (M7_6_PLAN §4.2 to §4.5, §4.7, D-170). */
class MentorshipLibraryTest extends DocumentsTestCase
{
    private const NOW = '2027-01-04 06:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        RateLimiter::for('documents-upload', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    /** @return array{0: User, 1: User, 2: Mentorship} */
    private function pair(): array
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return [$mentor, ...$this->mentee($mentor)];
    }

    /** @return array{0: User, 1: Mentorship} */
    private function mentee(User $mentor): array
    {
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return [$mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now()])];
    }

    private function pdf(string $name = 'cv-guide.pdf', string $text = 'Guide'): UploadedFile
    {
        return $this->file($name, $this->pdfBytes($text));
    }

    /** @param array<string, mixed> $extra */
    private function addFile(User $mentor, ?UploadedFile $file = null, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($mentor)->post('/api/v1/mentorship/library', $extra + [
            'kind' => 'file', 'title' => 'Writing a strong CV', 'usage' => 'own', 'file' => $file ?? $this->pdf(),
        ], ['Accept' => 'application/json']);
    }

    /** @param array<string, mixed> $extra */
    private function addLink(User $mentor, array $extra = []): TestResponse
    {
        return $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/library', $extra + [
            'kind' => 'link', 'title' => 'Interview practice video', 'usage' => 'open_licence', 'licence' => 'CC BY 4.0',
            'url' => 'https://videos.example.org/interviews',
        ]);
    }

    private function share(User $mentor, string $material, Mentorship ...$ms): TestResponse
    {
        return $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => array_map(fn ($m) => $m->id, $ms)]);
    }

    private function shareId(string $material, Mentorship $m): string
    {
        return (string) MentorshipMaterialShare::where('material_id', $material)->where('mentorship_id', $m->id)->latest('shared_at')->value('id');
    }

    private function download(User $user, string $share): TestResponse
    {
        return $this->actingAsFresh($user)->postJson("/api/v1/mentorship/material-shares/{$share}/download");
    }

    /** A milestone under a goal of an accepted agreement (agreed through the API, as in M7.5a). */
    private function milestone(Mentorship $m, string $status = 'in_progress'): MentorshipMilestone
    {
        $mentor = User::findOrFail($m->mentor_id);
        $mentee = User::findOrFail($m->mentee_id);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/agreements", [
            'frequency' => 'fortnightly', 'expected_months' => 3, 'communication' => 'Messages in YTP between sessions.',
            'ground_rules' => MentorshipAgreement::DEFAULT_GROUND_RULES, 'goals' => [['title' => 'Find a first engineering job']],
        ])->assertCreated();
        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/agreements/'.MentorshipAgreement::where('mentorship_id', $m->id)->value('id').'/accept')->assertOk();
        $goal = MentorshipGoal::where('mentorship_id', $m->id)->firstOrFail();

        return MentorshipMilestone::create(['mentorship_id' => $m->id, 'goal_id' => $goal->id, 'title' => 'Send five applications', 'done_means' => 'Five sent',
            'status' => $status, 'position' => 0]);
    }

    private function mentorship(User $user, Mentorship $m): TestResponse
    {
        return $this->actingAsFresh($user)->getJson("/api/v1/mentorship/mentorships/{$m->id}");
    }

    /* Library and sharing ---------------------------------------------------------------------- */

    public function test_a_mentor_adds_a_file_and_a_link_shares_them_and_the_mentee_opens_them(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $file = $this->addFile($mentor)->assertCreated()->assertJsonPath('data.kind', 'file')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.file.status', 'clean')->assertJsonPath('data.file.name', 'cv-guide.pdf')->assertJsonPath('online_only_warning', null)->json('data.id');
        $link = $this->addLink($mentor)->assertCreated()->assertJsonPath('data.url', 'https://videos.example.org/interviews')->json('data.id');
        $this->assertSame('mentorship', Document::sole()->purpose);

        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/library')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.mentorships.0.id', $m->id)->assertJsonPath('meta.quota.limit_bytes', 50 * 1024 * 1024);

        $this->share($mentor, $file, $m)->assertOk()->assertJsonPath('data.shares.0.mentee_name', $mentee->full_name)->assertJsonPath('data.shares.0.first_opened_at', null);
        $this->travel(1)->minutes();
        $this->share($mentor, $link, $m)->assertOk();
        // Sharing again is a no-op: one open share per material and mentorship.
        $this->share($mentor, $file, $m)->assertOk()->assertJsonCount(1, 'data.shares');
        Notification::assertSentToTimes($mentee, OpportunityNotice::class, 2);
        $this->actingAsFresh($mentee)->getJson("/api/v1/mentorship/mentorships/{$m->id}/timeline")->assertOk()
            ->assertJsonFragment(['kind' => 'material_shared', 'text' => 'Material shared: Writing a strong CV']);

        $this->mentorship($mentee, $m)->assertOk()->assertJsonCount(2, 'data.materials')->assertJsonPath('data.materials.1.title', 'Writing a strong CV')
            ->assertJsonPath('data.materials.1.can', ['open', 'done']);

        $fileShare = $this->shareId($file, $m);
        $url = $this->download($mentee, $fileShare)->assertOk()->json('data.url');
        $this->actingAsFresh($mentee)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'")->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNotNull(MentorshipMaterialProgress::where('share_id', $fileShare)->value('first_opened_at'));
        $this->assertSame(1, AuditLog::where('action', 'mentorship.file.link_issued')->count());

        $this->download($mentee, $this->shareId($link, $m))->assertOk()->assertJsonPath('data.url', 'https://videos.example.org/interviews')
            ->assertJsonPath('data.expires_at', null);

        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$fileShare}/done")->assertOk()
            ->assertJsonPath('data.materials.1.can', ['open', 'undone']);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/library/{$file}")->assertOk()
            ->assertJsonPath('data.shares.0.done_at', now()->toIso8601ZuluString());
        $this->mentorship($mentor, $m)->assertJsonPath('data.materials.1.can', ['open', 'withdraw'])
            ->assertJsonPath('data.materials.1.done_at', now()->toIso8601ZuluString());
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/material-shares/{$fileShare}/done")->assertUnprocessable();
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$fileShare}/undone")->assertOk()
            ->assertJsonPath('data.materials.1.done_at', null);
    }

    public function test_uploads_check_type_size_malware_quota_and_the_daily_limit(): void
    {
        [$mentor, , $m] = $this->pair();
        $this->addFile($mentor, $this->file('notes.pdf', 'plain text, not a PDF'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->addFile($mentor, UploadedFile::fake()->create('big.pdf', 5 * 1024 + 1, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->addLink($mentor, ['url' => 'http://insecure.example.org'])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->addLink($mentor, ['url' => 'https://user:pass@example.org'])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->addLink($mentor, ['usage' => 'open_licence', 'licence' => null])->assertUnprocessable()->assertJsonValidationErrors('licence');
        $this->assertSame(0, MentorshipMaterial::count());

        // A file that fails the malware check is never shareable.
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $bad = $this->addFile($mentor)->assertCreated()->assertJsonPath('data.file.status', 'infected')
            ->assertJsonPath('data.can', ['edit', 'replace', 'archive', 'delete'])->json('data.id');
        $this->share($mentor, $bad, $m)->assertUnprocessable()->assertJsonValidationErrors('material');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$bad}/download")->assertNotFound();
        $this->useScanner(ScanResult::clean());

        // The quota is the person's documents quota; nothing over it is stored.
        config(['documents.quota_bytes' => 10]);
        $this->addFile($mentor)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(1, MentorshipMaterial::count());
        config(['documents.quota_bytes' => 50 * 1024 * 1024]);

        // 20 uploads a day (N4), counted across library items and milestone evidence.
        for ($i = 0; $i < 20 - 7; $i++) {
            $this->addLink($mentor)->assertCreated();
        }
        $this->addLink($mentor)->assertTooManyRequests()->assertJsonPath('message', 'You have added 20 files or links today. Try again tomorrow.');
    }

    public function test_only_the_owner_and_the_mentees_it_is_shared_with_can_read_a_file(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        [$other, $m2] = $this->mentee($mentor);
        [$stranger, $strangerMentee, $m3] = $this->pair();
        $admin = $this->user('iaz_admin');
        $file = $this->addFile($mentor)->json('data.id');
        $this->share($mentor, $file, $m)->assertOk();
        $share = $this->shareId($file, $m);
        $url = $this->download($mentee, $share)->assertOk()->json('data.url');

        // Other mentees, other mentors and administrators: 404 on the share and on the signed link.
        foreach ([$other, $stranger, $strangerMentee, $admin] as $user) {
            $this->download($user, $share)->assertNotFound();
            $this->actingAsFresh($user)->get($url)->assertNotFound();
            $this->actingAsFresh($user)->getJson("/api/v1/mentorship/mentorships/{$m->id}/materials")->assertNotFound();
        }
        foreach ([$mentee, $admin] as $user) {
            $this->actingAsFresh($user)->getJson("/api/v1/mentorship/library/{$file}")->assertForbidden();
        }
        $this->actingAsFresh($stranger)->getJson("/api/v1/mentorship/library/{$file}")->assertNotFound();
        $this->actingAsFresh($stranger)->postJson("/api/v1/mentorship/library/{$file}/shares", ['mentorship_ids' => [$m3->id]])->assertNotFound();
        // A link that is tampered with fails the signature.
        $this->actingAsFresh($mentee)->get($url.'x')->assertForbidden();

        // Withdrawing ends access at once, including a link already issued.
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/material-shares/{$share}")->assertOk()
            ->assertJsonPath('data.materials.0.withdrawn', true);
        $this->download($mentee, $share)->assertNotFound();
        $this->actingAsFresh($mentee)->get($url)->assertNotFound();
        $this->mentorship($mentee, $m)->assertJsonPath('data.materials.0.available', false)->assertJsonPath('data.materials.0.can', []);
        // The owner still reads their own file.
        $own = $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$file}/download")->assertOk()->json('data.url');
        $this->actingAsFresh($mentor)->get($own)->assertOk();
        // Signed links last 5 minutes.
        $this->travel(6)->minutes();
        $this->actingAsFresh($mentor)->get($own)->assertForbidden();
    }

    public function test_versions_are_kept_and_a_share_always_serves_the_current_one(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $file = $this->addFile($mentor)->json('data.id');
        $this->share($mentor, $file, $m)->assertOk();
        $share = $this->shareId($file, $m);
        $first = $this->download($mentee, $share)->json('data.url');

        $this->actingAsFresh($mentor)->post("/api/v1/mentorship/library/{$file}/versions", ['file' => $this->pdf('cv-guide-2.pdf', 'Second'), 'note' => 'Updated examples'],
            ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.version', 2)->assertJsonCount(2, 'data.versions')
            ->assertJsonPath('data.versions.0.note', 'Updated examples')->assertJsonPath('data.file.name', 'cv-guide-2.pdf');
        // A link to the earlier version no longer works for the mentee; the new one does.
        $this->actingAsFresh($mentee)->get($first)->assertNotFound();
        $current = $this->download($mentee, $share)->json('data.url');
        $this->assertStringContainsString((string) MentorshipMaterialVersion::where('version', 2)->value('document_id'), $current);
        $this->actingAsFresh($mentee)->get($current)->assertOk();
        // The owner can still open version 1.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$file}/download", ['version' => 1])->assertOk();
        // A link item stays a link.
        $link = $this->addLink($mentor)->json('data.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$link}/versions", ['url' => 'https://videos.example.org/v2'])->assertCreated()
            ->assertJsonPath('data.url', 'https://videos.example.org/v2');

        // Versions are append-only while their material exists.
        $this->expectException(QueryException::class);
        MentorshipMaterialVersion::where('material_id', $file)->where('version', 1)->update(['note' => 'changed']);
    }

    public function test_sharing_is_only_with_the_mentors_own_open_mentorships_and_shared_items_are_kept(): void
    {
        [$mentor, , $m] = $this->pair();
        [, , $foreign] = $this->pair();
        [, $ended] = $this->mentee($mentor);
        $ended->forceFill(['status' => 'completed', 'ended_at' => now()])->save();
        $file = $this->addFile($mentor)->json('data.id');

        $this->share($mentor, $file, $foreign)->assertUnprocessable()->assertJsonValidationErrors('mentorship_ids');
        $this->share($mentor, $file, $ended)->assertUnprocessable()->assertJsonValidationErrors('mentorship_ids');
        $this->share($mentor, $file, $m, $foreign)->assertUnprocessable();
        $this->assertSame(0, MentorshipMaterialShare::count());

        // Archived: not shareable; existing shares stay.
        $this->share($mentor, $file, $m)->assertOk();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$file}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        [, $m4] = $this->mentee($mentor);
        $this->share($mentor, $file, $m4)->assertUnprocessable();
        $this->assertSame(1, MentorshipMaterialShare::whereNull('withdrawn_at')->count());
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$file}/restore")->assertOk()->assertJsonPath('data.status', 'active');

        // A shared item is kept; an item never shared can be deleted, and its file becomes a tombstone.
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/library/{$file}")->assertUnprocessable();
        $unshared = $this->addFile($mentor, $this->pdf('spare.pdf'))->json('data.id');
        $doc = MentorshipMaterialVersion::where('material_id', $unshared)->value('document_id');
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/library/{$unshared}")->assertNoContent();
        $this->assertNull(MentorshipMaterial::find($unshared));
        $this->assertNotNull(Document::find($doc)->deleted_at);

        // Details can change; the topic must be an active catalogue topic.
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/library/{$file}", ['title' => 'Meet me at my office to review', 'usage' => 'permission'])
            ->assertOk()->assertJsonPath('data.usage', 'permission')->assertJsonPath('online_only_warning', MentorshipWork::ONLINE_ONLY);
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/library/{$file}", ['title' => 'CV', 'usage' => 'own', 'topic_id' => (string) Str::uuid()])
            ->assertUnprocessable()->assertJsonValidationErrors('topic_id');
    }

    public function test_shares_end_with_the_mentorship_and_the_mentee_keeps_their_progress(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        [$blocked, $m2] = $this->mentee($mentor);
        $file = $this->addFile($mentor)->json('data.id');
        $this->share($mentor, $file, $m, $m2)->assertOk();
        $share = $this->shareId($file, $m);
        $url = $this->download($mentee, $share)->json('data.url');
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/done")->assertOk();

        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$m->id}/end", ['note' => 'Thank you'])->assertOk();
        $this->assertSame('mentorship_ended', MentorshipMaterialShare::find($share)->withdraw_kind);
        $this->download($mentee, $share)->assertNotFound();
        $this->actingAsFresh($mentee)->get($url)->assertNotFound();
        $this->mentorship($mentee, $m)->assertJsonPath('data.materials.0.available', false)->assertJsonPath('data.materials.0.title', 'Writing a strong CV')
            ->assertJsonPath('data.materials.0.done_at', now()->toIso8601ZuluString());

        // A block ends the share too.
        $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $m2->id])->assertCreated();
        $this->assertSame('mentorship_ended', MentorshipMaterialShare::where('mentorship_id', $m2->id)->value('withdraw_kind'));
        $this->assertSame(0, MentorshipMaterialShare::whereNull('withdrawn_at')->count());
    }

    /* Milestone evidence ----------------------------------------------------------------------- */

    public function test_milestone_evidence_is_shared_by_both_people_limited_to_three_and_kept_once_achieved(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        [$other] = $this->mentee($mentor);
        $ms = $this->milestone($m);
        $base = "/api/v1/mentorship/milestones/{$ms->id}/evidence";

        $this->actingAsFresh($mentee)->post($base, ['label' => 'Application to Acme', 'file' => $this->pdf('application.pdf')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.goals.0.milestones.0.evidence.0.label', 'Application to Acme')
            ->assertJsonPath('data.goals.0.milestones.0.evidence.0.added_by', 'mentee')->assertJsonPath('data.goals.0.milestones.0.evidence.0.can', ['open', 'remove']);
        $this->actingAsFresh($mentor)->postJson($base, ['label' => 'Job board I recommended', 'url' => 'https://jobs.example.org'])->assertCreated()
            ->assertJsonPath('data.goals.0.milestones.0.evidence.0.can', ['open'])->assertJsonPath('data.goals.0.milestones.0.evidence.1.can', ['open', 'remove']);
        $this->actingAsFresh($mentee)->postJson($base, ['label' => 'Neither'])->assertUnprocessable();
        $this->actingAsFresh($mentee)->postJson($base, ['label' => 'Second application', 'url' => 'https://jobs.example.org/2'])->assertCreated()
            ->assertJsonPath('data.goals.0.milestones.0.can_add_evidence', false);
        $this->actingAsFresh($mentee)->postJson($base, ['label' => 'A fourth', 'url' => 'https://jobs.example.org/3'])->assertUnprocessable();
        $this->assertSame(1, Document::count(), 'A refused fourth item stores nothing.');

        $mine = MentorshipMilestoneEvidence::where('label', 'Application to Acme')->value('id');
        $theirs = MentorshipMilestoneEvidence::where('label', 'Job board I recommended')->value('id');
        // Both people open file evidence; anyone else gets 404.
        $url = $this->actingAsFresh($mentor)->postJson("{$base}/{$mine}/download")->assertOk()->json('data.url');
        $this->actingAsFresh($mentor)->get($url)->assertOk();
        $this->actingAsFresh($other)->postJson("{$base}/{$mine}/download")->assertNotFound();
        $this->actingAsFresh($other)->get($url)->assertNotFound();
        $this->actingAsFresh($other)->postJson($base, ['label' => 'Intruder', 'url' => 'https://x.example.org'])->assertNotFound();

        // Only the person who added an item removes it.
        $this->actingAsFresh($mentee)->deleteJson("{$base}/{$theirs}")->assertUnprocessable();
        $this->actingAsFresh($mentor)->deleteJson("{$base}/{$theirs}")->assertOk()->assertJsonCount(2, 'data.goals.0.milestones.0.evidence');

        // Once achieved, evidence stays (service and database).
        $ms->forceFill(['status' => 'achieved', 'confirmed_at' => now(), 'confirmed_by' => $mentee->id])->save();
        $this->actingAsFresh($mentee)->deleteJson("{$base}/{$mine}")->assertUnprocessable();
        $this->mentorship($mentee, $m)->assertJsonPath('data.goals.0.milestones.0.evidence.0.can', ['open']);
        $this->expectException(QueryException::class);
        MentorshipMilestoneEvidence::whereKey($mine)->update(['removed_at' => now()]);
    }

    public function test_after_a_block_each_person_opens_only_the_evidence_they_added(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $ms = $this->milestone($m);
        $base = "/api/v1/mentorship/milestones/{$ms->id}/evidence";
        $this->actingAsFresh($mentee)->post($base, ['label' => 'My application', 'file' => $this->pdf('mine.pdf')], ['Accept' => 'application/json'])->assertCreated();
        $id = MentorshipMilestoneEvidence::sole()->id;
        $url = $this->actingAsFresh($mentor)->postJson("{$base}/{$id}/download")->assertOk()->json('data.url');

        $this->actingAsFresh($mentee)->postJson('/api/v1/mentorship/blocks', ['from' => 'mentorship', 'id' => $m->id])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("{$base}/{$id}/download")->assertNotFound();
        $this->actingAsFresh($mentor)->get($url)->assertNotFound();
        $this->mentorship($mentor, $m)->assertJsonPath('data.goals.0.milestones.0.evidence.0.can', []);
        $this->actingAsFresh($mentee)->postJson("{$base}/{$id}/download")->assertOk();
    }

    public function test_the_database_allows_at_most_three_open_evidence_items_and_only_own_mentorship_files(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $ms = $this->milestone($m);
        foreach ([1, 2, 3] as $i) {
            MentorshipMilestoneEvidence::create(['milestone_id' => $ms->id, 'url' => "https://e.example.org/{$i}", 'label' => "Item {$i}", 'added_by' => $mentee->id]);
        }
        try {
            DB::transaction(fn () => MentorshipMilestoneEvidence::create(['milestone_id' => $ms->id, 'url' => 'https://e.example.org/4', 'label' => 'Item 4', 'added_by' => $mentee->id]));
            $this->fail('A fourth open item was allowed.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('at most 3', $e->getMessage());
        }

        // A library version must be the owner's own `mentorship` document.
        $material = MentorshipMaterial::create(['owner_user_id' => $mentor->id, 'kind' => 'file', 'title' => 'Guide', 'usage' => 'own']);
        $evidenceDoc = $this->document($mentor);
        $menteeDoc = $this->document($mentee, ['purpose' => 'mentorship']);
        foreach ([$evidenceDoc, $menteeDoc] as $doc) {
            try {
                DB::transaction(fn () => MentorshipMaterialVersion::create(['material_id' => $material->id, 'version' => 1, 'document_id' => $doc->id]));
                $this->fail('A version accepted a document that is not the owner\'s mentorship file.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('own mentorship files', $e->getMessage());
            }
        }
        foreach ([
            fn () => MentorshipMaterialVersion::create(['material_id' => $material->id, 'version' => 1, 'url' => 'http://plain.example.org']),
            fn () => MentorshipMaterialVersion::create(['material_id' => $material->id, 'version' => 1]),
            fn () => MentorshipMaterial::create(['owner_user_id' => $mentor->id, 'kind' => 'link', 'title' => 'Guide', 'usage' => 'open_licence']),
            fn () => MentorshipMaterial::create(['owner_user_id' => $mentor->id, 'kind' => 'link', 'title' => 'Guide', 'usage' => 'stolen']),
        ] as $write) {
            try {
                DB::transaction($write);
                $this->fail('A database check let an invalid row through.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        // One open share per material and mentorship.
        MentorshipMaterialShare::create(['material_id' => $material->id, 'mentorship_id' => $m->id, 'shared_at' => now()]);
        try {
            DB::transaction(fn () => MentorshipMaterialShare::create(['material_id' => $material->id, 'mentorship_id' => $m->id, 'shared_at' => now()]));
            $this->fail('A second open share was allowed.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        // No location or contact columns.
        foreach (['mentorship_materials', 'mentorship_material_versions', 'mentorship_material_shares', 'mentorship_material_progress', 'mentorship_milestone_evidence'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertDoesNotMatchRegularExpression('/address|location|phone|email|latitude|longitude|venue/', $column, "{$table}.{$column}");
            }
        }
    }

    /* Data download and account deletion ------------------------------------------------------ */

    public function test_the_data_download_and_account_deletion_cover_the_library(): void
    {
        [$mentor, $mentee, $m] = $this->pair();
        $file = $this->addFile($mentor)->json('data.id');
        $this->share($mentor, $file, $m)->assertOk();
        $share = $this->shareId($file, $m);
        $this->download($mentee, $share)->assertOk();
        $ms = $this->milestone($m);
        $this->actingAsFresh($mentee)->post("/api/v1/mentorship/milestones/{$ms->id}/evidence", ['label' => 'My application', 'file' => $this->pdf('mine.pdf')],
            ['Accept' => 'application/json'])->assertCreated();

        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.library.0.title', 'Writing a strong CV')->assertJsonPath('mentorship.library.0.versions.0.file_name', 'cv-guide.pdf')
            ->assertJsonPath('mentorship.mentorships.0.materials_shared.0.title', 'Writing a strong CV')
            ->assertJsonPath('mentorship.mentorships.0.milestone_evidence_added', []);
        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.library', [])
            ->assertJsonPath('mentorship.mentorships.0.materials_shared.0.first_opened_at', now()->toIso8601ZuluString())
            ->assertJsonPath('mentorship.mentorships.0.milestone_evidence_added.0.label', 'My application');

        // The mentee's progress and evidence go with their account; evidence files become tombstones.
        $evidenceDoc = MentorshipMilestoneEvidence::sole()->document_id;
        app(AccountDeletionService::class)->delete($mentee);
        $this->assertSame(0, MentorshipMaterialProgress::count());
        $this->assertSame(0, MentorshipMilestoneEvidence::count());
        $this->assertNotNull(Document::find($evidenceDoc)->deleted_at);
        $this->assertSame('mentorship_ended', MentorshipMaterialShare::find($share)->withdraw_kind);

        // The mentor's materials go with theirs; files become tombstones.
        $libraryDoc = MentorshipMaterialVersion::sole()->document_id;
        app(AccountDeletionService::class)->delete($mentor->fresh());
        $this->assertSame(0, MentorshipMaterial::count());
        $this->assertSame(0, MentorshipMaterialVersion::count());
        $this->assertSame(0, MentorshipMaterialShare::count());
        $this->assertNotNull(Document::find($libraryDoc)->deleted_at);
    }
}
