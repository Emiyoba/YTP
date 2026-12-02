<?php

namespace Tests\Feature\Cvs;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Cvs\Models\PrimaryCv;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Models\ContentRestriction;
use App\Modules\Talent\Support\TermKey;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Talent\TalentTestCase;

/**
 * Built CVs (M2 Stage 7, D-033, D-041, D-090, D-094): drafts select profile data, saved
 * versions are immutable copies, numbers are never reused, the primary pointer is cleared,
 * never moved, and everything is owner-only.
 */
class CvTest extends TalentTestCase
{
    private function youthWithProfile(): User
    {
        $user = $this->youth();
        $this->saveProfile($user, ['headline' => 'Junior network technician', 'bio' => 'I build and maintain small networks.'])->assertSuccessful();
        foreach ([['IT intern', 'ZESCO', 'internship', '2024-01'], ['Network assistant', 'Airtel', 'employment', '2024-07']] as $i => [$title, $org, $type, $start]) {
            $e = new TalentExperience;
            $e->forceFill(['user_id' => $user->id, 'type' => $type, 'title' => $title, 'organisation' => $org,
                'start_date' => "{$start}-01", 'is_current' => false, 'end_date' => '2024-12-01', 'position' => $i])->save();
        }

        return $user;
    }

    private function create(User $user, string $title = 'Network jobs', string $template = 'classic'): string
    {
        return $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => $title, 'template' => $template])->assertCreated()->json('data.id');
    }

    public function test_a_new_cv_selects_everything_and_previews_the_current_profile(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);

        $draft = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}")->assertOk()->json('data.draft');
        $this->assertEquals(['show_email' => false, 'show_location' => false, 'phone' => null], $draft['contact']);
        $this->assertSame('Junior network technician', $draft['headline']);
        $this->assertSame(['experience', 'education', 'certifications', 'skills', 'languages', 'projects', 'links', 'referees'], array_column($draft['sections'], 'key'));
        $this->assertFalse($draft['references_on_request']);

        $preview = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/preview")->assertOk()->json('data');
        $this->assertSame(['name' => $user->full_name], $preview['contact'], 'Contact details beyond the name are opt-in.');
        $this->assertSame('experience', $preview['sections'][0]['key']);
        $this->assertSame(['IT intern', 'Network assistant'], array_column($preview['sections'][0]['items'], 'title'));
        $this->assertSame('Internship', $preview['sections'][0]['items'][0]['type']);
        $this->assertCount(1, $preview['sections'], 'Empty sections are left out.');
    }

    public function test_the_draft_controls_contact_details_sections_and_items(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);
        $intern = TalentExperience::where('title', 'IT intern')->value('id');

        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => [
            'contact' => ['show_email' => true, 'show_location' => false, 'phone' => '+260 97 1234567'],
            'headline' => 'Network technician', 'summary' => 'Ready to work.',
            'sections' => [['key' => 'experience', 'include' => true, 'exclude' => [$intern]], ['key' => 'skills', 'include' => false, 'exclude' => []]],
        ]])->assertOk()->assertJsonPath('data.draft.sections.1.key', 'skills');

        $preview = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/preview")->json('data');
        $this->assertSame(['name' => $user->full_name, 'email' => $user->email, 'phone' => '+260 97 1234567'], $preview['contact']);
        $this->assertSame(['Network assistant'], array_column($preview['sections'][0]['items'], 'title'));
        $this->assertSame('Network technician', $preview['headline']);

        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => [
            'contact' => ['show_email' => false, 'show_location' => false, 'phone' => '<script>'],
            'sections' => [['key' => 'experience', 'include' => true, 'exclude' => []], ['key' => 'photos', 'include' => true, 'exclude' => []]],
        ]])->assertUnprocessable()->assertJsonValidationErrors(['draft.contact.phone', 'draft.sections.1.key']);
    }

    public function test_saved_versions_are_copies_that_never_change_when_the_profile_does(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);

        $first = $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated()->json('data');
        $this->assertSame(1, $first['version_number']);
        $saved = CvVersion::findOrFail($first['id']);
        $hash = $saved->content_sha256;
        $this->assertSame(hash('sha256', json_encode($first['content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), $hash);
        $stored = fn () => DB::table('cv_versions')->where('id', $first['id'])->value('content');
        $this->assertSame($hash, hash('sha256', $stored()), 'The stored text itself matches its hash.');

        // The profile changes: an item is renamed, another deleted, the headline changes.
        TalentExperience::where('title', 'IT intern')->update(['title' => 'Senior IT intern']);
        TalentExperience::where('title', 'Network assistant')->delete();
        $this->saveProfile($user, ['headline' => 'Changed headline'])->assertSuccessful();

        $again = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/versions/1")->assertOk()->json('data.content');
        $this->assertSame($first['content'], $again, 'A saved version is byte-for-byte what was saved.');
        $this->assertSame($hash, CvVersion::findOrFail($first['id'])->content_sha256);
        $this->assertSame($hash, hash('sha256', $stored()), 'The stored text is unchanged after the profile changed.');

        $second = $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated()->json('data');
        $this->assertSame(2, $second['version_number']);
        $this->assertSame(['Senior IT intern'], array_column($second['content']['sections'][0]['items'], 'title'));
        $this->assertSame(['IT intern', 'Network assistant'], array_column($first['content']['sections'][0]['items'], 'title'));
        $this->assertEquals(['cv_id' => $id, 'version_number' => 2, 'source' => 'built', 'content_sha256' => $second ? CvVersion::find($second['id'])->content_sha256 : null],
            AuditLog::where('action', 'cv.version_saved')->latest('id')->first()->metadata);
    }

    public function test_version_numbers_are_never_reused_and_deleting_the_primary_clears_it(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);
        foreach ([1, 2, 3] as $n) {
            $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated()->assertJsonPath('data.version_number', $n);
        }
        $this->actingAs($user)->putJson("/api/v1/me/cvs/{$id}/versions/3/primary")->assertOk();
        $this->assertSame(CvVersion::where('version_number', 3)->value('id'), PrimaryCv::find($user->id)->cv_version_id);

        $this->actingAs($user)->deleteJson("/api/v1/me/cvs/{$id}/versions/3")->assertOk()
            ->assertJsonPath('data.primary_cleared', true)
            ->assertJsonPath('data.message', 'This was your primary CV. You have no primary CV until you choose one.');
        $this->assertNull(PrimaryCv::find($user->id), 'No other version is promoted.');
        $this->actingAs($user)->getJson('/api/v1/me/cvs')->assertJsonPath('meta.primary_version_id', null);

        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated()->assertJsonPath('data.version_number', 4);
        $this->assertSame([4, 2, 1], array_column($this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/versions")->json('data'), 'version_number'));
        $log = AuditLog::where('action', 'cv.version_deleted')->sole()->metadata;
        $this->assertSame(3, $log['version_number']);
        $this->assertTrue($log['was_primary']);
        $this->assertArrayNotHasKey('content', $log);
    }

    public function test_refresh_and_duplicate_change_drafts_only(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);
        $assistant = TalentExperience::where('title', 'Network assistant')->first();
        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => [
            'contact' => ['show_email' => false, 'show_location' => false, 'phone' => null],
            'sections' => [['key' => 'experience', 'include' => true, 'exclude' => [$assistant->id]]],
        ]])->assertOk();
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated();
        $before = CvVersion::sole()->content;

        $assistant->delete();
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/refresh")->assertOk()->assertJsonPath('data.draft.sections.0.exclude', []);
        $this->assertEquals($before, CvVersion::sole()->content);

        $copy = $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/duplicate")->assertCreated()
            ->assertJsonPath('data.title', 'Copy of Network jobs')->assertJsonPath('data.versions', [])->json('data');
        $this->assertSame(Cv::findOrFail($id)->draft, $copy['draft']);
    }

    public function test_at_most_ten_cvs(): void
    {
        $user = $this->youthWithProfile();
        for ($i = 1; $i <= Cv::MAX_PER_USER; $i++) {
            $this->create($user, "CV {$i}");
        }
        $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'One more', 'template' => 'modern'])
            ->assertUnprocessable()->assertJsonPath('errors.cv.0', 'You can have up to 10 CVs. Delete one to add another.');
        $this->assertSame(10, Cv::count());
    }

    public function test_another_users_cvs_are_404_everywhere(): void
    {
        $owner = $this->youthWithProfile();
        $id = $this->create($owner);
        $this->actingAs($owner)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated();
        $other = $this->youth();

        foreach ([
            ['getJson', ''], ['getJson', '/preview'], ['getJson', '/versions'], ['getJson', '/versions/1'],
            ['patchJson', ''], ['deleteJson', ''], ['postJson', '/versions'], ['postJson', '/refresh'], ['postJson', '/duplicate'],
            ['putJson', '/versions/1/primary'], ['deleteJson', '/versions/1'],
        ] as [$method, $path]) {
            $this->actingAs($other)->{$method}("/api/v1/me/cvs/{$id}{$path}", $method === 'patchJson' ? ['title' => 'Mine now'] : [])->assertNotFound();
        }
        $this->actingAs($other)->getJson('/api/v1/me/cvs/not-a-uuid')->assertNotFound();
        $this->assertSame([], $this->actingAs($other)->getJson('/api/v1/me/cvs')->json('data'));
        $this->assertSame('Network jobs', Cv::findOrFail($id)->title);
    }

    public function test_restricted_custom_skills_never_reach_a_cv(): void
    {
        $user = $this->youthWithProfile();
        $skill = new TalentSkill;
        $skill->forceFill(['user_id' => $user->id, 'custom_name' => 'Hidden wording', 'proficiency' => 'advanced', 'is_top' => false])->save();
        $id = $this->create($user);
        $this->assertSame(['Hidden wording'], array_column(collect($this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/preview")->json('data.sections'))->firstWhere('key', 'skills')['items'], 'name'));

        ContentRestriction::create([
            'kind' => 'skill', 'term_key' => TermKey::of('Hidden wording'), 'reason' => 'abusive',
            'status' => 'active', 'restricted_at' => now(),
        ]);

        $sections = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/preview")->json('data.sections');
        $this->assertNull(collect($sections)->firstWhere('key', 'skills'), 'A CV is shown to others: restricted wording is left out.');
    }

    public function test_deleting_a_cv_and_account_deletion_remove_cvs_and_keep_audit(): void
    {
        $user = $this->youthWithProfile();
        $id = $this->create($user);
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated();
        $this->actingAs($user)->putJson("/api/v1/me/cvs/{$id}/versions/1/primary")->assertOk();

        $this->actingAs($user)->deleteJson("/api/v1/me/cvs/{$id}")->assertNoContent();
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, CvVersion::count());
        $this->assertNull(PrimaryCv::find($user->id));
        $this->assertEquals(['cv_id' => $id, 'versions_deleted' => 1], AuditLog::where('action', 'cv.deleted')->sole()->metadata);

        $second = $this->create($user);
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$second}/versions")->assertCreated();
        app(AccountDeletionService::class)->delete($user);
        $this->assertSame(0, Cv::count());
        $this->assertSame(0, CvVersion::count());
        $this->assertSame(1, AuditLog::where('action', 'identity.account_deleted')->sole()->metadata['cvs_deleted']);
        $this->assertNull(TalentProfile::where('user_id', $user->id)->first());
    }
}
