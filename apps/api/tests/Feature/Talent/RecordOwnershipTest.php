<?php

namespace Tests\Feature\Talent;

use App\Models\User;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentLink;
use App\Modules\Talent\Models\TalentProject;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/** Ownership / IDOR suite for education and certifications (criterion 5). */
class RecordOwnershipTest extends TalentTestCase
{
    /** @return array<string, array{string, class-string, array<string, mixed>}> */
    public static function collections(): array
    {
        return [
            'education' => ['education', TalentEducation::class, [
                'level' => 'diploma', 'institution_name' => 'Evelyn Hone College', 'qualification' => 'Diploma in Journalism',
                'start_date' => '2020-01', 'end_date' => '2022-01', 'status' => 'completed',
            ]],
            'certifications' => ['certifications', TalentCertification::class, ['name' => 'First Aid', 'issuer' => 'Red Cross']],
            'experiences' => ['experiences', TalentExperience::class, [
                'type' => 'informal', 'title' => 'Tailoring', 'organisation' => 'Self-employed',
                'start_date' => '2021-03', 'end_date' => null, 'is_current' => true,
            ]],
            'projects' => ['projects', TalentProject::class, ['type' => 'practical', 'title' => 'Solar dryer', 'url' => 'https://example.org/dryer']],
            'links' => ['links', TalentLink::class, ['kind' => 'portfolio', 'label' => 'Portfolio', 'url' => 'https://example.org/me']],
        ];
    }

    #[DataProvider('collections')]
    public function test_another_users_records_cannot_be_read_changed_deleted_or_reordered(string $path, string $model, array $payload): void
    {
        $owner = $this->youth();
        $id = $this->actingAs($owner)->postJson("/api/v1/me/talent/{$path}", $payload)->assertCreated()->json('data.id');
        $before = $model::findOrFail($id)->toArray();

        $intruder = $this->youth();
        $this->actingAsFresh($intruder);
        $this->getJson("/api/v1/me/talent/{$path}")->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson("/api/v1/me/talent/{$path}/{$id}", $payload)->assertNotFound();
        $this->deleteJson("/api/v1/me/talent/{$path}/{$id}")->assertNotFound();
        $this->putJson("/api/v1/me/talent/{$path}/order", ['ids' => [$id]])->assertUnprocessable();

        $this->assertEquals($before, $model::findOrFail($id)->toArray(), 'Owner data must be unchanged');
    }

    #[DataProvider('collections')]
    public function test_unknown_and_malformed_ids_return_404(string $path, string $model, array $payload): void
    {
        $this->actingAs($this->youth());
        $this->patchJson("/api/v1/me/talent/{$path}/not-a-uuid", $payload)->assertNotFound();
        $this->deleteJson("/api/v1/me/talent/{$path}/".Str::uuid())->assertNotFound();
    }

    #[DataProvider('collections')]
    public function test_guests_non_youth_unverified_and_suspended_users_are_refused(string $path, string $model, array $payload): void
    {
        $this->getJson("/api/v1/me/talent/{$path}")->assertUnauthorized();
        $this->postJson("/api/v1/me/talent/{$path}", $payload)->assertUnauthorized();

        foreach (['employer', 'client', 'mentor', 'training_partner', 'iaz_staff', 'iaz_admin', 'super_admin'] as $role) {
            $this->actingAsFresh($this->user($role));
            $this->getJson("/api/v1/me/talent/{$path}")->assertForbidden();
            $this->postJson("/api/v1/me/talent/{$path}", $payload)->assertForbidden();
        }

        $this->actingAsFresh(User::factory()->unverified()->withRoles('youth')->create());
        $this->postJson("/api/v1/me/talent/{$path}", $payload)->assertForbidden();

        $this->actingAsFresh(User::factory()->suspended()->withRoles('youth')->create());
        $this->getJson("/api/v1/me/talent/{$path}")->assertForbidden()->assertJsonPath('code', 'account_suspended');

        $this->assertSame(0, $model::count());
    }

    public function test_records_are_not_returned_by_any_other_endpoint(): void
    {
        $owner = $this->youth();
        $this->actingAs($owner)->postJson('/api/v1/me/talent/education', self::collections()['education'][2])->assertCreated();

        // The profile, privacy and admin endpoints do not expose education content.
        foreach (['/api/v1/me/talent-profile', '/api/v1/me/privacy', '/api/v1/me'] as $uri) {
            $this->assertStringNotContainsString('Evelyn Hone', $this->getJson($uri)->getContent(), $uri);
        }
        $this->actingAsFresh($this->user('super_admin'));
        $this->assertStringNotContainsString('Evelyn Hone', $this->getJson("/api/v1/admin/users/{$owner->id}")->getContent());
    }
}
