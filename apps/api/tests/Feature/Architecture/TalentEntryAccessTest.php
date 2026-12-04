<?php

namespace Tests\Feature\Architecture;

use App\Modules\Talent\Http\Controllers\OwnerAppealController;
use App\Modules\Talent\Http\Controllers\TalentLanguageController;
use App\Modules\Talent\Http\Controllers\TalentSkillController;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Opportunities\TalentDiscoveryTest;
use Tests\Feature\Registry\DataExportTest;
use Tests\Feature\Talent\CatalogueReviewTest;
use Tests\Feature\Talent\Moderation\AppealsModerationApiTest;
use Tests\Feature\Talent\Moderation\AppealsOwnerApiTest;
use Tests\Feature\Talent\Moderation\RekeyAndKeyHealthTest;
use Tests\Feature\Talent\Moderation\VisibilityAndLifecycleTest;
use Tests\Feature\Talent\SkillsLanguagesOwnershipTest;
use Tests\Feature\Talent\TalentLanguagesApiTest;
use Tests\Feature\Talent\TalentSkillsApiTest;
use Tests\TestCase;

/**
 * Checkpoint 4.3 (M2_PLAN §1c, D-077): every class that reads talent skills or
 * languages must either use TalentContentVisibility::visibleToOthers() or be
 * listed below as an EXPLICIT, JUSTIFIED, class-level exception. There are no
 * folder or wildcard exclusions. Each exception names the behavioural test that
 * proves it never exposes entries to third parties. A new third-party path
 * (Stage 7 CVs, Stage 8 registry, M3 discovery) must use the filter and add its
 * own behavioural test; adding to this list is a visible change in review.
 */
class TalentEntryAccessTest extends TestCase
{
    /** relative path => [justification, behavioural test class] */
    private const EXCEPTIONS = [
        'app/Modules/Talent/Models/TalentSkill.php' => ['The model itself.', TalentSkillsApiTest::class],
        'app/Modules/Talent/Models/TalentLanguage.php' => ['The model itself.', TalentLanguagesApiTest::class],
        'app/Modules/Talent/Http/Controllers/TalentSkillController.php' => ["Owner-scoped me/* routes: only the signed-in user's own entries.", SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Http/Controllers/TalentLanguageController.php' => ["Owner-scoped me/* routes: only the signed-in user's own entries.", SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Http/Requests/SaveTalentSkillRequest.php' => ['Validates the owner\'s own entry (404 for others before validation).', SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Http/Requests/SaveTalentLanguageRequest.php' => ['Validates the owner\'s own entry (404 for others before validation).', SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Http/Resources/TalentSkillResource.php' => ['Serialises the owner\'s own entries only (used by owner controllers).', SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Http/Resources/TalentLanguageResource.php' => ['Serialises the owner\'s own entries only (used by owner controllers).', SkillsLanguagesOwnershipTest::class],
        'app/Modules/Talent/Services/DataExport.php' => ["The owner's own data export (me/data-export): only the signed-in user's own entries, through the owner serialisers.", DataExportTest::class],
        'app/Modules/Talent/Services/CatalogueReview.php' => ['Aggregated counts of normalised wording only; never users or entries.', CatalogueReviewTest::class],
        'app/Modules/Talent/Http/Controllers/OwnerAppealController.php' => ["Owner-scoped me/* routes: looks up only the signed-in user's own entry to appeal it.", AppealsOwnerApiTest::class],
        'app/Modules/Talent/Moderation/Services/ModerationAppeals.php' => ['Reads one entry by id to check eligibility and the exact wording; returns appeal snapshots only, never profile content.', AppealsModerationApiTest::class],
        'app/Modules/Talent/Moderation/Console/RekeyModerationExceptions.php' => ['Maintenance command: verifies wording against stored HMACs; outputs counts and ids only.', RekeyAndKeyHealthTest::class],
        'app/Modules/Talent/Moderation/Services/TalentContentVisibility.php' => ['The mandatory filter itself.', VisibilityAndLifecycleTest::class],
        // M3.7 (D-112): entries are SHOWN only through CvSnapshotBuilder (visibleToOthers()). The SQL
        // search MATCH is stricter than the filter: custom wording with an active restriction never
        // matches, even with an exception, so a search cannot reveal hidden wording.
        'app/Modules/Opportunities/Services/TalentDiscovery.php' => ['Search matching only (fail closed on restricted wording); entries are shown through visibleToOthers().', TalentDiscoveryTest::class],
    ];

    /** Owner-scoped controllers: every route they serve must be a me/* route. */
    private const OWNER_CONTROLLERS = [
        OwnerAppealController::class,
        TalentSkillController::class,
        TalentLanguageController::class,
    ];

    private const PATTERN = '/\b(TalentSkill|TalentLanguage)\b(?![A-Za-z])|[\'"]talent_(skills|languages)[\'"]/';

    public function test_every_reader_uses_the_filter_or_is_an_explicit_justified_exception(): void
    {
        $violations = [];
        foreach ($this->phpFiles(base_path('app')) as $path) {
            $relative = str_replace('\\', '/', substr($path, strlen(base_path()) + 1));
            $source = (string) file_get_contents($path);
            if (! preg_match(self::PATTERN, $source)) {
                continue;
            }
            if (array_key_exists($relative, self::EXCEPTIONS) || str_contains($source, 'visibleToOthers(')) {
                continue;
            }
            $violations[] = $relative;
        }

        $this->assertSame([], $violations, 'These classes read talent skills or languages without TalentContentVisibility::visibleToOthers() and are not explicit exceptions.');
    }

    public function test_every_exception_is_a_real_file_with_a_justification_and_an_existing_behavioural_test(): void
    {
        foreach (self::EXCEPTIONS as $relative => [$justification, $test]) {
            $this->assertFileExists(base_path($relative), $relative);
            $this->assertNotSame('', trim($justification), $relative);
            $this->assertTrue(class_exists($test), "{$relative}: behavioural test {$test} is missing");
            $this->assertMatchesRegularExpression(self::PATTERN, (string) file_get_contents(base_path($relative)), "{$relative} no longer reads entries: remove the exception");
        }
        foreach (array_keys(self::EXCEPTIONS) as $relative) {
            $this->assertStringNotContainsString('*', $relative, 'no wildcard exceptions');
            $this->assertStringEndsWith('.php', $relative, 'class-level exceptions only, never folders');
        }
    }

    public function test_owner_controllers_serve_only_owner_routes(): void
    {
        $served = 0;
        foreach (Route::getRoutes() as $route) {
            $controller = $route->getControllerClass();
            if (in_array($controller, self::OWNER_CONTROLLERS, true)) {
                $served++;
                $this->assertStringStartsWith('api/v1/me/', $route->uri(), "{$controller} must only serve owner (me/*) routes");
            }
        }
        $this->assertGreaterThan(0, $served);
    }

    public function test_no_moderation_route_returns_profile_entries(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/admin/moderation')) {
                $source = (string) file_get_contents((new \ReflectionClass($route->getControllerClass()))->getFileName());
                $this->assertDoesNotMatchRegularExpression(self::PATTERN, $source, $route->uri());
            }
        }
    }

    /** @return list<string> */
    private function phpFiles(string $dir): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
