<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Http\Requests\SaveTalentProfileRequest;
use App\Modules\Talent\Http\Resources\TalentProfileResource;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Services\ProfileCompleteness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The signed-in youth's own personal profile (M2 Stage 2). */
class TalentProfileController extends Controller
{
    public function __construct(
        private readonly ProfileCompleteness $completeness,
        private readonly AuditLogger $audit,
    ) {}

    /** Viewing never creates a profile: before the first save it is null. */
    public function show(Request $request): JsonResponse
    {
        $profile = $this->profileOf($request->user());

        return response()->json([
            'profile' => $profile ? new TalentProfileResource($profile) : null,
            'completeness' => $this->completeness->for($profile, $request->user()),
        ]);
    }

    /** Creates the profile on first save, updates it afterwards. Incomplete profiles are allowed. */
    public function save(SaveTalentProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        [$profile, $created, $changed] = DB::transaction(function () use ($user, $data) {
            $profile = TalentProfile::where('user_id', $user->id)->lockForUpdate()->first();
            $created = $profile === null;
            $profile ??= new TalentProfile(['user_id' => $user->id]);
            $profile->user_id = $user->id;

            $profile->fill([
                'category' => $data['category'],
                'headline' => $data['headline'] ?? null,
                'bio' => $data['bio'] ?? null,
                'province_id' => $data['province_id'] ?? null,
                'town' => $data['town'] ?? null,
                'availability' => $data['availability'],
                'availability_note' => $data['availability_note'] ?? null,
                'open_to' => array_values(array_unique($data['open_to'] ?? [])),
            ]);
            $changed = array_keys($profile->getDirty());
            $profile->save();

            $industries = array_values($data['industries'] ?? []);
            $sync = $profile->industries()->sync($industries);
            if ($sync['attached'] || $sync['detached']) {
                $changed[] = 'industries';
            }

            $interests = array_values($data['career_interests'] ?? []);
            if ($profile->careerInterests()->pluck('title')->all() !== $interests) {
                $profile->careerInterests()->delete();
                foreach ($interests as $position => $title) {
                    $profile->careerInterests()->create(['title' => $title, 'position' => $position]);
                }
                $changed[] = 'career_interests';
            }

            return [$profile, $created, array_values(array_diff(array_unique($changed), ['user_id', 'id']))];
        });

        if ($created || $changed !== []) {
            // Field names only: never profile content (D-027).
            $this->audit->record($created ? 'talent.profile_created' : 'talent.profile_updated', $user, $profile, metadata: ['fields' => $changed]);
        }

        $profile = $profile->fresh();

        return response()->json([
            'profile' => new TalentProfileResource($profile),
            'completeness' => $this->completeness->for($profile, $request->user()),
        ], $created ? 201 : 200);
    }

    public function completeness(Request $request): JsonResponse
    {
        return response()->json($this->completeness->for($this->profileOf($request->user()), $request->user()));
    }

    private function profileOf(User $user): ?TalentProfile
    {
        return TalentProfile::where('user_id', $user->id)->first();
    }
}
