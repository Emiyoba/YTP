<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Mentorship\Models\MentorTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** The mentoring topics catalogue: everyone reads the active topics; staff maintain it (M7.2). */
class MentorTopicController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => MentorTopic::active()->get(['id', 'slug', 'name', 'description'])]);
    }

    public function adminIndex(): JsonResponse
    {
        return response()->json(['data' => MentorTopic::orderBy('sort_order')->orderBy('name')->get(['id', 'slug', 'name', 'description', 'status', 'sort_order'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80', Rule::unique('mentor_topics', 'name')],
            'description' => ['required', 'string', 'min:5', 'max:300'],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000'],
        ]);
        $slug = Str::slug($data['name']);
        abort_if(MentorTopic::where('slug', $slug)->exists(), 422, 'A topic with this name already exists.');
        $topic = MentorTopic::create($data + ['slug' => $slug, 'status' => MentorTopic::ACTIVE, 'sort_order' => $data['sort_order'] ?? (int) MentorTopic::max('sort_order') + 10]);
        $this->audit->record('mentorship.topic.created', $request->user(), $topic, null, $topic->only(['name', 'description']));

        return response()->json(['data' => $topic], 201);
    }

    public function update(Request $request, MentorTopic $topic): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:80', Rule::unique('mentor_topics', 'name')->ignore($topic->id)],
            'description' => ['sometimes', 'required', 'string', 'min:5', 'max:300'],
            'status' => ['sometimes', 'required', Rule::in([MentorTopic::ACTIVE, MentorTopic::INACTIVE])],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000'],
        ]);
        $before = $topic->only(array_keys($data));
        $topic->update($data);
        $this->audit->record('mentorship.topic.updated', $request->user(), $topic, $before, $data);

        return response()->json(['data' => $topic]);
    }
}
