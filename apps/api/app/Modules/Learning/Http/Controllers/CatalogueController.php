<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\LearningCourseVersion as Version;
use App\Modules\Learning\Services\Catalogue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The public Learning Centre (M8.5, D-238): no sign-in, `throttle:public-learning`. Hidden courses answer 404, never
 * 403, so their existence is not revealed (B11).
 */
class CatalogueController extends Controller
{
    public function __construct(private readonly Catalogue $catalogue) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'level' => ['nullable', Rule::in(Version::LEVELS)],
            'language' => ['nullable', Rule::in(array_keys(Version::LANGUAGES))],
            'provider_type' => ['nullable', Rule::in(Catalogue::PROVIDER_TYPES)],
            'length' => ['nullable', Rule::in(Catalogue::LENGTHS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $f['q'] = isset($f['q']) ? trim(preg_replace('/[^\P{C}]/u', '', $f['q']) ?? '') : null;
        $page = $this->catalogue->search($f)->paginate(Catalogue::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (Version $v) => $this->catalogue->summary($v))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'categories' => $this->catalogue->categories(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $version = $this->catalogue->course($slug);
        abort_if($version === null, 404, "This course isn't available on YTP at the moment.");

        return response()->json(['data' => $this->catalogue->page($version)]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->catalogue->categories()]);
    }

    /** B13: slugs and dates for the public sitemap. */
    public function sitemap(): JsonResponse
    {
        return response()->json(['courses' => $this->catalogue->sitemapEntries()])->header('Cache-Control', 'public, max-age=900');
    }

    /** B9: the published version's image, served like organisation logos. */
    public function image(string $slug): StreamedResponse
    {
        $image = $this->catalogue->image($slug);
        abort_if($image === null, 404);
        $stream = Storage::disk(config('documents.disk'))->readStream((string) $image->storage_key);
        abort_unless(is_resource($stream), 404);

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $image->mime_type,
            'Content-Length' => (string) $image->size_bytes,
            'Content-Disposition' => 'inline; filename="course.'.$image->extension.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
