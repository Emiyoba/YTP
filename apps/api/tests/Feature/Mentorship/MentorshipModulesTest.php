<?php

namespace Tests\Feature\Mentorship;

use App\Models\User;
use App\Modules\Documents\Models\Document;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Models\Mentorship;
use App\Modules\Mentorship\Models\MentorshipEvent;
use App\Modules\Mentorship\Models\MentorshipMaterial;
use App\Modules\Mentorship\Models\MentorshipMaterialShare;
use App\Modules\Mentorship\Models\MentorshipMaterialVersion;
use App\Modules\Mentorship\Models\MentorshipModule;
use App\Modules\Mentorship\Models\MentorshipModuleAssignment;
use App\Modules\Mentorship\Models\MentorshipModuleItem;
use App\Modules\Mentorship\Models\MentorshipModuleItemProgress;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Opportunities\Services\Organisations;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M7.6b "Organisation libraries and modules" (M7_6_PLAN §4.3 to §4.5, §4.7, D-170, N2, N4, N7 to N9, N11). */
class MentorshipModulesTest extends DocumentsTestCase
{
    private const NOW = '2027-01-11 06:00:00';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        RateLimiter::for('mentorship-writes', fn () => Limit::none());
        RateLimiter::for('documents-upload', fn () => Limit::none());
        $this->travelTo(CarbonImmutable::parse(self::NOW, 'UTC'));
    }

    /* Helpers ---------------------------------------------------------------------------------- */

    private function mentor(): User
    {
        $mentor = $this->user('mentor', 'youth');
        $mentor->forceFill(['mentorship_adult_declared_at' => now()])->save();
        $profile = MentorProfile::create(['user_id' => $mentor->id, 'headline' => 'Engineer mentoring graduates', 'bio' => str_repeat('Experienced mentor. ', 3),
            'max_active_mentees' => 5, 'discoverable' => true]);
        $profile->forceFill(['status' => 'published', 'published_at' => now()])->save();

        return $mentor;
    }

    /** @return array{0: User, 1: Mentorship} */
    private function mentee(User $mentor, ?Organisation $through = null): array
    {
        $mentee = $this->user('youth');
        $mentee->forceFill(['mentorship_adult_declared_at' => now()])->save();

        return [$mentee, Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'status' => 'active', 'started_at' => now(),
            'organisation_id' => $through?->id])];
    }

    /** An organisation that offers mentorship, with an owner holding the content manager key. @return array{0: Organisation, 1: User} */
    private function organisation(string $mode = 'offers'): array
    {
        $owner = $this->user('employer');
        $org = Organisation::create(['name' => 'Kabwe Mentors', 'type' => 'ngo', 'contact_email' => 'kabwe@example.org']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $org->id)->update(['verification_status' => 'verified', 'verified_at' => now(),
            'verification_expires_at' => now()->addYear(), 'mentorship_mode' => $mode]);
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => Key::CONTENT_MANAGER, 'granted_by' => $owner->id, 'granted_at' => now()]);

        return [$org->refresh(), $owner];
    }

    private function affiliate(Organisation $org, User $mentor): void
    {
        MentorAffiliation::create(['organisation_id' => $org->id, 'user_id' => $mentor->id, 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);
    }

    private function orgUrl(Organisation $org, string $path): string
    {
        return "/api/v1/employer/organisations/{$org->id}/mentorship/{$path}";
    }

    private function pdf(string $name = 'org-guide.pdf', string $text = 'Guide'): UploadedFile
    {
        return $this->file($name, $this->pdfBytes($text));
    }

    private function orgFile(Organisation $org, User $manager, ?UploadedFile $file = null): TestResponse
    {
        return $this->actingAsFresh($manager)->post($this->orgUrl($org, 'library'), [
            'kind' => 'file', 'title' => 'Workplace safety basics', 'usage' => 'own', 'file' => $file ?? $this->pdf(),
        ], ['Accept' => 'application/json']);
    }

    private function ownLink(User $mentor, string $title = 'Interview practice video'): string
    {
        return (string) $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/library', [
            'kind' => 'link', 'title' => $title, 'usage' => 'open_licence', 'licence' => 'CC BY 4.0', 'url' => 'https://videos.example.org/interviews',
        ])->assertCreated()->json('data.id');
    }

    /** A published module with a topic, a resource and a reflection question. */
    private function publishedModule(User $mentor, string $materialId, string $base = '/api/v1/mentorship/'): string
    {
        $id = (string) $this->actingAsFresh($mentor)->postJson("{$base}modules", ['title' => 'Preparing for interviews', 'estimated_minutes' => 45,
            'objectives' => 'Answer common questions with confidence.'])->assertCreated()->json('data.id');
        $this->actingAsFresh($mentor)->postJson("{$base}modules/{$id}/items", ['kind' => 'topic', 'title' => 'What employers look for', 'body' => 'Read this first.'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("{$base}modules/{$id}/items", ['kind' => 'resource', 'title' => 'Watch the practice video', 'material_id' => $materialId])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("{$base}modules/{$id}/items", ['kind' => 'reflection', 'title' => 'Which question worries you most?'])->assertCreated();
        $this->actingAsFresh($mentor)->postJson("{$base}modules/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');

        return $id;
    }

    private function item(string $module, string $kind): string
    {
        return (string) MentorshipModuleItem::where('module_id', $module)->where('kind', $kind)->value('id');
    }

    private function assignmentId(string $module, Mentorship $m): string
    {
        return (string) MentorshipModuleAssignment::where('module_id', $module)->where('mentorship_id', $m->id)->latest('assigned_at')->value('id');
    }

    private function mentorship(User $user, Mentorship $m): TestResponse
    {
        return $this->actingAsFresh($user)->getJson("/api/v1/mentorship/mentorships/{$m->id}");
    }

    /* Organisation library --------------------------------------------------------------------- */

    public function test_content_managers_keep_an_organisation_library_that_the_organisation_owns(): void
    {
        [$org, $manager] = $this->organisation();
        $res = $this->orgFile($org, $manager)->assertCreated()->assertJsonPath('data.added_by', $manager->full_name)
            ->assertJsonPath('data.shares', [])->assertJsonPath('data.open_shares', null);
        $this->assertNotContains('share', $res->json('data.can'));
        $material = MentorshipMaterial::findOrFail($res->json('data.id'));
        $this->assertNull($material->owner_user_id);
        $this->assertSame($org->id, $material->owner_organisation_id);
        $this->assertSame($manager->id, $material->created_by);
        $doc = Document::findOrFail(MentorshipMaterialVersion::where('material_id', $material->id)->value('document_id'));
        $this->assertNull($doc->user_id);
        $this->assertSame($org->id, $doc->organisation_id);
        $this->assertSame($manager->id, $doc->uploaded_by);
        $this->assertSame("organisations/{$org->id}/documents/{$doc->id}", $doc->storage_key);
        $this->assertTrue($this->disk()->exists($doc->storage_key));
        // The uploader's own quota is untouched; the organisation's counts the file.
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, 'library'))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.quota.used_bytes', (int) $doc->size_bytes)->assertJsonPath('meta.quota.limit_bytes', 200 * 1024 * 1024);
        $this->assertSame(0, Document::where('user_id', $manager->id)->count());
        // It is not in the person's own library, and the person has no mentor library route.
        $this->actingAsFresh($manager)->getJson('/api/v1/mentorship/library')->assertForbidden();
        $this->actingAsFresh($manager)->postJson($this->orgUrl($org, "library/{$material->id}/download"))->assertOk();

        // Non-members get 404; a member without the key, an organisation that only supports mentorship, or a
        // suspended organisation get 403.
        $this->actingAsFresh($this->user('employer'))->getJson($this->orgUrl($org, 'library'))->assertNotFound();
        $plain = $this->user('employer');
        OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $plain->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAsFresh($plain)->getJson($this->orgUrl($org, 'library'))->assertForbidden();
        $this->actingAsFresh($plain)->getJson($this->orgUrl($org, 'modules'))->assertForbidden();
        $this->actingAsFresh($plain)->postJson($this->orgUrl($org, "library/{$material->id}/download"))->assertForbidden();
        $org->forceFill(['suspended_at' => now()])->save();
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, 'library'))->assertForbidden();
        $org->forceFill(['suspended_at' => null])->save();
        [$supports, $supportsManager] = $this->organisation('supports');
        $this->actingAsFresh($supportsManager)->getJson($this->orgUrl($supports, 'library'))->assertForbidden();

        // N4: the organisation's 200 MB quota (a setting) applies under the organisation's lock.
        config(['documents.organisation_quota_bytes' => (int) $doc->size_bytes + 10]);
        $this->orgFile($org, $manager, $this->pdf('second.pdf', 'Second guide'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(1, MentorshipMaterial::count());
    }

    public function test_affiliated_mentors_share_an_organisations_items_only_in_its_mentorships(): void
    {
        [$org, $manager] = $this->organisation();
        $material = (string) $this->orgFile($org, $manager)->json('data.id');
        $mentor = $this->mentor();
        [$mentee, $through] = $this->mentee($mentor, $org);
        [, $direct] = $this->mentee($mentor);

        // Not affiliated: the item does not exist for this mentor.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$through->id]])->assertNotFound();
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$through->id}/library-options")->assertOk()->assertJsonPath('data.materials', []);

        $this->affiliate($org, $mentor);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$through->id}/library-options")->assertOk()
            ->assertJsonPath('data.materials.0.id', $material)->assertJsonPath('data.materials.0.from_organisation', true);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$direct->id}/library-options")->assertOk()->assertJsonPath('data.materials', []);
        // N9: never in a mentorship that did not come through the organisation.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$direct->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('mentorship_ids');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$through->id]])
            ->assertOk()->assertJsonPath('data.id', $material);
        $share = (string) MentorshipMaterialShare::where('material_id', $material)->value('id');
        $this->mentorship($mentee, $through)->assertJsonPath('data.materials.0.from_organisation', true);
        $url = $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/download")->assertOk()->json('data.url');
        $this->actingAsFresh($mentee)->get($url)->assertOk();
        $this->actingAsFresh($this->user('youth'))->get($url)->assertNotFound();

        // The content manager never sees shares to mentees.
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, "library/{$material}"))->assertOk()
            ->assertJsonPath('data.shares', [])->assertJsonPath('data.open_shares', null);
        $this->assertNotContains('delete', $this->actingAsFresh($manager)->getJson($this->orgUrl($org, "library/{$material}"))->json('data.can'));
        $this->actingAsFresh($manager)->deleteJson($this->orgUrl($org, "library/{$material}"))->assertUnprocessable();

        // The mentor cannot edit the organisation's item through the personal library.
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/library/{$material}", ['title' => 'Mine now', 'usage' => 'own'])->assertNotFound();

        // When the affiliation ends, the mentor can no longer share it, but the mentee keeps what was shared.
        MentorAffiliation::where('user_id', $mentor->id)->update(['status' => 'ended']);
        [, $through2] = $this->mentee($mentor, $org);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/library/{$material}/shares", ['mentorship_ids' => [$through2->id]])->assertNotFound();
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/material-shares/{$share}/download")->assertOk();
    }

    /* Modules ---------------------------------------------------------------------------------- */

    public function test_a_mentor_builds_publishes_and_revises_a_module(): void
    {
        $mentor = $this->mentor();
        $video = $this->ownLink($mentor);
        $other = $this->ownLink($this->mentor(), 'Someone else\'s video');
        $id = (string) $this->actingAsFresh($mentor)->postJson('/api/v1/mentorship/modules', ['title' => 'Preparing for interviews'])
            ->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.revision', 1)->json('data.id');

        // Publishing needs an item; a resource uses only the same owner's active library item (N7).
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/publish")->assertUnprocessable();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'resource', 'title' => 'Watch it', 'material_id' => $other])
            ->assertUnprocessable()->assertJsonValidationErrors('material_id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'resource', 'title' => 'Watch it'])
            ->assertUnprocessable()->assertJsonValidationErrors('material_id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'quiz', 'title' => 'Score yourself'])->assertUnprocessable();
        $first = $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'topic', 'title' => 'What employers look for'])
            ->assertCreated()->json('data.items.0.id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'resource', 'title' => 'Watch it', 'material_id' => $video])
            ->assertCreated()->assertJsonPath('data.items.1.material.id', $video);
        // A draft's item is deleted outright.
        $draftOnly = $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items", ['kind' => 'discussion', 'title' => 'Talk it over'])->json('data.items.2.id');
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/modules/{$id}/items/{$draftOnly}")->assertOk()->assertJsonCount(2, 'data.items');
        $this->assertNull(MentorshipModuleItem::find($draftOnly));

        // Reordering.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/items/{$first}/move", ['direction' => 'down'])->assertOk()
            ->assertJsonPath('data.items.1.id', $first)->assertJsonPath('data.items.0.kind', 'resource');

        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.revision', 1);
        // A change to a published module raises its revision; a removed item is archived, not deleted.
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/modules/{$id}", ['title' => 'Preparing for interviews (2027)'])->assertOk()->assertJsonPath('data.revision', 2);
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/modules/{$id}/items/{$first}")->assertOk()
            ->assertJsonPath('data.revision', 3)->assertJsonCount(1, 'data.items');
        $this->assertNotNull(MentorshipModuleItem::findOrFail($first)->archived_at);

        // Archived: nothing changes any more, and other people never see it.
        $this->actingAsFresh($this->mentor())->getJson("/api/v1/mentorship/modules/{$id}")->assertNotFound();
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/modules/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/modules/{$id}", ['title' => 'Again'])->assertUnprocessable();
        // The library item used by a module is kept.
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/library/{$video}")->assertUnprocessable();
        $this->actingAsFresh($mentor)->getJson('/api/v1/mentorship/modules')->assertOk()->assertJsonPath('meta.materials.0.id', $video)
            ->assertJsonPath('meta.disclaimer', 'Completing a module records that you took part. It is not a qualification or an assessment of your skills.');
        // A youth without the mentor role has no builder.
        $this->actingAsFresh($this->user('youth'))->getJson('/api/v1/mentorship/modules')->assertForbidden();
    }

    public function test_a_mentee_works_through_an_assigned_module_and_shares_answers_only_by_choice(): void
    {
        $mentor = $this->mentor();
        [$mentee, $m] = $this->mentee($mentor);
        $module = $this->publishedModule($mentor, $this->ownLink($mentor));

        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/modules", ['module_id' => $module])->assertCreated()
            ->assertJsonPath('data.modules.0.title', 'Preparing for interviews')->assertJsonPath('data.modules.0.progress', ['done' => 0, 'required' => 3]);
        // N11: one email to the mentee; the timeline records it.
        Notification::assertSentToTimes($mentee, OpportunityNotice::class, 1);
        $this->assertSame(1, MentorshipEvent::where('mentorship_id', $m->id)->where('event', 'module_assigned')->count());
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/modules", ['module_id' => $module])->assertUnprocessable();
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$m->id}/library-options")->assertJsonPath('data.modules', []);
        $assignment = $this->assignmentId($module, $m);
        $base = "/api/v1/mentorship/module-assignments/{$assignment}/items";

        // The mentor cannot mark items; a reflection needs an answer.
        $this->actingAsFresh($mentor)->postJson("{$base}/{$this->item($module, 'topic')}/done")->assertUnprocessable();
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'topic')}/done")->assertOk()->assertJsonPath('data.modules.0.progress.done', 1);
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'reflection')}/done")->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'reflection')}/done", ['answer' => 'Salary questions worry me.'])->assertOk();
        $this->mentorship($mentee, $m)->assertJsonPath('data.modules.0.items.2.answer', 'Salary questions worry me.');
        // Not shared: the mentor sees it done but not the answer (N8).
        $this->mentorship($mentor, $m)->assertJsonPath('data.modules.0.items.2.answer', null)->assertJsonPath('data.modules.0.items.2.answer_shared', false)
            ->assertJsonPath('data.modules.0.progress', ['done' => 2, 'required' => 3]);
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'reflection')}/done", ['answer' => 'Salary questions worry me.', 'share' => true])->assertOk();
        $this->mentorship($mentor, $m)->assertJsonPath('data.modules.0.items.2.answer', 'Salary questions worry me.');

        // The resource opens while the assignment is open; then the mentee completes it.
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'resource')}/download")->assertOk()->assertJsonPath('data.url', 'https://videos.example.org/interviews');
        $this->actingAsFresh($this->user('youth'))->postJson("{$base}/{$this->item($module, 'resource')}/download")->assertNotFound();
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'resource')}/done")->assertOk()
            ->assertJsonPath('data.modules.0.complete', true)->assertJsonPath('data.modules.0.progress', ['done' => 3, 'required' => 3]);
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'topic')}/undone")->assertOk()->assertJsonPath('data.modules.0.complete', false);

        // Withdrawn: the mentee keeps the record but loses access at once.
        $this->actingAsFresh($mentee)->deleteJson("/api/v1/mentorship/module-assignments/{$assignment}")->assertForbidden();
        $this->actingAsFresh($mentor)->deleteJson("/api/v1/mentorship/module-assignments/{$assignment}")->assertOk()->assertJsonPath('data.modules.0.withdrawn', true);
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'resource')}/download")->assertNotFound();
        $this->actingAsFresh($mentee)->postJson("{$base}/{$this->item($module, 'topic')}/done")->assertUnprocessable();
        $this->mentorship($mentee, $m)->assertJsonPath('data.modules.0.available', false)->assertJsonPath('data.modules.0.items.2.answer', 'Salary questions worry me.');
        // It can be assigned again.
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/modules", ['module_id' => $module])->assertCreated();
    }

    public function test_affiliated_mentors_assign_an_organisations_modules_only_in_its_mentorships(): void
    {
        [$org, $manager] = $this->organisation();
        $file = (string) $this->orgFile($org, $manager)->json('data.id');
        $module = $this->publishedModule($manager, $file, $this->orgUrl($org, ''));
        $this->assertSame($org->id, MentorshipModule::findOrFail($module)->owner_organisation_id);
        // Content managers see the module but no assignments.
        $this->actingAsFresh($manager)->getJson($this->orgUrl($org, "modules/{$module}"))->assertOk()->assertJsonPath('data.open_assignments', null)
            ->assertJsonPath('data.added_by', $manager->full_name);

        $mentor = $this->mentor();
        [$mentee, $through] = $this->mentee($mentor, $org);
        [, $direct] = $this->mentee($mentor);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$through->id}/modules", ['module_id' => $module])->assertNotFound();
        $this->affiliate($org, $mentor);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$through->id}/library-options")->assertJsonPath('data.modules.0.id', $module);
        $this->actingAsFresh($mentor)->getJson("/api/v1/mentorship/mentorships/{$direct->id}/library-options")->assertJsonPath('data.modules', []);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$direct->id}/modules", ['module_id' => $module])
            ->assertUnprocessable()->assertJsonValidationErrors('mentorship_id');
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$through->id}/modules", ['module_id' => $module])->assertCreated()
            ->assertJsonPath('data.modules.0.from_organisation', true);
        // The mentor cannot edit the organisation's module.
        $this->actingAsFresh($mentor)->putJson("/api/v1/mentorship/modules/{$module}", ['title' => 'Changed'])->assertNotFound();

        // The mentee reads the organisation's file through the resource item, while the assignment lasts.
        $assignment = $this->assignmentId($module, $through);
        $url = $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/module-assignments/{$assignment}/items/{$this->item($module, 'resource')}/download")
            ->assertOk()->json('data.url');
        $this->actingAsFresh($mentee)->get($url)->assertOk();

        // Archived by the organisation: no new assignments, current ones carry on.
        $this->actingAsFresh($manager)->postJson($this->orgUrl($org, "modules/{$module}/archive"))->assertOk();
        [, $through2] = $this->mentee($mentor, $org);
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$through2->id}/modules", ['module_id' => $module])->assertUnprocessable();
        $this->actingAsFresh($mentee)->get($url)->assertOk();

        // The mentorship ends: the assignment ends with it (N6), and the file stops being readable.
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/mentorships/{$through->id}/end", ['note' => 'Thank you'])->assertOk();
        $this->assertSame('mentorship_ended', MentorshipModuleAssignment::findOrFail($assignment)->withdraw_kind);
        $this->actingAsFresh($mentee)->get($url)->assertNotFound();
    }

    /* Database guards -------------------------------------------------------------------------- */

    public function test_the_database_keeps_one_owner_and_same_owner_resources(): void
    {
        [$org] = $this->organisation();
        $mentor = $this->mentor();
        $refused = function (callable $insert): void {
            try {
                DB::transaction($insert);
                $this->fail('The database accepted a refused change.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        };
        $doc = fn (array $extra) => DB::table('documents')->insert($extra + ['id' => (string) Str::uuid7(), 'purpose' => 'mentorship', 'original_name' => 'a.pdf',
            'extension' => 'pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('a', 64), 'storage_key' => 'x/'.Str::random(8),
            'scan_status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        // A document has one owner; an organisation owns only mentorship files.
        $refused(fn () => $doc(['user_id' => $mentor->id, 'organisation_id' => $org->id]));
        $refused(fn () => $doc(['organisation_id' => $org->id, 'purpose' => 'evidence']));
        $refused(fn () => $doc([]));
        // A material and a module have exactly one owner.
        $material = fn (array $owner) => DB::table('mentorship_materials')->insert($owner + ['id' => (string) Str::uuid7(), 'kind' => 'link', 'title' => 'A link',
            'usage' => 'own', 'status' => 'active', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $refused(fn () => $material(['owner_user_id' => $mentor->id, 'owner_organisation_id' => $org->id]));
        $refused(fn () => $material([]));
        $refused(fn () => DB::table('mentorship_modules')->insert(['id' => (string) Str::uuid7(), 'title' => 'Nobody\'s', 'status' => 'draft', 'revision' => 1,
            'created_at' => now(), 'updated_at' => now()]));

        // A resource item uses only its module owner's item; a person's file cannot become an organisation's version.
        $orgMaterial = MentorshipMaterial::create(['owner_organisation_id' => $org->id, 'kind' => 'link', 'title' => 'Org link', 'usage' => 'own', 'status' => 'active', 'version' => 1]);
        $module = MentorshipModule::create(['owner_user_id' => $mentor->id, 'title' => 'Mine', 'status' => 'draft', 'revision' => 1]);
        $refused(fn () => MentorshipModuleItem::create(['module_id' => $module->id, 'position' => 1, 'kind' => 'resource', 'title' => 'Not mine', 'material_id' => $orgMaterial->id]));
        $refused(fn () => MentorshipModuleItem::create(['module_id' => $module->id, 'position' => 1, 'kind' => 'topic', 'title' => 'Topic with a file', 'material_id' => $orgMaterial->id]));
        $personal = $this->document($mentor, ['purpose' => 'mentorship']);
        $refused(fn () => MentorshipMaterialVersion::create(['material_id' => $orgMaterial->id, 'version' => 2, 'document_id' => $personal->id, 'actor_id' => $mentor->id]));

        // Items of a module that was ever published are archived, never deleted; one open assignment per mentorship.
        $item = MentorshipModuleItem::create(['module_id' => $module->id, 'position' => 1, 'kind' => 'topic', 'title' => 'Kept']);
        $module->forceFill(['status' => 'published', 'published_at' => now()])->save();
        $refused(fn () => DB::table('mentorship_module_items')->where('id', $item->id)->delete());
        [, $m] = $this->mentee($mentor);
        MentorshipModuleAssignment::create(['module_id' => $module->id, 'mentorship_id' => $m->id, 'assigned_by' => $mentor->id, 'assigned_at' => now()]);
        $refused(fn () => MentorshipModuleAssignment::create(['module_id' => $module->id, 'mentorship_id' => $m->id, 'assigned_by' => $mentor->id, 'assigned_at' => now()]));
        // A shared answer needs an answer.
        $a = MentorshipModuleAssignment::sole();
        $refused(fn () => MentorshipModuleItemProgress::create(['assignment_id' => $a->id, 'item_id' => $item->id, 'mentee_id' => $m->mentee_id,
            'answer_shared' => true, 'shared_at' => now()]));
        // Deleting the owner still removes the module with its items.
        app(AccountDeletionService::class)->delete($mentor->fresh());
        $this->assertSame(0, MentorshipModule::count());
        $this->assertSame(0, MentorshipModuleItem::count());
    }

    /* Deletion and the data download ----------------------------------------------------------- */

    public function test_deletions_and_the_data_download_cover_modules_and_organisation_libraries(): void
    {
        [$org, $manager] = $this->organisation();
        $orgFile = (string) $this->orgFile($org, $manager)->json('data.id');
        $orgDoc = Document::findOrFail(MentorshipMaterialVersion::where('material_id', $orgFile)->value('document_id'));
        $orgModule = $this->publishedModule($manager, $orgFile, $this->orgUrl($org, ''));

        $mentor = $this->mentor();
        [$mentee, $m] = $this->mentee($mentor);
        $module = $this->publishedModule($mentor, $this->ownLink($mentor));
        $this->actingAsFresh($mentor)->postJson("/api/v1/mentorship/mentorships/{$m->id}/modules", ['module_id' => $module])->assertCreated();
        $assignment = $this->assignmentId($module, $m);
        $this->actingAsFresh($mentee)->postJson("/api/v1/mentorship/module-assignments/{$assignment}/items/{$this->item($module, 'reflection')}/done",
            ['answer' => 'Group interviews.'])->assertOk();

        $this->actingAsFresh($mentor)->getJson('/api/v1/me/data-export')->assertOk()
            ->assertJsonPath('mentorship.modules.0.title', 'Preparing for interviews')->assertJsonPath('mentorship.modules.0.items.2.kind', 'reflection')
            ->assertJsonPath('mentorship.mentorships.0.modules_assigned.0.my_progress', []);
        $this->actingAsFresh($mentee)->getJson('/api/v1/me/data-export')->assertOk()->assertJsonPath('mentorship.modules', [])
            ->assertJsonPath('mentorship.mentorships.0.modules_assigned.0.my_progress.0.answer', 'Group interviews.')
            ->assertJsonPath('mentorship.mentorships.0.modules_assigned.0.my_progress.0.answer_shared', false);

        // The mentee's progress and answers go with their account; the assignment ends with the mentorship.
        app(AccountDeletionService::class)->delete($mentee);
        $this->assertSame(0, MentorshipModuleItemProgress::count());
        $this->assertSame('mentorship_ended', MentorshipModuleAssignment::findOrFail($assignment)->withdraw_kind);
        // The mentor's modules go with theirs.
        app(AccountDeletionService::class)->delete($mentor->fresh());
        $this->assertNull(MentorshipModule::find($module));

        // A content manager leaving does not take the organisation's content: only who added it is cleared.
        $second = $this->user('employer');
        $member = OrganisationMember::create(['organisation_id' => $org->id, 'user_id' => $second->id, 'role' => 'owner', 'joined_at' => now()]);
        Key::create(['organisation_member_id' => $member->id, 'permission' => Key::CONTENT_MANAGER, 'granted_by' => $manager->id, 'granted_at' => now()]);
        app(AccountDeletionService::class)->delete($manager->fresh());
        $this->assertNull(MentorshipMaterial::findOrFail($orgFile)->created_by);
        $this->assertNull(MentorshipModule::findOrFail($orgModule)->created_by);
        $this->assertNull($orgDoc->fresh()->uploaded_by);
        $this->assertNull($orgDoc->fresh()->deleted_at);
        $this->assertTrue($this->disk()->exists($orgDoc->storage_key));
        $this->actingAsFresh($second)->getJson($this->orgUrl($org, "library/{$orgFile}"))->assertOk()->assertJsonPath('data.added_by', null);

        // Deleting the organisation: its content goes, its files become tombstones and the stored files are removed.
        app(Organisations::class)->delete($second->fresh(), $org->fresh());
        $this->assertSame(0, MentorshipMaterial::count());
        $this->assertSame(0, MentorshipModule::count());
        $tomb = $orgDoc->fresh();
        $this->assertNotNull($tomb->deleted_at);
        $this->assertNull($tomb->organisation_id);
        $this->assertNull($tomb->original_name);
        $this->assertNull($tomb->sha256);
        $this->assertFalse($this->disk()->exists($orgDoc->storage_key));
    }

    public function test_deleting_the_last_owners_account_removes_the_organisation_and_its_library_files(): void
    {
        [$org, $manager] = $this->organisation();
        $this->orgFile($org, $manager)->assertCreated();
        $doc = Document::where('organisation_id', $org->id)->sole();

        app(AccountDeletionService::class)->delete($manager->fresh());
        $this->assertNull(Organisation::find($org->id));
        $this->assertNotNull($doc->fresh()->deleted_at);
        $this->assertNull($doc->fresh()->organisation_id);
        $this->assertFalse($this->disk()->exists($doc->storage_key));

        // The orphan sweep also covers organisation keys.
        $stray = 'organisations/'.Str::uuid().'/documents/'.Str::uuid();
        $this->disk()->put($stray, 'left over');
        $this->travel(2)->hours();
        $this->artisan('ytp:documents-purge-orphans')->assertSuccessful();
        $this->assertFalse($this->disk()->exists($stray));
    }
}
