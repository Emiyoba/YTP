<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Scanning\ScanResult;
use App\Modules\Identity\Services\AccountDeletionService;
use App\Modules\Learning\Models\LearningCategory;
use App\Modules\Learning\Models\LearningCourse;
use App\Modules\Learning\Models\LearningCourseInstructor;
use App\Modules\Learning\Models\LearningCourseVersion;
use App\Modules\Learning\Models\LearningItem;
use App\Modules\Learning\Models\LearningLesson;
use App\Modules\Learning\Models\LearningModule;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Models\LearningVideoHost;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Learning\Services\LearningKeys;
use App\Modules\Mentorship\Models\OrganisationMemberPermission as Key;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Documents\DocumentsTestCase;

/** M8.3 (M8_3_PLAN, D-228): course authoring, structure, files, video and links, instructors, rights. */
class CourseAuthoringTest extends DocumentsTestCase
{
    private const API = '/api/v1/learning/authoring';

    private User $trainer;

    private User $owner;

    private User $manager;

    private User $instructor;

    private Organisation $org;

    private OrganisationMember $ownerMember;

    private OrganisationMember $managerMember;

    private OrganisationMember $instructorMember;

    private LearningProvider $orgProvider;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->trainer = $this->user('training_partner');
        $this->actingAsFresh($this->trainer)->postJson('/api/v1/learning/provider', ['public_name' => 'Mwila Phiri Training'])->assertCreated();

