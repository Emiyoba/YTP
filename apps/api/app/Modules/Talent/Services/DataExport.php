<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Credits\Models\CreditAccount;
use App\Modules\Credits\Models\CreditEntry;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Models\CvVersion;
use App\Modules\Documents\Models\Document;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Learning\Services\LearningExport;
use App\Modules\Mentorship\Models\MentorAffiliation;
use App\Modules\Mentorship\Models\MentorProfile;
use App\Modules\Mentorship\Services\MentorshipExport;
use App\Modules\Mentorship\Services\ProfilePresenter;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\SavedSearch;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentRefund;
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
use Illuminate\Support\Facades\DB;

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
            // M4.7 (D-115 F13, D-123): the person's own payments and credit history. Amounts, statuses and
            // what was bought; never provider payloads, idempotency keys or staff identities.
            'payments' => Payment::where('user_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (Payment $p) => [
                    'reference' => $p->reference, 'purpose' => $p->purpose, 'amount' => $p->money()->format(),
                    'amount_minor' => $p->amount, 'currency' => $p->currency, 'status' => $p->status->value,
                    'package' => $p->details['package_name'] ?? null, 'credits' => $p->details['credits'] ?? null,
                    'billing_country' => $p->details['billing_country'] ?? null,
                    'started_at' => $p->created_at->toIso8601ZuluString(),
                    'settled_at' => ($p->succeeded_at ?? $p->failed_at ?? $p->cancelled_at ?? $p->expired_at)?->toIso8601ZuluString(),
                    'refunds' => PaymentRefund::where('payment_id', $p->id)->orderBy('created_at')->get()
                        ->map(fn (PaymentRefund $r) => ['kind' => $r->kind, 'reason' => $r->reason, 'amount' => $r->money()->format(), 'status' => $r->status, 'at' => $r->created_at->toIso8601ZuluString()])->all(),
                ])->all(),
            'credits' => [
                'balance' => (int) (CreditAccount::where('user_id', $user->id)->value('balance') ?? 0),
                'history' => CreditEntry::with('journal')
                    ->whereIn('account_id', CreditAccount::where('user_id', $user->id)->select('id'))
                    ->orderBy('created_at')->get()
                    ->map(fn (CreditEntry $e) => [
                        'type' => $e->journal->type, 'reason' => $e->journal->reason, 'credits' => $e->amount,
                        'balance_after' => $e->balance_after, 'at' => $e->created_at->toIso8601ZuluString(),
                    ])->all(),
            ],
            // M3.9.1 (D-128): saved searches and whether job alerts go by email.
            'saved_searches' => SavedSearch::where('user_id', $user->id)->orderBy('created_at')->get()
                ->map(fn (SavedSearch $s) => [
                    'name' => $s->name, 'filters' => $s->filters, 'alerts_enabled' => $s->alerts_enabled,
                    'created_at' => $s->created_at->toIso8601ZuluString(),
                ])->all(),
            'job_alert_emails' => JobAlertPreference::find($user->id)?->email_enabled ?? true,
            // M3.10 (D-134): how often alerts come, recommendations, and how each organisation tells them
            // about new applications.
            'job_alert_preferences' => JobAlertPreference::settings($user->id),
            // M5a (D-139): allowances given to the person, and requests for more they made for an organisation.
            ...app(Entitlements::class)->forDataDownload($user),
            'application_notices' => DB::table('employer_notice_preferences as p')->join('organisations as o', 'o.id', '=', 'p.organisation_id')
                ->where('p.user_id', $user->id)->orderBy('o.name')->get(['o.name as organisation', 'p.mode'])
                ->map(fn ($r) => ['organisation' => $r->organisation, 'mode' => $r->mode])->all(),
            'registry_access' => RegistryAccess::where('subject_user_id', $user->id)->where('outcome', RegistryAccess::GRANTED)
                ->whereIn('resource_type', [RegistryAccess::PROFILE, RegistryAccess::DOCUMENT])->orderBy('created_at')->get()
                ->map(fn (RegistryAccess $a) => [
                    'role' => RegistryAccessLogger::roleLabel($a->actor_role), 'resource_type' => $a->resource_type,
                    'reason_category' => RegistryReasons::CATEGORIES[$a->reason_category] ?? null, 'reason' => $a->reason,
                    'at' => $a->created_at->toIso8601ZuluString(),
                ])->all(),
            // M7.2 (M7_1_DESIGN §7): the time zone, the adult declaration and the person's mentor profile.
            'mentorship' => [
                'time_zone' => $user->time_zone,
                'adult_declared_at' => $user->mentorship_adult_declared_at?->toIso8601ZuluString(),
                ...app(ProfilePresenter::class)->owner($user, MentorProfile::where('user_id', $user->id)->first()),
                // M7.3: the person's affiliations with organisations.
                'affiliations' => MentorAffiliation::with('organisation:id,name')->where('user_id', $user->id)->orderBy('invited_at')->get()
                    ->map(fn (MentorAffiliation $a) => [
                        'organisation' => $a->organisation->name, 'status' => $a->status, 'show_on_profile' => $a->show_on_profile,
                        'invited_at' => $a->invited_at->toIso8601ZuluString(), 'responded_at' => $a->responded_at?->toIso8601ZuluString(),
                        'ended_at' => $a->ended_at?->toIso8601ZuluString(), 'end_reason' => $a->end_reason,
                    ])->all(),
                // M7.4: requests, mentorships, openings of the shared profile and blocks the person made.
                ...app(MentorshipExport::class)->for($user),
            ],
            // M8.3 (X25): the trainer provider record and the courses the person created.
            'learning' => app(LearningExport::class)->for($user),
        ];
    }
}
