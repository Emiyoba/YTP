<?php

namespace App\Modules\Mentorship\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Services\MentorProfiles;
use App\Modules\Mentorship\Services\ProfilePresenter;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The signed-in mentor's own profile (M7.2). Routes need `mentorship.mentor`. */
class MentorProfileController extends Controller
{
    public function __construct(private readonly MentorProfiles $profiles, private readonly ProfilePresenter $present) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present->owner($request->user(), $this->profiles->of($request->user()))]);
    }

    public function save(Request $request): JsonResponse
    {
        foreach (['headline', 'bio'] as $text) {
            if (is_string($request->input($text))) {
                $request->merge([$text => SaveTalentProfileRequest::plainText($request->input($text))]);
            }
        }
        $data = $request->validate([
            'headline' => ['sometimes', 'nullable', 'string', 'min:5', 'max:120'],
            'bio' => ['sometimes', 'nullable', 'string', 'min:30', 'max:2000'],
            'experience_band' => ['sometimes', 'nullable', Rule::in(MentorProfile::EXPERIENCE)],
            'max_active_mentees' => ['sometimes', 'required', 'integer', 'between:1,20'],
            'accepting_mentees' => ['sometimes', 'required', 'boolean'],
            'discoverable' => ['sometimes', 'required', 'boolean'],
            'skills' => ['sometimes', 'array'],
            'skills.*' => ['uuid'],
            'industries' => ['sometimes', 'array'],
            'industries.*' => ['uuid'],
            'languages' => ['sometimes', 'array'],
            'languages.*' => ['uuid'],
            'topics' => ['sometimes', 'array'],
            'topics.*' => ['uuid'],
            'availability' => ['sometimes', 'array'],
            'availability.*.weekday' => ['required', 'integer', 'between:1,7'],
            'availability.*.starts_at' => ['required', 'date_format:H:i'],
            'availability.*.ends_at' => ['required', 'date_format:H:i'],
        ]);
        $profile = $this->profiles->save($request->user(), $data);

        return response()->json(['data' => $this->present->owner($request->user(), $profile)]);
    }

    public function publish(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present->owner($request->user(), $this->profiles->publish($request->user()))]);
    }

    public function pause(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present->owner($request->user(), $this->profiles->pause($request->user()))]);
    }

    public function archive(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present->owner($request->user(), $this->profiles->archive($request->user()))]);
    }

    /** How others will see the profile (the owner's preview; open discovery comes in M7.4). */
    public function preview(Request $request): JsonResponse
    {
        $profile = $this->profiles->of($request->user());
        abort_if($profile === null, 404);

        return response()->json(['data' => $this->present->discovery($profile)]);
    }
}
