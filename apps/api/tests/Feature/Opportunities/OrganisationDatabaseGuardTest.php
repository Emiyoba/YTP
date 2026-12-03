<?php

namespace Tests\Feature\Opportunities;

use App\Models\User;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationInvitation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Documents\DocumentsTestCase;

/** M3.1 database guards (migration 900100): they hold even if the API is bypassed. */
class OrganisationDatabaseGuardTest extends DocumentsTestCase
{
    private function organisation(User $owner, string $name = 'Guard Ltd'): Organisation
    {
        $organisation = Organisation::create(['name' => $name, 'type' => 'company', 'contact_email' => 'a@example.org']);
        OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]);

        return $organisation;
    }

    private function refused(callable $statement, string $message): void
    {
        try {
            DB::transaction($statement);
            $this->fail("Allowed, expected: {$message}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_the_last_owner_cannot_be_removed_or_demoted_but_the_organisation_can_be_deleted(): void
    {
        $owner = User::factory()->withRoles('employer')->create();
        $organisation = $this->organisation($owner);
        $this->refused(fn () => DB::table('organisation_members')->where('organisation_id', $organisation->id)->delete(), 'An organisation must keep at least one owner');
        $this->refused(fn () => DB::table('organisation_members')->where('organisation_id', $organisation->id)->update(['role' => 'recruiter']), 'An organisation must keep at least one owner');
        $recruiter = User::factory()->withRoles('employer')->create();
        OrganisationMember::create(['organisation_id' => $organisation->id, 'user_id' => $recruiter->id, 'role' => 'recruiter', 'joined_at' => now()]);
        $this->refused(fn () => DB::table('organisation_members')->where('user_id', $recruiter->id)->update(['role' => 'admin']), 'organisation_members_role_check');

        DB::table('organisations')->where('id', $organisation->id)->delete();
        $this->assertSame(0, OrganisationMember::count(), 'Members go with the organisation');
    }

    public function test_a_person_cannot_belong_to_more_than_three_organisations(): void
    {
        $owner = User::factory()->withRoles('employer')->create();
        foreach (['A Ltd', 'B Ltd', 'C Ltd'] as $name) {
            $this->organisation($owner, $name);
        }
        $fourth = Organisation::create(['name' => 'D Ltd', 'type' => 'company', 'contact_email' => 'a@example.org']);
        $this->refused(fn () => OrganisationMember::create(['organisation_id' => $fourth->id, 'user_id' => $owner->id, 'role' => 'owner', 'joined_at' => now()]),
            'A person can belong to at most 3 organisations');
    }

    public function test_organisation_and_invitation_checks(): void
    {
        $owner = User::factory()->withRoles('employer')->create();
        $this->refused(fn () => Organisation::create(['name' => 'X', 'type' => 'company', 'contact_email' => 'a@example.org']), 'organisations_name_check');
        $this->refused(fn () => Organisation::create(['name' => 'Coop Ltd', 'type' => 'cooperative', 'contact_email' => 'a@example.org']), 'organisations_type_check');
        $this->refused(fn () => Organisation::create(['name' => 'Web Ltd', 'type' => 'company', 'contact_email' => 'a@example.org', 'website' => 'http://web.example']), 'organisations_website_check');

        $organisation = $this->organisation($owner);
        $invite = fn (array $extra = []) => OrganisationInvitation::create($extra + ['organisation_id' => $organisation->id, 'email' => 'p@example.org', 'role' => 'recruiter', 'expires_at' => now()->addDay()]);
        $this->refused(fn () => $invite(['email' => 'P@example.org']), 'organisation_invitations_email_check');
        $invite();
        $this->refused(fn () => $invite(), 'organisation_invitations_open_unique');
        $this->refused(fn () => $invite(['email' => 'q@example.org', 'accepted_at' => now(), 'revoked_at' => now()]), 'organisation_invitations_outcome_check');
    }

    public function test_organisation_logos_are_png_or_jpg_documents_only(): void
    {
        $owner = User::factory()->withRoles('employer')->create();
        $logo = $this->document($owner, ['purpose' => 'organisation_logo', 'extension' => 'png', 'mime_type' => 'image/png', 'original_name' => 'logo.png'], $this->pngBytes());
        $this->assertSame('organisation_logo', $logo->purpose);
        $this->refused(fn () => $this->document($owner, ['purpose' => 'organisation_logo']), 'documents_check_2');
        $this->refused(fn () => $this->document($owner, ['purpose' => 'payslip']), 'documents_check_0');
    }
}
