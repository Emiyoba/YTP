<?php

namespace Tests\Feature\Cvs;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Cvs\Services\CvPdfRenderer;
use App\Modules\Talent\Models\TalentExperience;
use Dompdf\Dompdf;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Talent\TalentTestCase;

/**
 * CV PDFs (M2 Stage 7, M2_PLAN §1f and §9, D-094): both templates render from the saved snapshot;
 * long content breaks across pages; Unicode is kept; user input is escaped; dompdf can load no
 * remote resource and runs no PHP or JavaScript; downloads are owner-only attachments.
 */
class CvPdfTest extends TalentTestCase
{
    private const SPA = ['Referer' => 'http://localhost:3000/', 'Accept' => 'application/json'];

    /** @return array<string, mixed> */
    private function snapshot(string $template = 'classic', array $overrides = []): array
    {
        return array_replace([
            'schema' => 1, 'template' => $template, 'title' => 'Main CV',
            'contact' => ['name' => 'Chanda Mwale', 'email' => 'chanda@example.org'],
            'headline' => 'Network technician', 'summary' => "Line one\nLine two",
            'sections' => [['key' => 'experience', 'title' => 'Experience', 'items' => [[
                'id' => 'a', 'type' => 'Internship', 'title' => 'IT intern', 'organisation' => 'ZESCO', 'location' => 'Lusaka',
                'start' => '2024-01', 'end' => '2024-06', 'current' => false, 'description' => 'Configured routers.',
            ]]]],
        ], $overrides);
    }

    private function pages(string $pdf): int
    {
        return preg_match_all('#/Type\s*/Page[^s]#', $pdf);
    }

    /** @return array<string, array{string}> */
    public static function templates(): array
    {
        return ['classic' => ['classic'], 'modern' => ['modern']];
    }

    #[DataProvider('templates')]
    public function test_both_templates_render_a_pdf_from_the_snapshot(string $template): void
    {
        $renderer = app(CvPdfRenderer::class);
        $html = $renderer->html($this->snapshot($template));
        $this->assertStringContainsString('Chanda Mwale', $html);
        $this->assertStringContainsString('IT intern, ZESCO', $html);
        $this->assertStringContainsString('Jan 2024 – Jun 2024', $html);
        $this->assertStringNotContainsString('<img', $html, 'No images: D-090.');

        $pdf = $renderer->pdf($this->snapshot($template));
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, $this->pages($pdf));
        $this->assertStringContainsString('DejaVu', $pdf, 'The bundled Unicode font is embedded.');
    }

    public function test_long_histories_break_across_pages_and_long_names_wrap(): void
    {
        $item = ['id' => 'a', 'type' => 'Employment', 'title' => 'Technician', 'organisation' => 'ZESCO', 'location' => 'Ndola',
            'start' => '2020-01', 'end' => null, 'current' => true, 'description' => str_repeat('Maintained substation equipment safely. ', 10)];
        $pdf = app(CvPdfRenderer::class)->pdf($this->snapshot('modern', [
            'contact' => ['name' => str_repeat('Mwansabombwe', 12)],
            'sections' => [['key' => 'experience', 'title' => 'Experience', 'items' => array_fill(0, 40, $item)]],
        ]));
        $this->assertGreaterThan(3, $this->pages($pdf));
    }

    public function test_unicode_is_kept_and_user_input_is_escaped(): void
    {
        $html = app(CvPdfRenderer::class)->html($this->snapshot('classic', [
            'contact' => ['name' => 'Ng’andu Zoë Łukasz Ωmega Дмитрий'],
            'summary' => '<img src="http://attacker.test/x.png"><script>alert(1)</script><a href="javascript:x">y</a>',
        ]));
        $this->assertStringContainsString('Ng’andu Zoë Łukasz Ωmega Дмитрий', $html);
        $this->assertStringContainsString('&lt;img src=&quot;http://attacker.test/x.png&quot;&gt;', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<a href', $html);
    }

    public function test_dompdf_is_locked_down(): void
    {
        $options = app(CvPdfRenderer::class)->options();
        $this->assertFalse($options->getIsRemoteEnabled(), 'No remote resources.');
        $this->assertFalse($options->getIsPhpEnabled());
        $this->assertFalse($options->getIsJavascriptEnabled());
        $this->assertSame(['file://'], array_keys($options->getAllowedProtocols()));
        $this->assertContains(resource_path('views/cvs'), $options->getChroot());

        // Even raw HTML pointing at a remote image cannot make dompdf fetch it: rendering still works offline.
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml('<p>x</p><img src="http://198.51.100.1/x.png">');
        $dompdf->render();
        $this->assertStringStartsWith('%PDF-', (string) $dompdf->output());
    }

    private function savedVersion(User $user): array
    {
        $this->saveProfile($user)->assertSuccessful();
        $e = new TalentExperience;
        $e->forceFill(['user_id' => $user->id, 'type' => 'employment', 'title' => 'Clerk', 'organisation' => 'Shoprite',
            'start_date' => '2023-01-01', 'is_current' => true, 'position' => 0])->save();
        $id = $this->actingAs($user)->postJson('/api/v1/me/cvs', ['title' => 'Retail CV', 'template' => 'modern'])->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/me/cvs/{$id}/versions")->assertCreated();

        return [$id, 1];
    }

    public function test_a_saved_version_downloads_as_a_pdf_attachment_to_its_owner_only(): void
    {
        $owner = $this->youth();
        [$id, $n] = $this->savedVersion($owner);

        $link = $this->actingAs($owner)->postJson("/api/v1/me/cvs/{$id}/versions/{$n}/download")->assertOk()->json('data');
        $this->assertStringContainsString('signature=', $link['url']);
        $response = $this->actingAs($owner)->get($link['url'], self::SPA)->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString("filename*=utf-8''Retail%20CV%20%28version%201%29.pdf", (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame("sandbox; default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertEquals(['cv_id' => $id, 'version_number' => 1], AuditLog::where('action', 'cv.download_issued')->sole()->metadata);
        $this->assertStringNotContainsString('signature', json_encode(AuditLog::all()->toArray()));

        $this->app['auth']->forgetGuards();
        $this->get($link['url'], self::SPA)->assertUnauthorized();
        $this->actingAsFresh($this->youth())->get($link['url'], self::SPA)->assertNotFound();
        $this->actingAsFresh($owner)->get($link['url'].'x', self::SPA)->assertForbidden();
        $this->actingAsFresh($this->youth())->postJson("/api/v1/me/cvs/{$id}/versions/{$n}/download")->assertNotFound();
        $this->travel(6)->minutes();
        $this->actingAsFresh($owner)->get($link['url'], self::SPA)->assertForbidden();
    }

    public function test_a_deleted_version_cannot_be_downloaded_through_an_old_link(): void
    {
        $owner = $this->youth();
        [$id, $n] = $this->savedVersion($owner);
        $url = $this->actingAs($owner)->postJson("/api/v1/me/cvs/{$id}/versions/{$n}/download")->json('data.url');
        $this->actingAs($owner)->deleteJson("/api/v1/me/cvs/{$id}/versions/{$n}")->assertOk();

        $this->actingAs($owner)->get($url, self::SPA)->assertNotFound();
    }
}
