<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\SavedOpportunity;
use App\Modules\Opportunities\Services\Discovery;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Public opportunities (M3.4, D-106): browsing without signing in (D-102 item D4), the public pages
 * of verified organisations, and a young person's saved opportunities.
 */
class OpportunityController extends Controller
{
    public function __construct(private readonly Discovery $discovery) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(Posting::TYPES)],
            'province' => ['nullable', 'uuid'],
            'remote' => ['nullable', 'boolean'],
            'arrangement' => ['nullable', Rule::in(Posting::WORK_ARRANGEMENTS)],
            'experience' => ['nullable', Rule::in(Posting::EXPERIENCE_LEVELS)],
            'industry' => ['nullable', 'uuid'],
            'paid' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'closing_soon' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['newest', 'closing', 'relevance'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $filters['q'] = isset($filters['q']) ? trim(preg_replace('/[^\P{C}]/u', '', $filters['q']) ?? '') : null;
        $page = $this->discovery->search($filters)->paginate(Discovery::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (Posting $p) => $this->discovery->summary($p))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            // Filter choices for the public page (the reference endpoints need a session).
            'filters' => [
                'provinces' => Province::where('status', 'active')->orderBy('name')->get(['id', 'name'])->toArray(),
                'industries' => Industry::where('status', 'active')->orderBy('name')->get(['id', 'name'])->toArray(),
            ],
        ]);
    }

    public function show(string $posting): JsonResponse
    {
        $model = $this->discovery->visible()->with(['organisation.logo', 'organisation.province', 'province'])->whereKey($posting)->first();
        abort_if($model === null, 404);

        return response()->json([
            'data' => $this->discovery->detail($model),
            // D-109: up to 4 open postings of the same type or province.
            'similar' => $this->discovery->similar($model)->map(fn (Posting $p) => $this->discovery->summary($p))->values()->all(),
        ]);
    }

    /** A verified organisation's public page with its open postings; nothing for others (404). */
    /**
     * M3.9.4 (D-128 J8): the public sitemap's entries. Open opportunities only (closed ones are left
     * out so search engines drop them) and the public pages of verified organisations that are not
     * suspended. Ids and dates only.
     */
    public function sitemap(): JsonResponse
    {
        $open = $this->discovery->visible()->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->orderByDesc('postings.published_at')->limit(5000)->get(['postings.id', 'postings.updated_at']);
        $organisations = Organisation::where('verification_status', Organisation::VERIFIED)->where('verification_expires_at', '>', now())
            ->whereNull('suspended_at')->orderBy('created_at')->limit(5000)->get(['id', 'updated_at']);

        return response()->json([
            'opportunities' => $open->map(fn (Posting $p) => ['id' => $p->id, 'updated_at' => $p->updated_at->toIso8601ZuluString()])->values(),
            'organisations' => $organisations->map(fn (Organisation $o) => ['id' => $o->id, 'updated_at' => $o->updated_at->toIso8601ZuluString()])->values(),
        ])->header('Cache-Control', 'public, max-age=900');
    }

    public function organisation(string $organisation): JsonResponse
    {
        $model = Organisation::with(['logo', 'province', 'industry'])->find($organisation);
        abort_if($model === null || ! $model->isVerified() || $model->isSuspended(), 404);
        $open = $this->discovery->visible()->with(['organisation.logo', 'organisation.province', 'province'])
            ->where('postings.organisation_id', $model->id)->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->orderByDesc('published_at')->limit(50)->get();

        return response()->json(['data' => $this->discovery->organisation($model) + [
            'type' => $model->type,
            'description' => $model->description,
            'industry' => $model->industry?->name,
            'website' => $model->website,
            'postings' => $open->map(fn (Posting $p) => $this->discovery->summary($p))->values()->all(),
        ]]);
    }

    /** The signed-in young person's saved opportunities (private to them). */
    public function saved(Request $request): JsonResponse
    {
        $rows = SavedOpportunity::with(['posting.organisation.logo', 'posting.organisation.province', 'posting.province'])
            ->where('user_id', $request->user()->id)->latest('created_at')->get();
        $visible = $this->discovery->visible()->whereIn('postings.id', $rows->pluck('posting_id'))->pluck('postings.id')->flip();

        return response()->json([
            'data' => $rows->map(fn (SavedOpportunity $s) => [
                'saved_at' => $s->created_at->toIso8601ZuluString(),
                'available' => $visible->has($s->posting_id),
                'posting' => $visible->has($s->posting_id)
                    ? $this->discovery->summary($s->posting)
                    : ['id' => $s->posting_id, 'title' => $s->posting->title, 'organisation' => ['name' => $s->posting->organisation->name]],
            ])->all(),
            'limit' => SavedOpportunity::MAX_PER_USER,
        ]);
    }

    public function savedIds(Request $request): JsonResponse
    {
        return response()->json(['data' => SavedOpportunity::where('user_id', $request->user()->id)->pluck('posting_id')->all()]);
    }

    public function save(Request $request, string $posting): JsonResponse
    {
        abort_unless($this->discovery->visible()->whereKey($posting)->exists(), 404);
        $user = $request->user();
        if (! SavedOpportunity::where('user_id', $user->id)->where('posting_id', $posting)->exists()) {
            if (SavedOpportunity::where('user_id', $user->id)->count() >= SavedOpportunity::MAX_PER_USER) {
                abort(422, 'You can save up to '.SavedOpportunity::MAX_PER_USER.' opportunities. Remove some first.');
            }
            SavedOpportunity::firstOrCreate(['user_id' => $user->id, 'posting_id' => $posting]);
        }

        return response()->json(['data' => ['posting_id' => $posting, 'saved' => true]]);
    }

    public function unsave(Request $request, string $posting): JsonResponse
    {
        SavedOpportunity::where('user_id', $request->user()->id)->where('posting_id', $posting)->delete();

        return response()->json(null, 204);
    }
}
