<?php

namespace Tests\Feature\Cvs;

use App\Models\User;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Services\CvService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Talent\TalentTestCase;

/**
 * The database enforces CV immutability and limits (migration 700100, D-041, D-090), so a bug
 * or a direct query cannot rewrite a saved version or reuse a number.
 */
class CvDatabaseGuardTest extends TalentTestCase
{
    private function refused(string $expected, callable $statement): void
    {
        try {
            DB::transaction(fn () => $statement());
            $this->fail("Expected the database to refuse this change with: {$expected}");
        } catch (QueryException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    private function cvWithVersion(User $user): Cv
    {
        $cv = app(CvService::class)->createBuilt($user, 'Main CV', 'classic');
        app(CvService::class)->saveVersion($user, $cv);

        return $cv->fresh();
    }

    /** @return array<string, array{string, mixed}> */
    public static function versionColumns(): array
    {
        return [
            'cv_id' => ['cv_id', null],
            'user_id' => ['user_id', null],
            'version_number' => ['version_number', 99],
            'content' => ['content', '{"rewritten": true}'],
            'document_id' => ['document_id', null],
            'source' => ['source', 'duplicated'],
            'created_at' => ['created_at', '2020-01-01 00:00:00+00'],
        ];
    }

    #[DataProvider('versionColumns')]
    public function test_every_column_of_a_saved_version_is_immutable(string $column, mixed $value): void
    {
        $user = $this->youth();
        $cv = $this->cvWithVersion($user);
        $value ??= match ($column) {
            'cv_id' => $this->cvWithVersion($user)->id,
            'user_id' => $this->youth()->id,
            'document_id' => (string) Str::uuid7(),
        };

        $this->refused('A saved CV version cannot be changed (D-041).', fn () => DB::table('cv_versions')->where('cv_id', $cv->id)->update([$column => $value]));
        $this->refused('CV versions cannot be truncated (D-041).', fn () => DB::statement('TRUNCATE cv_versions CASCADE'));
    }

    public function test_numbers_are_assigned_in_order_and_never_reused(): void
    {
        $user = $this->youth();
        $cv = $this->cvWithVersion($user);
        $row = fn (int $n) => [
            'id' => (string) Str::uuid7(), 'cv_id' => $cv->id, 'user_id' => $user->id, 'version_number' => $n,
            'content' => '{}', 'content_sha256' => str_repeat('a', 64), 'source' => 'built',
        ];

        $this->refused('CV version 1 is not the next number (2)', fn () => DB::table('cv_versions')->insert($row(1)));
        $this->refused('CV version 5 is not the next number (2)', fn () => DB::table('cv_versions')->insert($row(5)));
        DB::table('cv_versions')->where('cv_id', $cv->id)->delete();
        $this->refused('CV version 1 is not the next number (2)', fn () => DB::table('cv_versions')->insert($row(1)));
        DB::table('cv_versions')->insert($row(2));
        $this->assertSame(3, $cv->fresh()->next_version_number);
        $this->refused('CV version numbers are never reused (D-041).', fn () => DB::table('cvs')->where('id', $cv->id)->update(['next_version_number' => 1]));
    }

    public function test_versions_belong_to_the_cv_owner_and_built_cvs_hold_no_uploads(): void
    {
        $user = $this->youth();
        $cv = $this->cvWithVersion($user);
        $this->refused("A CV version must belong to the CV's owner.", fn () => DB::table('cv_versions')->insert([
            'id' => (string) Str::uuid7(), 'cv_id' => $cv->id, 'user_id' => $this->youth()->id, 'version_number' => 2,
            'content' => '{}', 'content_sha256' => str_repeat('a', 64), 'source' => 'built',
        ]));
        $this->refused('Uploaded CVs hold uploaded versions only.', fn () => DB::table('cv_versions')->insert([
            'id' => (string) Str::uuid7(), 'cv_id' => $cv->id, 'user_id' => $user->id, 'version_number' => 2,
            'content' => '{}', 'content_sha256' => str_repeat('a', 64), 'source' => 'uploaded', 'document_id' => null,
        ]));
        $this->refused("A CV's owner and kind cannot change.", fn () => DB::table('cvs')->where('id', $cv->id)->update(['user_id' => $this->youth()->id]));
    }

    public function test_at_most_ten_cvs_per_user_in_the_database(): void
    {
        $user = $this->youth();
        $insert = fn () => DB::table('cvs')->insert([
            'id' => (string) Str::uuid7(), 'user_id' => $user->id, 'title' => 'CV', 'kind' => 'built', 'template' => 'classic',
            'draft' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        for ($i = 0; $i < 10; $i++) {
            $insert();
        }
        $this->refused('A user can have at most 10 CVs (D-090).', $insert);
    }

    public function test_the_primary_pointer_is_owner_only_and_cleared_with_its_version(): void
    {
        $user = $this->youth();
        $cv = $this->cvWithVersion($user);
        $version = DB::table('cv_versions')->where('cv_id', $cv->id)->value('id');
        $this->refused('violates foreign key constraint "talent_primary_cv_cv_version_id_user_id_foreign"',
            fn () => DB::table('talent_primary_cv')->insert(['user_id' => $this->youth()->id, 'cv_version_id' => $version]));

        DB::table('talent_primary_cv')->insert(['user_id' => $user->id, 'cv_version_id' => $version]);
        DB::table('cv_versions')->where('id', $version)->delete();
        $this->assertSame(0, DB::table('talent_primary_cv')->count());
    }
}
