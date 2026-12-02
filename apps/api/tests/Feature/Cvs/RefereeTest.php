<?php

namespace Tests\Feature\Cvs;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Talent\Models\TalentReferee;
use Tests\Feature\Talent\TalentTestCase;

/**
 * Referees (M2 Stage 7.6, D-096): optional, at most five, owner-only, each with a name and a phone
 * number or email, saved only after the youth confirms the referee's permission. A CV shows the
 * referees it selects, or "References available on request" instead of names.
 */
class RefereeTest extends TalentTestCase
{
    private const URL = '/api/v1/me/talent/referees';

    /** @return array<string, mixed> */
    private function referee(array $overrides = []): array
    {
        return array_replace([
            'full_name' => 'Mrs Mutale Banda', 'job_title' => 'Head of IT', 'organisation' => 'ZESCO',
            'relationship' => 'Internship supervisor', 'phone' => '+260 97 7654321', 'email' => 'm.banda@example.org', 'permission' => true,
        ], $overrides);
    }

    public function test_a_referee_is_saved_only_with_permission_and_a_way_to_reach_them(): void
    {
        $user = $this->youth();
        $this->actingAs($user)->getJson(self::URL)->assertOk()->assertJsonPath('data', [])->assertJsonPath('limit', 5);

        $this->actingAs($user)->postJson(self::URL, $this->referee(['permission' => false]))->assertUnprocessable()
            ->assertJsonPath('errors.permission.0', 'Confirm that this person agreed to be your referee and to their details being shared.');
        $this->actingAs($user)->postJson(self::URL, $this->referee(['phone' => null, 'email' => null]))->assertUnprocessable()
            ->assertJsonPath('errors.phone.0', 'Add a phone number or an email address for this referee.');
        $this->actingAs($user)->postJson(self::URL, $this->referee(['email' => 'not-an-email', 'phone' => 'abc']))->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'phone']);
        $this->assertSame(0, TalentReferee::count());

        $id = $this->actingAs($user)->postJson(self::URL, $this->referee(['email' => null]))->assertCreated()
            ->assertJsonPath('data.full_name', 'Mrs Mutale Banda')->assertJsonPath('data.email', null)->json('data.id');
        $this->assertNotNull(TalentReferee::findOrFail($id)->permission_confirmed_at);

        // A change needs the permission confirmed again.
        $this->actingAs($user)->patchJson(self::URL."/{$id}", ['job_title' => 'IT Manager'])->assertUnprocessable()->assertJsonValidationErrors('permission');
        $this->actingAs($user)->patchJson(self::URL."/{$id}", ['job_title' => 'IT Manager', 'permission' => true])->assertOk()
            ->assertJsonPath('data.job_title', 'IT Manager')->assertJsonPath('data.phone', '+260 97 7654321');

        $added = AuditLog::where('action', 'talent.referee_added')->sole()->metadata;
        $this->assertSame(['record_id' => $id], $added);
        $this->assertStringNotContainsString('Banda', json_encode(AuditLog::all()->toArray()), 'Audit entries carry ids and field names only.');
    }

    public function test_at_most_five_referees_and_they_are_optional_for_completion(): void
    {
        $user = $this->youth();
        $before = $this->actingAs($user)->getJson('/api/v1/me/talent/completeness')->json();
        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($user)->postJson(self::URL, $this->referee(['full_name' => "Referee {$i}"]))->assertCreated();
        }
        $this->actingAs($user)->postJson(self::URL, $this->referee(['full_name' => 'Referee 6']))->assertUnprocessable()
            ->assertJsonPath('errors.limit.0', 'You can add up to 5 records here.');
        $this->assertEquals($before, $this->actingAs($user)->getJson('/api/v1/me/talent/completeness')->json(), 'Referees do not change profile completion.');
    }

    public function test_referees_are_owner_only(): void
    {
        $owner = $this->youth();
        $id = $this->actingAs($owner)->postJson(self::URL, $this->referee())->json('data.id');
        $other = $this->youth();

        $this->assertSame([], $this->actingAs($other)->getJson(self::URL)->json('data'));
        $this->actingAs($other)->patchJson(self::URL."/{$id}", ['full_name' => 'Changed', 'permission' => true])->assertNotFound();
        $this->actingAs($other)->deleteJson(self::URL."/{$id}")->assertNotFound();
        $this->actingAs($owner)->deleteJson(self::URL.'/not-a-uuid')->assertNotFound();
        $this->assertSame('Mrs Mutale Banda', TalentReferee::findOrFail($id)->full_name);

        app(AccountDeletionService::class)->delete($owner);
        $this->assertSame(0, TalentReferee::count(), 'Referees go with the account.');
    }

    private function cvWithReferees(User $user): string
    {
        foreach (['Mrs Mutale Banda', 'Mr Bwalya Phiri'] as $name) {
            $this->actingAs($user)->postJson(self::URL, $this->referee(['full_name' => $name]))->assertCreated();
        }

        return $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Main CV', 'template' => 'classic'])->json('data.id');
    }

    public function test_a_cv_shows_the_selected_referees_or_references_on_request(): void
    {
        $user = $this->youth();
        $id = $this->cvWithReferees($user);
        $phiri = TalentReferee::where('full_name', 'Mr Bwalya Phiri')->value('id');

        $referees = fn () => collect($this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/preview")->json('data.sections'))->firstWhere('key', 'referees');
        $this->assertSame(['Mrs Mutale Banda', 'Mr Bwalya Phiri'], array_column($referees()['items'], 'name'));

        $draft = $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}")->json('data.draft');
        $draft['sections'][7]['exclude'] = [$phiri];
        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => $draft])->assertOk();
        $this->assertSame(['Mrs Mutale Banda'], array_column($referees()['items'], 'name'));

        $draft['references_on_request'] = true;
        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => $draft])->assertOk();
        $this->assertSame(['key' => 'referees', 'title' => 'Referees', 'on_request' => true, 'items' => []], $referees());

        $draft['sections'][7]['include'] = false;
        $this->actingAs($user)->patchJson("/api/v1/me/cvs/{$id}", ['draft' => $draft])->assertOk();
        $this->assertNull($referees(), 'Referees are optional: a CV can leave them out entirely.');
    }

    public function test_referees_render_in_the_pdf_and_saved_versions_keep_them(): void
    {
        $user = $this->youth();
        $id = $this->cvWithReferees($user);
        $content = $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated()->json('data.content');

        TalentReferee::query()->update(['full_name' => 'Renamed']);
        $this->assertSame($content, $this->actingAs($user)->getJson("/api/v1/me/cvs/{$id}/versions/1")->json('data.content'));

        $html = app(CvPdfRenderer::class)->html($content);
        $this->assertStringContainsString('Mrs Mutale Banda', $html);
        $this->assertStringContainsString('Head of IT · ZESCO · Internship supervisor', $html);
        $onRequest = app(CvPdfRenderer::class)->html(['contact' => ['name' => 'X'], 'sections' => [['key' => 'referees', 'title' => 'Referees', 'on_request' => true, 'items' => []]]] + $content);
        $this->assertStringContainsString('References available on request.', $onRequest);
        $this->assertStringStartsWith('%PDF-', app(CvPdfRenderer::class)->pdf($content));
    }
}
