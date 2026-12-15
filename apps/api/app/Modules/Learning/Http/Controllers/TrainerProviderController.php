<?php

namespace App\Modules\Learning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Learning\Services\Providers;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A trainer's own provider record (M8.2 §11.1): needs `learning.provide` (the Training Partner role). */
class TrainerProviderController extends Controller
{
    public function __construct(private readonly Providers $providers) {}

    public function show(Request $request): JsonResponse
    {
        $provider = $this->providers->trainerRecord($request->user());

        return response()->json(['data' => $provider === null ? null : LearningPresenter::provider($provider)]);
    }

    public function store(Request $request): JsonResponse
    {
        $provider = $this->providers->createTrainer($request->user(), self::details($request, true));

        return response()->json(['data' => LearningPresenter::provider($provider)], 201);
    }

    public function update(Request $request): JsonResponse
    {
        return response()->json(['data' => LearningPresenter::provider($this->providers->updateTrainer($request->user(), self::details($request, false)))]);
    }

    public function withdraw(Request $request): JsonResponse
    {
        return response()->json(['data' => LearningPresenter::provider($this->providers->withdrawTrainer($request->user()))]);
    }

    /** @return array{public_name?: string, about?: ?string} */
    public static function details(Request $request, bool $required): array
    {
        foreach (['public_name', 'about'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => SaveTalentProfileRequest::plainText($request->input($field))]);
            }
        }

        return $request->validate([
            'public_name' => [$required ? 'required' : 'sometimes', 'string', 'min:2', 'max:120'],
            'about' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
    }
}
