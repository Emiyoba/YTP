<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Course categories (M8.2, Z7): staff with `learning.providers.manage` maintain the seeded list. Never deleted. */
class AdminCategoryController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => LearningCategory::ordered()->get(['id', 'slug', 'name', 'sort_order', 'active'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:80', Rule::unique('learning_categories', 'name')],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000'],
        ]);
        $slug = Str::slug($data['name']);
        abort_if($slug === '' || LearningCategory::where('slug', $slug)->exists(), 422, 'A category with this name already exists.');
        $category = LearningCategory::create([
            'name' => $data['name'], 'slug' => $slug, 'active' => true,
            'sort_order' => $data['sort_order'] ?? (int) LearningCategory::max('sort_order') + 10,
        ]);
        $this->audit->record('learning.category.created', $request->user(), $category, null, $category->only(['name', 'sort_order']));

        return response()->json(['data' => $category->only(['id', 'slug', 'name', 'sort_order', 'active'])], 201);
    }

    public function update(Request $request, LearningCategory $category): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:80', Rule::unique('learning_categories', 'name')->ignore($category->id)],
            'sort_order' => ['sometimes', 'integer', 'between:0,1000'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $before = $category->only(array_keys($data));
        $category->update($data);
        $this->audit->record('learning.category.updated', $request->user(), $category, $before, $data);

        return response()->json(['data' => $category->only(['id', 'slug', 'name', 'sort_order', 'active'])]);
    }
}
