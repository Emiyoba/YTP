<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Models\LearningProvider;
use App\Modules\Learning\Services\Providers;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Staff decisions on learning providers (M8.2 §11.1): `learning.providers.manage`. */
class AdminProviderController extends Controller
{
    public function __construct(private readonly Providers $providers) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(LearningProvider::STATUSES)]]);
        $query = LearningProvider::with(['organisation', 'user'])->orderByRaw("CASE status WHEN 'requested' THEN 0 ELSE 1 END")->orderByDesc('updated_at')->orderBy('id');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }
        $page = $query->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (LearningProvider $p) => LearningPresenter::forStaff($p))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'counts' => LearningProvider::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(string $provider): JsonResponse
    {
        $p = LearningProvider::with(['organisation', 'user', 'events' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])->findOrFail($provider);

        return response()->json(['data' => LearningPresenter::forStaff($p) + ['history' => $p->events->map(fn ($e) => LearningPresenter::event($e))->values()]]);
    }

    public function approve(Request $request, string $provider): JsonResponse
    {
        return $this->answer($this->providers->approve($request->user(), $provider));
    }

    public function refuse(Request $request, string $provider): JsonResponse
    {
        return $this->answer($this->providers->refuse($request->user(), $provider, self::reason($request)));
    }

    public function suspend(Request $request, string $provider): JsonResponse
    {
        return $this->answer($this->providers->suspend($request->user(), $provider, self::reason($request)));
    }

    public function reinstate(Request $request, string $provider): JsonResponse
    {
        return $this->answer($this->providers->reinstate($request->user(), $provider));
    }

    private function answer(LearningProvider $p): JsonResponse
    {
        return response()->json(['data' => LearningPresenter::forStaff($p->load(['organisation', 'user']))]);
    }

    private static function reason(Request $request): string
    {
        if (is_string($request->input('reason'))) {
            $request->merge(['reason' => SaveTalentProfileRequest::plainText($request->input('reason'))]);
        }

        return $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
    }
}