        $this->owner = $this->user('employer');
        $this->manager = $this->user('employer');
        $this->instructor = $this->user('employer');
        $this->org = Organisation::create(['name' => 'Kitwe Skills Trust', 'type' => 'ngo', 'contact_email' => 'trust@example.org']);
        DB::table('organisations')->where('id', $this->org->id)->update(['verification_status' => 'pending']);
        DB::table('organisations')->where('id', $this->org->id)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addMonths(12)]);
        $this->ownerMember = $this->member($this->owner, 'owner');
        $this->managerMember = $this->member($this->manager, 'recruiter');
        $this->instructorMember = $this->member($this->instructor, 'recruiter');
        $this->grant($this->managerMember, LearningKeys::MANAGER);
        $this->grant($this->instructorMember, LearningKeys::INSTRUCTOR);
        $this->orgProvider = LearningProvider::create(['organisation_id' => $this->org->id, 'public_name' => 'Kitwe Skills Academy', 'status' => 'approved']);
    }

    private function member(User $user, string $role): OrganisationMember
    {
        return OrganisationMember::create(['organisation_id' => $this->org->id, 'user_id' => $user->id, 'role' => $role, 'joined_at' => now()]);
    }

    private function grant(OrganisationMember $member, string $key): void
    {
        Key::create(['organisation_member_id' => $member->id, 'permission' => $key, 'granted_by' => $this->owner->id, 'granted_at' => now()]);
    }

    private function trainerProvider(): LearningProvider
    {
        return LearningProvider::where('user_id', $this->trainer->id)->firstOrFail();
    }

    private function create(User $user, ?LearningProvider $provider = null, string $title = 'Bookkeeping basics'): TestResponse
    {
        return $this->actingAsFresh($user)->postJson(self::API.'/courses', ['provider_id' => ($provider ?? $this->trainerProvider())->id, 'title' => $title]);
    }

    private function course(User $user, ?LearningProvider $provider = null): string
    {
        return $this->create($user, $provider)->assertCreated()->json('data.id');
    }

    private function c(string $course, string $path = ''): string
    {
        return self::API."/courses/{$course}{$path}";
    }

    /** A module, a lesson in it, and the ids. @return array{0: string, 1: string} */
    private function moduleAndLesson(User $user, string $course): array
    {
        $module = $this->actingAsFresh($user)->postJson($this->c($course, '/modules'), ['title' => 'Getting started'])->assertCreated()->json('data.modules.0.id');
        $lesson = $this->actingAsFresh($user)->postJson($this->c($course, "/modules/{$module}/lessons"), ['title' => 'Why keep books'])->assertCreated()->json('data.modules.0.lessons.0.id');

        return [$module, $lesson];
    }

    private function upload(User $user, string $course, string $name = 'handout.pdf', ?string $bytes = null): TestResponse
    {
        return $this->actingAsFresh($user)->post($this->c($course, '/files'), ['file' => $this->file($name, $bytes ?? $this->pdfBytes('Handout'))], ['Accept' => 'application/json']);
    }

    // ---- Who may write, read or nothing (C1, C2, design §5) ------------------------------------------

    public function test_trainers_and_learning_managers_create_courses_others_cannot(): void
    {
        $course = $this->create($this->trainer)->assertCreated()
            ->assertJsonPath('data.access', 'write')->assertJsonPath('data.version.status', 'draft')
            ->assertJsonPath('data.version.version_no', 1)->assertJsonPath('data.version.revision', 1)
            ->assertJsonPath('data.provider.kind', 'trainer')->json('data');
        $this->assertMatchesRegularExpression('/^bookkeeping-basics-[a-z0-9]{6}$/', $course['slug']);
        $this->create($this->manager, $this->orgProvider)->assertCreated()->assertJsonPath('data.provider.kind', 'organisation');

        // C1: an owner without the key, an instructor, another trainer and a stranger cannot create.
        $this->create($this->owner, $this->orgProvider)->assertForbidden();
        $this->create($this->instructor, $this->orgProvider)->assertNotFound();
        $this->create($this->user('training_partner'))->assertNotFound();
        $this->create($this->user('youth'), $this->orgProvider)->assertNotFound();
        $this->create($this->trainer, null, 'Hi')->assertJsonValidationErrors('title');

        $this->assertSame(2, LearningCourse::count());
        $this->assertSame(2, AuditLog::where('action', 'learning.course.created')->count());
    }

    public function test_the_course_list_shows_only_my_courses_with_my_access(): void
    {
        $mine = $this->course($this->trainer);
        $orgCourse = $this->course($this->manager, $this->orgProvider);

        $this->actingAsFresh($this->trainer)->getJson(self::API.'/courses')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine)
            ->assertJsonPath('providers.0.can_create', true);
        $this->actingAsFresh($this->manager)->getJson(self::API.'/courses')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.access', 'write');
        // Owners read (C1); instructors see only courses they are assigned to.
        $this->actingAsFresh($this->owner)->getJson(self::API.'/courses')->assertOk()
            ->assertJsonPath('data.0.access', 'read')->assertJsonPath('providers.0.can_create', false);
        $this->actingAsFresh($this->instructor)->getJson(self::API.'/courses')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAsFresh($this->manager)->putJson($this->c($orgCourse, '/instructors'), ['member_ids' => [$this->instructorMember->id]])->assertOk();
        $this->actingAsFresh($this->instructor)->getJson(self::API.'/courses')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.access', 'read');
    }

    public function test_readers_cannot_write_and_strangers_see_nothing(): void
    {
        $course = $this->course($this->manager, $this->orgProvider);
        $this->actingAsFresh($this->manager)->putJson($this->c($course, '/instructors'), ['member_ids' => [$this->instructorMember->id]])->assertOk();

        $this->actingAsFresh($this->owner)->getJson($this->c($course))->assertOk()->assertJsonPath('data.access', 'read')
            ->assertJsonPath('data.read_only_reason', "Owners read the organisation's courses. To write them, give yourself the Learning manager permission.");
        $this->actingAsFresh($this->instructor)->getJson($this->c($course))->assertOk()
            ->assertJsonPath('data.read_only_reason', 'You can read this course because you are one of its instructors.');
        foreach ([$this->owner, $this->instructor] as $reader) {
            $this->actingAsFresh($reader)->putJson($this->c($course, '/draft'), ['revision' => 1, 'title' => 'Taken over'])->assertForbidden();
            $this->actingAsFresh($reader)->postJson($this->c($course, '/modules'), ['title' => 'Mine now'])->assertForbidden();
            $this->actingAsFresh($reader)->deleteJson($this->c($course))->assertForbidden();
        }
        foreach ([$this->trainer, $this->user('employer'), $this->user('learning_reviewer'), $this->user('iaz_admin')] as $stranger) {
            $this->actingAsFresh($stranger)->getJson($this->c($course))->assertNotFound();
            $this->actingAsFresh($stranger)->getJson($this->c($course, '/preview'))->assertNotFound();
        }
        $this->assertSame('Bookkeeping basics', LearningCourseVersion::value('title'));
    }

    public function test_drafts_turn_read_only_while_the_provider_is_not_approved(): void
    {
        $course = $this->course($this->trainer);
        $this->trainerProvider()->update(['status' => 'suspended']);
        $this->actingAsFresh($this->trainer)->getJson($this->c($course))->assertOk()->assertJsonPath('data.access', 'read')
            ->assertJsonPath('data.read_only_reason', "YTP suspended this provider, so its courses can't be changed for now.");
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => 1, 'title' => 'Changed meanwhile'])->assertForbidden();
        $this->create($this->trainer)->assertForbidden();
        $this->trainerProvider()->update(['status' => 'approved']);
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => 1, 'title' => 'Changed after'])->assertOk();

        // The organisation suspended, the manager key removed, or the member gone: no more writing.
        $orgCourse = $this->course($this->manager, $this->orgProvider);
        DB::table('organisations')->where('id', $this->org->id)->update(['suspended_at' => now()]);
        $this->actingAsFresh($this->manager)->postJson($this->c($orgCourse, '/modules'), ['title' => 'Module'])->assertForbidden();
        DB::table('organisations')->where('id', $this->org->id)->update(['suspended_at' => null]);
        Key::where('organisation_member_id', $this->managerMember->id)->delete();
        $this->actingAsFresh($this->manager)->getJson($this->c($orgCourse))->assertNotFound();
        $this->grant($this->managerMember, LearningKeys::MANAGER);
        $this->managerMember->delete();
        $this->actingAsFresh($this->manager)->getJson($this->c($orgCourse))->assertNotFound();
    }

    // ---- Page fields (C7, C9, C11, C12) -------------------------------------------------------------

    public function test_page_fields_save_with_the_revision_and_refuse_a_stale_one(): void
    {
        $course = $this->course($this->trainer);
        $category = LearningCategory::where('slug', 'finance-basics')->value('id');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), [
            'revision' => 1, 'title' => 'Bookkeeping for small traders', 'summary' => "Keep simple books for a market stall.\u{0007}",
            'objectives' => ['Record sales and costs', '  ', "Work out\nprofit"], 'category_id' => $category, 'level' => 'beginner',
            'language' => 'bem', 'estimated_hours' => 2.5, 'prerequisites' => 'None.', 'issues' => 'record', 'access' => 'open',
        ])->assertOk()
            ->assertJsonPath('data.version.revision', 2)->assertJsonPath('data.version.summary', 'Keep simple books for a market stall.')
            ->assertJsonPath('data.version.objectives', ['Record sales and costs', 'Work out profit'])
            ->assertJsonPath('data.version.category', 'Finance basics')->assertJsonPath('data.version.estimated_hours', 2.5);

        // C7: a second author's save on the old revision is refused and changes nothing.
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => 1, 'title' => 'Overwritten'])
            ->assertStatus(409)->assertJsonPath('message', 'Someone else changed this course. Reload to see their changes.');
        $this->assertSame('Bookkeeping for small traders', LearningCourseVersion::value('title'));

        // C11, S3: invitation access stays closed, and a trainer's course can't be cohort-only (X3); C12: "Other" needs the language named.
        $put = fn (array $data) => $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/draft'), ['revision' => 2, ...$data]);
        $put(['issues' => 'diploma'])->assertJsonValidationErrors('issues'); // M8.8 opened 'certificate' (L2)
        $put(['access' => 'cohort'])->assertJsonValidationErrors('access'); // M8.9: trainers run no cohorts
        $put(['access' => 'invitation'])->assertJsonValidationErrors('access');
        $put(['language' => 'other'])->assertJsonValidationErrors('language_other');
        $put(['objectives' => array_fill(0, 9, 'One more')])->assertJsonValidationErrors('objectives');
        $put(['estimated_hours' => 0.3])->assertJsonValidationErrors('estimated_hours');
        $put(['summary' => 'Too short'])->assertJsonValidationErrors('summary');
        LearningCategory::whereKey($category)->update(['active' => false]);
        $other = LearningCategory::where('slug', 'communication')->firstOrFail();
        $other->update(['active' => false]);
        $put(['category_id' => $other->id])->assertJsonValidationErrors('category_id');
        $put(['language' => 'other', 'language_other' => 'Tumbuka'])->assertOk()->assertJsonPath('data.version.language_other', 'Tumbuka')
            ->assertJsonPath('data.version.category', 'Finance basics'); // a switched-off category already chosen stays
        $this->assertSame(['language', 'language_other'], AuditLog::where('action', 'learning.course.updated')->latest('id')->first()->metadata['fields']);
    }

    public function test_the_rights_declaration_is_recorded(): void
    {
        $course = $this->course($this->trainer);
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/rights'), ['revision' => 1, 'confirmed' => true, 'third_party_material' => 'Charts from the Bank of Zambia, used with permission.'])
            ->assertOk()->assertJsonPath('data.version.rights.confirmed', true)->assertJsonPath('data.version.revision', 2);
        $this->assertSame($this->trainer->id, LearningCourseVersion::value('rights_confirmed_by'));
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/rights'), ['revision' => 2, 'confirmed' => false])
            ->assertOk()->assertJsonPath('data.version.rights.confirmed', false);
    }

    // ---- Structure (R5, C3 to C5, C8, C9) -----------------------------------------------------------

    public function test_items_of_each_kind_with_their_rules(): void
    {
        $course = $this->course($this->trainer);
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        $add = fn (array $data) => $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), $data);

        // C3: plain text, control characters removed.
        $add(['kind' => 'text', 'title' => 'Welcome', 'body' => "Hello.\n\n- Keep receipts\u{0000}"])->assertCreated()
            ->assertJsonPath('data.modules.0.lessons.0.items.0.body', "Hello.\n\n- Keep receipts");
        $add(['kind' => 'text', 'title' => 'Empty'])->assertJsonValidationErrors('body');

        // C5: YouTube becomes its privacy-enhanced address; the original is kept.
        $add(['kind' => 'video', 'title' => 'Intro video', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10', 'summary' => 'A five-minute tour of a simple cash book.'])
            ->assertCreated()->assertJsonPath('data.modules.0.lessons.0.items.1.url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
            ->assertJsonPath('data.modules.0.lessons.0.items.1.source_url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10')
            ->assertJsonPath('data.modules.0.lessons.0.items.1.video_host.name', 'YouTube');
        $add(['kind' => 'video', 'title' => 'Short', 'url' => 'https://youtu.be/dQw4w9WgXcQ', 'summary' => 'A short summary only.'])
            ->assertCreated()->assertJsonPath('data.modules.0.lessons.0.items.2.url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
        $add(['kind' => 'video', 'title' => 'Vimeo', 'url' => 'https://vimeo.com/76979871', 'summary' => 'How a cooperative keeps its records.'])
            ->assertCreated()->assertJsonPath('data.modules.0.lessons.0.items.3.url', 'https://vimeo.com/76979871');
        $add(['kind' => 'video', 'title' => 'No summary', 'url' => 'https://vimeo.com/76979871', 'summary' => 'Too short'])->assertJsonValidationErrors('summary');
        $add(['kind' => 'video', 'title' => 'Elsewhere', 'url' => 'https://videos.example.org/v/1', 'summary' => 'From a site not on the list.'])->assertJsonValidationErrors('url');
        $add(['kind' => 'video', 'title' => 'Not a video', 'url' => 'https://www.youtube.com/channel/UC123', 'summary' => 'A channel, not one video.'])->assertJsonValidationErrors('url');
        LearningVideoHost::where('key', 'vimeo')->update(['active' => false]);
        $add(['kind' => 'video', 'title' => 'Off', 'url' => 'https://vimeo.com/76979871', 'summary' => 'The host is switched off now.'])->assertJsonValidationErrors('url');

        // C4: any https link.
        $add(['kind' => 'link', 'title' => 'ZRA guide', 'url' => 'https://www.zra.org.zm/small-business', 'summary' => 'Read the turnover tax page.'])->assertCreated();
        $add(['kind' => 'link', 'title' => 'Plain http', 'url' => 'http://example.org'])->assertJsonValidationErrors('url');
        $add(['kind' => 'essay', 'title' => 'Essay'])->assertJsonValidationErrors('kind'); // M8.7 added quizzes; other kinds stay unknown

        // A kind can't change; a video's summary can.
        $video = LearningItem::where('kind', 'video')->orderBy('position')->value('id');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, "/items/{$video}"), ['kind' => 'text'])->assertJsonValidationErrors('kind');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, "/items/{$video}"), ['summary' => 'A better summary of the cash book tour.', 'required' => false])
            ->assertOk()->assertJsonPath('data.modules.0.lessons.0.items.1.required', false)
            ->assertJsonPath('data.modules.0.lessons.0.items.1.url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ');
        $this->assertSame(5, LearningItem::count());
    }

    public function test_reordering_moves_parts_and_refuses_a_stale_tree(): void
    {
        $course = $this->course($this->trainer);
        [$m1, $l1] = $this->moduleAndLesson($this->trainer, $course);
        $m2 = $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/modules'), ['title' => 'Going further'])->json('data.modules.1.id');
        $l2 = $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/modules/{$m2}/lessons"), ['title' => 'Monthly totals'])->json('data.modules.1.lessons.0.id');
        $items = [];
        foreach (['One', 'Two', 'Three'] as $t) {
            $items[] = $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$l1}/items"), ['kind' => 'text', 'title' => $t, 'body' => $t])->json('data.modules.0.lessons.0.items.'.count($items).'.id');
        }

        // Swap the modules, move item Three into lesson 2 and put Two before One.
        $tree = [
            ['id' => $m2, 'lessons' => [['id' => $l2, 'items' => [$items[2]]]]],
            ['id' => $m1, 'lessons' => [['id' => $l1, 'items' => [$items[1], $items[0]]]]],
        ];
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/order'), ['modules' => $tree])->assertOk()
            ->assertJsonPath('data.modules.0.title', 'Going further')->assertJsonPath('data.modules.0.lessons.0.items.0.title', 'Three')
            ->assertJsonPath('data.modules.1.lessons.0.items.0.title', 'Two')->assertJsonPath('data.modules.1.lessons.0.items.1.position', 2);

        // A tree missing a part (someone added one meanwhile) or naming another course's part: 409.
        unset($tree[0]['lessons'][0]['items'][0]);
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/order'), ['modules' => $tree])->assertStatus(409);

        // Removing closes the gap.
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($course, "/items/{$items[1]}"))->assertOk()
            ->assertJsonPath('data.modules.1.lessons.0.items.0.title', 'One')->assertJsonPath('data.modules.1.lessons.0.items.0.position', 1);
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($course, "/modules/{$m2}"))->assertOk()
            ->assertJsonCount(1, 'data.modules')->assertJsonPath('data.modules.0.position', 1);
        $this->assertSame(0, LearningLesson::where('id', $l2)->count());
    }

    public function test_structure_limits_hold(): void
    {
        $course = $this->course($this->trainer);
        $version = LearningCourseVersion::firstOrFail();
        for ($i = 1; $i <= 20; $i++) {
            LearningModule::create(['version_id' => $version->id, 'position' => $i, 'title' => "Module {$i}"]);
        }
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, '/modules'), ['title' => 'One too many'])
            ->assertJsonValidationErrors('limit')->assertJsonPath('errors.limit.0', 'A course can have at most 20 modules.');
    }

    // ---- Files (R7, C6) -----------------------------------------------------------------------------

    public function test_files_belong_to_the_provider_and_are_read_through_signed_links(): void
    {
        $course = $this->course($this->trainer);
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        $doc = $this->upload($this->trainer, $course)->assertCreated()->assertJsonPath('data.scan_status', 'clean')->json('data.document_id');
        $stored = Document::findOrFail($doc);
        $this->assertSame(['learning', $this->trainer->id, null], [$stored->purpose, $stored->user_id, $stored->organisation_id]);
        $this->upload($this->trainer, $course, 'notes.txt', 'plain words')->assertJsonValidationErrors('file');

        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Cash book template', 'document_id' => $doc, 'file_mode' => 'download'])
            ->assertCreated()->assertJsonPath('data.modules.0.lessons.0.items.0.file.name', 'handout.pdf')->assertJsonPath('data.modules.0.lessons.0.items.0.file.mode', 'download');

        // Another provider's document can't be used, by the API or the database.
        $orgCourse = $this->course($this->manager, $this->orgProvider);
        [, $orgLesson] = $this->moduleAndLesson($this->manager, $orgCourse);
        $this->actingAsFresh($this->manager)->postJson($this->c($orgCourse, "/lessons/{$orgLesson}/items"), ['kind' => 'file', 'title' => 'Borrowed', 'document_id' => $doc])
            ->assertJsonValidationErrors('document_id');
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $orgLesson, 'position' => 1, 'kind' => 'file', 'title' => 'Borrowed', 'document_id' => $doc, 'file_mode' => 'view']));

        // An organisation's file is the organisation's.
        $orgDoc = $this->upload($this->manager, $orgCourse)->assertCreated()->json('data.document_id');
        $this->assertSame($this->org->id, Document::find($orgDoc)->organisation_id);

        // The link: the author, then the content with the session; strangers get 404.
        $url = $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/files/{$doc}/link"))->assertOk()->json('data.url');
        $this->actingAsFresh($this->trainer)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAsFresh($this->manager)->get($url)->assertNotFound();
        $this->actingAsFresh($this->manager)->postJson($this->c($course, "/files/{$doc}/link"))->assertNotFound();

        // C6: the image must be a JPG or PNG; replacing it turns the old one into a tombstone.
        $png = $this->upload($this->trainer, $course, 'cover.png', $this->pngBytes())->json('data.document_id');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/image'), ['document_id' => $doc])->assertJsonValidationErrors('file');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/image'), ['document_id' => $png])->assertOk()->assertJsonPath('data.version.image.name', 'cover.png');
        $this->actingAsFresh($this->trainer)->putJson($this->c($course, '/image'), ['document_id' => null])->assertOk()->assertJsonPath('data.version.image', null);
        $this->assertNotNull(Document::find($png)->deleted_at);

        // Removing the item releases its file (tombstone, D-039).
        $item = LearningItem::where('document_id', $doc)->value('id');
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($course, "/items/{$item}"))->assertOk();
        $this->assertNotNull(Document::find($doc)->deleted_at);
    }

    public function test_an_infected_file_never_opens(): void
    {
        $course = $this->course($this->trainer);
        $this->useScanner(ScanResult::infected('Win.Test.EICAR_HDB-1'));
        $doc = $this->upload($this->trainer, $course)->assertCreated()->json('data.document_id');
        $this->assertSame('infected', Document::find($doc)->scan_status);
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/files/{$doc}/link"))->assertNotFound();
    }

    // ---- Instructors (C10) --------------------------------------------------------------------------

    public function test_instructors_are_assigned_by_managers_and_choose_to_show_their_name(): void
    {
        $course = $this->course($this->manager, $this->orgProvider);
        $this->actingAsFresh($this->manager)->getJson($this->c($course))->assertOk()
            ->assertJsonCount(1, 'data.instructors')->assertJsonPath('data.instructors.0.assigned', false);
        // Only members holding Instructor.
        $this->actingAsFresh($this->manager)->putJson($this->c($course, '/instructors'), ['member_ids' => [$this->ownerMember->id]])->assertJsonValidationErrors('member_ids');
        $this->actingAsFresh($this->manager)->putJson($this->c($course, '/instructors'), ['member_ids' => [$this->instructorMember->id]])->assertOk()
            ->assertJsonPath('data.instructors.0.assigned', true)->assertJsonPath('data.instructors.0.show_name', false);

        // The instructor sets their own choice; the manager can't set it for them.
        $this->actingAsFresh($this->instructor)->putJson($this->c($course, '/instructors/me'), ['show_name' => true])->assertOk()
            ->assertJsonPath('data.instructors.0.show_name', true);
        $this->actingAsFresh($this->manager)->putJson($this->c($course, '/instructors/me'), ['show_name' => true])->assertNotFound();

        // Taking the key away ends the assignment (through the keys screen).
        $this->actingAsFresh($this->manager)->putJson('/api/v1/employer/organisations/'.$this->org->id.'/learning/keys/'.$this->instructorMember->id, ['keys' => []])->assertOk();
        $this->assertSame(0, LearningCourseInstructor::count());
        $this->actingAsFresh($this->instructor)->getJson($this->c($course))->assertNotFound();
        $this->assertSame(1, AuditLog::where('action', 'learning.instructors.changed')->where('metadata->cause', 'instructor_key_removed')->count());

        // A trainer's course has no instructors to assign.
        $mine = $this->course($this->trainer);
        $this->actingAsFresh($this->trainer)->putJson($this->c($mine, '/instructors'), ['member_ids' => []])->assertNotFound();
    }

    // ---- Deleting (C8), account deletion, data download, preview, audit -------------------------------

    public function test_a_never_submitted_course_is_deleted_with_its_files(): void
    {
        $course = $this->course($this->trainer);
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        $doc = $this->upload($this->trainer, $course)->json('data.document_id');
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Template', 'document_id' => $doc])->assertCreated();
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($course))->assertNoContent();
        $this->assertSame([0, 0, 0], [LearningCourse::count(), LearningModule::count(), LearningItem::count()]);
        $this->assertNotNull(Document::find($doc)->deleted_at);
        $this->assertSame(1, AuditLog::where('action', 'learning.course.deleted')->count());
        $this->assertStringNotContainsString('Bookkeeping', (string) json_encode(AuditLog::where('action', 'like', 'learning.%')->get()->toArray()));

        // A course with a version beyond draft can't be deleted (M8.4 sends for review).
        $other = $this->course($this->trainer);
        foreach (['submitted', 'in_review', 'rejected'] as $status) {
            LearningCourseVersion::where('course_id', $other)->update(['status' => $status]);
        }
        LearningCourseVersion::create(['course_id' => $other, 'version_no' => 2, 'status' => 'draft', 'title' => 'Second try']);
        $this->actingAsFresh($this->trainer)->deleteJson($this->c($other))->assertStatus(409);
    }

    public function test_preview_shows_the_learner_view_without_author_details(): void
    {
        $course = $this->course($this->trainer);
        $this->moduleAndLesson($this->trainer, $course);
        $preview = $this->actingAsFresh($this->trainer)->getJson($this->c($course, '/preview'))->assertOk()->assertJsonPath('preview', true)->json('data');
        $this->assertArrayNotHasKey('revision', $preview['version']);
        $this->assertArrayNotHasKey('rights', $preview['version']);
        $this->assertArrayNotHasKey('instructors', $preview);
        $this->assertSame('Getting started', $preview['modules'][0]['title']);
    }

    public function test_account_deletion_and_data_download(): void
    {
        $course = $this->course($this->trainer);
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        $doc = $this->upload($this->trainer, $course)->json('data.document_id');
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'file', 'title' => 'Template', 'document_id' => $doc])->assertCreated();

        // The data download needs a talent role; its learning part comes from LearningExport.
        $learning = app(LearningExport::class)->for($this->trainer);
        $this->assertSame('Mwila Phiri Training', $learning['provider']['public_name']);
        $this->assertSame('Bookkeeping basics', $learning['courses_created'][0]['versions'][0]['title']);

        app(AccountDeletionService::class)->delete($this->trainer->fresh());
        $this->assertSame([0, 0, 0], [LearningProvider::whereNotNull('user_id')->count(), LearningCourse::count(), LearningItem::count()]);
        $this->assertNull(Document::find($doc)->user_id);

        // An organisation's courses survive a manager's deletion; the course keeps no author link.
        $orgCourse = $this->course($this->manager, $this->orgProvider);
        app(AccountDeletionService::class)->delete($this->manager->fresh());
        $this->assertNull(LearningCourse::findOrFail($orgCourse)->created_by);
    }

    public function test_staff_maintain_video_hosts(): void
    {
        $admin = $this->user('iaz_admin');
        $this->actingAsFresh($admin)->getJson('/api/v1/admin/learning/video-hosts')->assertOk()->assertJsonCount(2, 'data');
        $id = $this->actingAsFresh($admin)->postJson('/api/v1/admin/learning/video-hosts', ['name' => 'Zambia Learning TV', 'domains' => ['Video.Example.org']])
            ->assertCreated()->assertJsonPath('data.domains', ['video.example.org'])->json('data.id');
        $this->actingAsFresh($admin)->postJson('/api/v1/admin/learning/video-hosts', ['name' => 'Bad', 'domains' => ['https://x.org/path']])->assertJsonValidationErrors('domains');

        // A staff-added host takes its addresses as given.
        $course = $this->course($this->trainer);
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        $this->actingAsFresh($this->trainer)->postJson($this->c($course, "/lessons/{$lesson}/items"), ['kind' => 'video', 'title' => 'Local', 'url' => 'https://video.example.org/watch/42', 'summary' => 'A lesson from local television.'])
            ->assertCreated()->assertJsonPath('data.modules.0.lessons.0.items.0.url', 'https://video.example.org/watch/42');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/learning/video-hosts/{$id}", ['active' => false])->assertOk()->assertJsonPath('data.active', false);
        $this->actingAsFresh($this->trainer)->getJson(self::API.'/options')->assertOk()->assertJsonCount(2, 'data.video_hosts');
        // The seeded hosts keep their domains.
        $yt = LearningVideoHost::where('key', 'youtube')->value('id');
        $this->actingAsFresh($admin)->putJson("/api/v1/admin/learning/video-hosts/{$yt}", ['domains' => ['evil.example']])->assertOk();
        $this->assertContains('youtube.com', LearningVideoHost::find($yt)->domains);
        $this->actingAsFresh($this->user('iaz_staff'))->getJson('/api/v1/admin/learning/video-hosts')->assertForbidden();
        $this->assertSame(3, AuditLog::where('action', 'like', 'learning.video_host.%')->count());
    }

    public function test_database_rules_hold(): void
    {
        $course = $this->course($this->trainer);
        $version = LearningCourseVersion::firstOrFail();
        [, $lesson] = $this->moduleAndLesson($this->trainer, $course);
        // One open version per course; item shapes; https only; positions unique per parent.
        $this->assertDatabaseRefuses(fn () => LearningCourseVersion::create(['course_id' => $course, 'version_no' => 2, 'status' => 'draft', 'title' => 'Second draft']));
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'text', 'title' => 'Text with a link', 'body' => 'x', 'url' => 'https://x.org']));
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'link', 'title' => 'Plain', 'url' => 'http://x.org']));
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'video', 'title' => 'No host', 'url' => 'https://x.org', 'summary' => str_repeat('a', 30)]));
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'quiz', 'title' => 'Quiz']));
        $this->assertDatabaseRefuses(function () use ($lesson) {
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE'); // positions are deferred until commit
            LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'text', 'title' => 'One', 'body' => 'x']);
            LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'text', 'title' => 'Two', 'body' => 'y']);
        });
        $this->assertDatabaseRefuses(fn () => $version->update(['issues' => 'diploma']));
        $this->assertDatabaseRefuses(fn () => $version->update(['language' => 'fr']));
        // A mentorship document can't be a course file.
        $mentorshipDoc = $this->document($this->trainer, ['purpose' => 'mentorship']);
        $this->assertDatabaseRefuses(fn () => LearningItem::create(['lesson_id' => $lesson, 'position' => 1, 'kind' => 'file', 'title' => 'Wrong purpose', 'document_id' => $mentorshipDoc->id, 'file_mode' => 'view']));
        // No personal-data columns in the module.
        foreach (['learning_courses', 'learning_course_versions', 'learning_modules', 'learning_lessons', 'learning_items', 'learning_course_instructors', 'learning_video_hosts'] as $table) {
            $columns = DB::getSchemaBuilder()->getColumnListing($table);
            $this->assertSame([], array_values(array_intersect($columns, ['address', 'date_of_birth', 'nrc', 'gender'])), $table);
        }
    }

    private function assertDatabaseRefuses(callable $write): void
    {
        try {
            DB::transaction(fn () => $write());
            $this->fail('The database accepted a write it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }
}
