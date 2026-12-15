<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningVideoHost as VideoHost;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The video host allow-list (M8.3, C5, Z4): `learning.providers.manage`. Hosts are switched off, never deleted. */
class AdminVideoHostController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => VideoHost::orderBy('name')->get()->map(fn ($h) => CoursePresenter::host($h))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, null);
        $host = VideoHost::create([...$data, 'active' => true]);
        $this->audit->record('learning.video_host.created', $request->user(), $host, after: $data, metadata: ['video_host_id' => $host->id]);

        return response()->json(['data' => CoursePresenter::host($host)], 201);
    }

    public function update(Request $request, string $host): JsonResponse
    {
        $model = VideoHost::findOrFail($host);
        $data = $this->validated($request, $model);
        if ($model->key !== null) {
            unset($data['domains']); // the seeded hosts' addresses are normalised by code; their domains stay
        }
        $before = $model->only(array_keys($data));
        $model->update($data);
        $this->audit->record('learning.video_host.updated', $request->user(), $model, before: $before, after: $data, metadata: ['video_host_id' => $model->id]);

        return response()->json(['data' => CoursePresenter::host($model)]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?VideoHost $host): array
    {
        if (is_string($request->input('name'))) {
            $request->merge(['name' => SaveTalentProfileRequest::plainText($request->input('name'))]);
        }
        $data = $request->validate([
            'name' => [$host ? 'sometimes' : 'required', 'string', 'min:2', 'max:60', Rule::unique('learning_video_hosts', 'name')->ignore($host?->id)],
            'domains' => [$host ? 'sometimes' : 'required', 'array', 'min:1', 'max:6'],
            'domains.*' => ['string', 'max:100'],
            'active' => ['sometimes', 'boolean'],
        ]);
        if (isset($data['domains'])) {
            $data['domains'] = array_values(array_unique(array_map(fn ($d) => strtolower(trim((string) $d)), $data['domains'])));
            foreach ($data['domains'] as $d) {
                if (! preg_match('/^(?=.{4,100}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $d)) {
                    throw ValidationException::withMessages(['domains' => 'Give site names such as video.example.org, without https:// or a path.']);
                }
            }
        }

        return $data;
    }
}
