<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScannerUnavailable;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Models\OrganisationMember;
use App\Modules\Talent\Models\Province;
use Illuminate\Support\Str;
use Tests\Feature\Documents\DocumentsTestCase;

/**
 * M3.1 (D-102, M3_PLAN §M3.1): employer organisations. Only Employer role holders reach the
 * workspace; non-members get 404; owners manage the profile and logo; recruiters can only read.
 */
class OrganisationTest extends DocumentsTestCase
{
    private const URL = '/api/v1/employer/organisations';

    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => '*/*'];

    protected function employer(): User
    {
        return User::factory()->withRoles('employer')->create();
    }

    /** @return array<string, mixed> */
    protected function organisation(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Copperbelt Solar Ltd', 'type' => 'company', 'description' => 'Installs solar systems for schools and clinics.',
            'province_id' => Province::where('slug', 'copperbelt')->value('id'), 'town' => 'Kitwe',
            'website' => 'https://copperbelt-solar.example', 'contact_email' => 'Hiring@Copperbelt-Solar.example', 'contact_phone' => '+260 97 1234567',
        ], $overrides);
    }

    protected function create(User $owner, array $overrides = []): string
    {
        return $this->actingAs($owner)->postJson(self::URL, $this->organisation($overrides))->assertCreated()->json('data.id');
    }

    public function test_only_people_with_the_employer_role_reach_the_employer_workspace(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        foreach (['youth', 'client', 'iaz_staff', 'registry_officer'] as $role) {
            $this->actingAs(User::factory()->withRoles($role)->create())->getJson(self::URL)->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->withRoles('employer')->create())->getJson(self::URL)->assertForbidden();
        $this->actingAs($this->employer())->getJson(self::URL)->assertOk()->assertJsonPath('data', [])->assertJsonPath('limit', 3);
    }

    public function test_an_employer_creates_an_organisation_and_becomes_its_owner(): void
    {
        $owner = $this->employer();
        $this->actingAs($owner)->postJson(self::URL, [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'type', 'contact_email']);
        $this->actingAs($owner)->postJson(self::URL, $this->organisation(['type' => 'cooperative', 'website' => 'http://insecure.example', 'contact_phone' => 'call me']))
            ->assertUnprocessable()->assertJsonValidationErrors(['type', 'website', 'contact_phone']);

        $data = $this->actingAs($owner)->postJson(self::URL, $this->organisation(['name' => "  Copperbelt\u{0007} Solar Ltd  "]))->assertCreated()->json('data');
        $this->assertSame('Copperbelt Solar Ltd', $data['name'], 'Plain text: control characters and spaces trimmed');
        $this->assertSame('hiring@copperbelt-solar.example', $data['contact_email']);
        $this->assertSame(['owner', 'Copperbelt', null], [$data['my_role'], $data['province']['name'], $data['logo']]);
        $this->assertSame(OrganisationMember::OWNER, OrganisationMember::where('organisation_id', $data['id'])->where('user_id', $owner->id)->value('role'));
        $this->assertSame([$data['id']], array_column($this->actingAs($owner)->getJson(self::URL)->json('data'), 'id'));

        $audit = AuditLog::where('action', 'organisation.created')->sole();
        $this->assertEquals(['organisation_id' => $data['id'], 'type' => 'company'], $audit->metadata);
    }

    public function test_a_person_belongs_to_at_most_three_organisations(): void
    {
        $owner = $this->employer();
        foreach (['One Ltd', 'Two Ltd', 'Three Ltd'] as $name) {
            $this->create($owner, ['name' => $name]);
        }
        $this->actingAs($owner)->postJson(self::URL, $this->organisation(['name' => 'Four Ltd']))->assertUnprocessable()
            ->assertJsonPath('errors.limit.0', 'You can belong to at most 3 organisations.');
        $this->assertSame(3, Organisation::count());
    }

    public function test_members_read_owners_edit_and_others_cannot_tell_it_exists(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $recruiter = $this->employer();
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $stranger = $this->employer();

        $this->actingAs($stranger)->getJson(self::URL."/{$id}")->assertNotFound();
        $this->actingAs($stranger)->patchJson(self::URL."/{$id}", ['town' => 'Ndola'])->assertNotFound();
        $this->actingAs($stranger)->getJson(self::URL."/{$id}/members")->assertNotFound();
        $this->actingAs($recruiter)->getJson(self::URL."/{$id}")->assertOk()->assertJsonPath('data.my_role', 'recruiter');
        $this->actingAs($recruiter)->patchJson(self::URL."/{$id}", ['town' => 'Ndola'])->assertForbidden()
            ->assertJsonPath('message', 'Only an owner of this organisation can do this.');

        $this->actingAs($owner)->patchJson(self::URL."/{$id}", ['town' => 'Ndola', 'description' => null])->assertOk()
            ->assertJsonPath('data.town', 'Ndola')->assertJsonPath('data.description', null)->assertJsonPath('data.name', 'Copperbelt Solar Ltd');
        $this->assertEqualsCanonicalizing(['town', 'description'], AuditLog::where('action', 'organisation.updated')->sole()->metadata['fields']);
        $this->assertStringNotContainsString('Ndola', json_encode(AuditLog::all()->toArray()), 'Field names only, never values');
    }

    public function test_an_owner_deletes_the_organisation_after_typing_its_name(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        OrganisationInvitation::create(['organisation_id' => $id, 'email' => 'x@example.org', 'role' => 'recruiter', 'invited_by' => $owner->id, 'expires_at' => now()->addDay()]);

        $this->actingAs($owner)->deleteJson(self::URL."/{$id}", ['confirm_name' => 'copperbelt solar'])->assertUnprocessable()->assertJsonValidationErrors('confirm_name');
        $this->actingAs($owner)->deleteJson(self::URL."/{$id}", ['confirm_name' => 'Copperbelt Solar Ltd'])->assertNoContent();
        $this->assertSame([0, 0, 0], [Organisation::count(), OrganisationMember::count(), OrganisationInvitation::count()]);
        $this->assertSame($id, AuditLog::where('action', 'organisation.deleted')->sole()->metadata['organisation_id']);
    }

    public function test_the_logo_is_checked_before_it_is_shown_and_replacing_it_removes_the_old_one(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);

        $this->actingAs($owner)->post(self::URL."/{$id}/logo", ['file' => $this->file('logo.pdf', $this->pdfBytes())], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->useScanner(new ScannerUnavailable('down'));
        $logo = $this->actingAs($owner)->post(self::URL."/{$id}/logo", ['file' => $this->file('logo.png', $this->pngBytes())], ['Accept' => 'application/json'])
            ->assertStatus(202)->json('data.logo');
        $this->assertSame(['status' => 'failed', 'url' => null], $logo, 'Scanner down: could not be checked, never shown');
        $this->get("/api/v1/organisations/{$id}/logo", self::SPA)->assertNotFound();
        $first = Organisation::findOrFail($id)->logo_document_id;

        $this->useScanner(ScanResult::clean());
        $png = $this->pngBytes();
        $ready = $this->actingAs($owner)->post(self::URL."/{$id}/logo", ['file' => $this->file('logo.png', $png)], ['Accept' => 'application/json'])->json('data.logo');
        $this->assertSame('ready', $ready['status']);
        $this->assertNotNull(Document::findOrFail($first)->deleted_at, 'The previous logo is removed');

        $response = $this->get("/api/v1/organisations/{$id}/logo", self::SPA)->assertOk();
        $this->assertSame($png, $response->streamedContent());
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame("sandbox; default-src 'none'", $response->headers->get('Content-Security-Policy'));

        // Logos are not supporting documents: they never appear in the Documents tab.
        $this->assertSame(0, Document::where('user_id', $owner->id)->where('purpose', 'evidence')->count());

        $recruiter = $this->employer();
        OrganisationMember::create(['organisation_id' => $id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->actingAs($recruiter)->deleteJson(self::URL."/{$id}/logo")->assertForbidden();
        $this->actingAs($owner)->deleteJson(self::URL."/{$id}/logo")->assertOk()->assertJsonPath('data.logo', null);
        $this->app['auth']->forgetGuards();
        $this->get("/api/v1/organisations/{$id}/logo", self::SPA)->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'organisation.logo_removed')->count());
    }

    public function test_a_ready_logo_is_public_to_signed_out_visitors(): void
    {
        $owner = $this->employer();
        $id = $this->create($owner);
        $this->actingAs($owner)->post(self::URL."/{$id}/logo", ['file' => $this->file('logo.jpg', $this->jpgBytes())], ['Accept' => 'application/json'])->assertStatus(202);
        $this->app['auth']->forgetGuards();
        $this->get("/api/v1/organisations/{$id}/logo", self::SPA)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/api/v1/organisations/'.Str::uuid().'/logo', self::SPA)->assertNotFound();
    }
}
