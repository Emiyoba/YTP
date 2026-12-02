<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Registry\Models\RegistryAccess;
use App\Modules\Registry\Services\RegistryAccessLogger;
use App\Modules\Registry\Support\RegistryReasons;
use App\Modules\Talent\Http\Resources\CertificationResource;
use App\Modules\Talent\Http\Resources\EducationResource;
use App\Modules\Talent\Http\Resources\ExperienceResource;
use App\Modules\Talent\Http\Resources\LinkResource;
use App\Modules\Talent\Http\Resources\ProjectResource;
use App\Modules\Talent\Http\Resources\RefereeResource;
use App\Modules\Talent\Http\Resources\TalentLanguageResource;
use App\Modules\Talent\Http\Resources\TalentProfileResource;
use App\Modules\Talent\Http\Resources\TalentSkillResource;
use App\Modules\Talent\Models\ConsentRecord;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentLink;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Models\TalentReferee;
use App\Modules\Talent\Models\TalentSkill;
use Illuminate\Http\Request;

/**
 * A young person's own data, as JSON (M2 Stage 8.4, D-098). Built only from rows owned by the
 * signed-in user, using the same owner serialisers as the profile screens (so their own custom
 * entries carry their moderation status, never the restriction reason). Leaves out file contents,
 * storage keys, other users' data, staff identities, internal audit records and moderators' notes.
 */
class DataExport
{
    public const FORMAT = 'ytp-data-export/1';

    public function __construct(private readonly OwnedRecords $records) {}

    /** @return array<string, mixed> */
    public function for(User $user, Request $request): array
    {
        $resolve = fn (string $resource, iterable $rows) => $resource::collection($rows)->resolve($request);
        $owned = fn (string $model) => $this->records->list($user, $model);
        $profile = TalentProfile::where('user_id', $user->id)->first();

        return [
            'format' => self::FORMAT,
            'generated_at' => now()->toIso8601ZuluString(),
            'account' => [
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'created_at' => $user->created_at->toIso8601ZuluString(),
                'roles' => $user->roles->pluck('name')->values()->all(),
            ],
            'profile' => $profile ? (new TalentProfileResource($profile))->resolve($request) : null,
            'education' => $resolve(EducationResource::class, $owned(TalentEducation::class)->load('evidence.document')),
            'certifications' => $resolve(CertificationResource::class, $owned(TalentCertification::class)->load('evidence.document')),
            'experience' => $resolve(ExperienceResource::class, $owned(TalentExperience::class)->load('evidence.document')),
            'projects' => $resolve(ProjectResource::class, $owned(TalentProject::class)->load('evidence.document')),
            'links' => $resolve(LinkResource::class, $owned(TalentLink::class)),
            'skills' => $resolve(TalentSkillResource::class, TalentSkill::with(['skill.category', 'skill.replacedBy'])->where('user_id', $user->id)->orderBy('created_at')->get()),
            'languages' => $resolve(TalentLanguageResource::class, TalentLanguage::with('language')->where('user_id', $user->id)->orderBy('position')->get()),
            'referees' => $resolve(RefereeResource::class, $owned(TalentReferee::class)),
            'consent_history' => ConsentRecord::where('user_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (ConsentRecord $c) => [
                    'purpose' => $c->purpose, 'action' => $c->action, 'policy_version' => $c->policy_version,
                    'channel' => $c->channel, 'at' => $c->created_at->toIso8601ZuluString(),
                ])->all(),
            'documents' => Document::where('user_id', $user->id)->whereNull('deleted_at')->orderBy('created_at')->get()
                ->map(fn (Document $d) => [
                    'name' => $d->original_name, 'purpose' => $d->purpose, 'type' => $d->extension, 'size_bytes' => $d->size_bytes,
                    'scan_status' => $d->scan_status, 'uploaded_at' => $d->created_at->toIso8601ZuluString(),
                ])->all(),
            'cvs' => Cv::with('versions')->where('user_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (Cv $cv) => [
                    'title' => $cv->title, 'kind' => $cv->kind, 'template' => $cv->template, 'draft' => $cv->draft,
                    'created_at' => $cv->created_at->toIso8601ZuluString(),
                    'versions' => $cv->versions->sortBy('version_number')->values()->map(fn (CvVersion $v) => [
                        'version_number' => $v->version_number, 'source' => $v->source,
                        'saved_at' => $v->created_at->toIso8601ZuluString(), 'content' => $v->content,
                    ])->all(),
                ])->all(),
            'registry_access' => RegistryAccess::where('subject_user_id', $user->id)->where('outcome', RegistryAccess::GRANTED)
                ->whereIn('resource_type', [RegistryAccess::PROFILE, RegistryAccess::DOCUMENT])->orderBy('created_at')->get()
                ->map(fn (RegistryAccess $a) => [
                    'role' => RegistryAccessLogger::roleLabel($a->actor_role), 'resource_type' => $a->resource_type,
                    'reason_category' => RegistryReasons::CATEGORIES[$a->reason_category] ?? null, 'reason' => $a->reason,
                    'at' => $a->created_at->toIso8601ZuluString(),
                ])->all(),
        ];
    }
}
