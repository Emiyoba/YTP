<?php

namespace App\Modules\Cvs\Services;

use App\Models\User;
use App\Modules\Cvs\Models\Cv;
use App\Modules\Cvs\Support\CvLabels;
use App\Modules\Learning\Services\Certificates;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentLanguage;
use App\Modules\Talent\Models\TalentLink;
use App\Modules\Talent\Models\TalentProfile;
use App\Modules\Talent\Models\TalentProject;
use App\Modules\Talent\Models\TalentReferee;
use App\Modules\Talent\Models\TalentSkill;
use App\Modules\Talent\Moderation\Services\TalentContentVisibility;
use App\Modules\Talent\Support\MonthDate;
use Illuminate\Support\Collection;

/**
 * Builds a CV's content from its draft and the CURRENT profile (M2 Stage 7, D-033, D-094).
 * The result is self-contained: item data and labels are copied, so a saved version never
 * depends on the profile again. It is also the preview.
 *
 * A CV can be shown to others, so custom skills and languages pass through the mandatory
 * moderation filter (D-076, D-077): restricted wording never reaches a CV.
 */
class CvSnapshotBuilder
{
    public const SCHEMA = 1;

    public function __construct(private readonly TalentContentVisibility $visibility) {}

    /** The draft a new built CV starts with: every section and item selected; headline and summary from the profile. */
    public function defaultDraft(User $user): array
    {
        $profile = TalentProfile::where('user_id', $user->id)->first();

        return [
            'contact' => ['show_email' => false, 'show_location' => false, 'phone' => null],
            'references_on_request' => false,
            'headline' => $profile?->headline,
            'summary' => $profile?->bio,
            'sections' => array_map(fn (string $key) => ['key' => $key, 'include' => true, 'exclude' => []], array_keys(CvLabels::SECTIONS)),
        ];
    }

    /** @return array<string, mixed> */
    public function build(User $user, Cv $cv): array
    {
        $draft = $cv->draft ?? $this->defaultDraft($user);
        $profile = TalentProfile::with('province')->where('user_id', $user->id)->first();
        $contact = ['name' => $user->full_name];
        if ($draft['contact']['show_email'] ?? false) {
            $contact['email'] = $user->email;
        }
        if (($draft['contact']['show_location'] ?? false) && $profile) {
            $location = implode(', ', array_filter([$profile->town, $profile->province?->name]));
            if ($location !== '') {
                $contact['location'] = $location;
            }
        }
        if (filled($draft['contact']['phone'] ?? null)) {
            $contact['phone'] = $draft['contact']['phone'];
        }

        $sections = [];
        foreach ($draft['sections'] as $section) {
            if (! ($section['include'] ?? false) || ! isset(CvLabels::SECTIONS[$section['key']])) {
                continue;
            }
            if ($section['key'] === 'referees' && ($draft['references_on_request'] ?? false)) {
                // Names are left out; the CV says references are available on request (D-096).
                $sections[] = ['key' => 'referees', 'title' => CvLabels::SECTIONS['referees'], 'on_request' => true, 'items' => []];

                continue;
            }
            $excluded = array_flip($section['exclude'] ?? []);
            $items = $this->items($user, $section['key'])->reject(fn (array $item) => isset($excluded[$item['id']]))->values()->all();
            if ($items !== []) {
                $sections[] = ['key' => $section['key'], 'title' => CvLabels::SECTIONS[$section['key']], 'items' => $items];
            }
        }

        return [
            'schema' => self::SCHEMA,
            'template' => $cv->template,
            'title' => $cv->title,
            'contact' => $contact,
            'headline' => filled($draft['headline'] ?? null) ? $draft['headline'] : null,
            'summary' => filled($draft['summary'] ?? null) ? $draft['summary'] : null,
            'sections' => $sections,
        ];
    }

    /** The ids of the user's current items in a section (for refresh and validation). @return list<string> */
    public function itemIds(User $user, string $key): array
    {
        return $this->items($user, $key)->pluck('id')->all();
    }

    /**
     * One profile section as shown to anyone other than the owner: skills and languages go through
     * TalentContentVisibility (moderated entries hidden). Also used by the registry profile view (D-098).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function sectionItems(User $user, string $key): Collection
    {
        return $this->items($user, $key);
    }

    /** @return Collection<int, array<string, mixed>> */
    private function items(User $user, string $key): Collection
    {
        $owned = fn (string $model) => $model::where('user_id', $user->id)->orderBy('position')->orderBy('created_at')->get();

        return match ($key) {
            'experience' => $owned(TalentExperience::class)->map(fn (TalentExperience $e) => [
                'id' => $e->id,
                'type' => CvLabels::experienceType($e->type),
                'title' => $e->title,
                'organisation' => $e->organisation,
                'location' => $e->location,
                'start' => MonthDate::format($e->start_date),
                'end' => MonthDate::format($e->end_date),
                'current' => (bool) $e->is_current,
                'description' => $e->description,
            ]),
            'education' => TalentEducation::with('country')->where('user_id', $user->id)->orderBy('position')->orderBy('created_at')->get()
                ->map(fn (TalentEducation $e) => [
                    'id' => $e->id,
                    'level' => CvLabels::educationLevel($e->level),
                    'qualification' => $e->qualification,
                    'institution' => $e->institution_name,
                    'field_of_study' => $e->field_of_study,
                    'location' => implode(', ', array_filter([$e->location, $e->country?->name])) ?: null,
                    'start' => MonthDate::format($e->start_date),
                    'end' => MonthDate::format($e->end_date),
                    'status' => CvLabels::educationStatus($e->status),
                    'grade' => $e->grade,
                    'description' => $e->description,
                ]),
            'certifications' => $owned(TalentCertification::class)->map(fn (TalentCertification $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'issuer' => $c->issuer,
                'issued_on' => MonthDate::format($c->issued_on),
                'expires_on' => MonthDate::format($c->expires_on),
                'credential_id' => $c->credential_id,
                // M8.8 (L8): a YTP certificate shows its verification page and label.
                'credential_url' => $c->source === TalentCertification::SOURCE_YTP && $c->credential_id !== null ? Certificates::verifyUrl($c->credential_id) : $c->credential_url,
                'issued_through_ytp' => $c->source === TalentCertification::SOURCE_YTP,
            ]),
            'skills' => $this->skills($user),
            'languages' => $this->visibility->visibleToOthers(
                TalentLanguage::with('language')->where('user_id', $user->id)->orderBy('position')->orderBy('created_at')
            )->map(fn (TalentLanguage $l) => [
                'id' => $l->id,
                'name' => $l->language?->name ?? $l->custom_name,
                'level' => CvLabels::language($l->mode, $l->level, $l->written, (bool) $l->is_first_language),
            ])->values(),
            'projects' => $owned(TalentProject::class)->map(fn (TalentProject $p) => [
                'id' => $p->id,
                'type' => CvLabels::projectType($p->type),
                'title' => $p->title,
                'role' => $p->role,
                'start' => MonthDate::format($p->start_date),
                'end' => MonthDate::format($p->end_date),
                'description' => $p->description,
                'url' => $p->url,
            ]),
            'links' => $owned(TalentLink::class)->map(fn (TalentLink $l) => [
                'id' => $l->id,
                'kind' => CvLabels::linkKind($l->kind),
                'label' => $l->label,
                'url' => $l->url,
            ]),
            'referees' => $owned(TalentReferee::class)->map(fn (TalentReferee $r) => [
                'id' => $r->id,
                'name' => $r->full_name,
                'job_title' => $r->job_title,
                'organisation' => $r->organisation,
                'relationship' => $r->relationship,
                'phone' => $r->phone,
                'email' => $r->email,
            ]),
            default => collect(),
        };
    }

    /** Top skills first, then by proficiency and name (the profile's order). */
    private function skills(User $user): Collection
    {
        $rank = array_flip(TalentSkill::PROFICIENCIES);

        return $this->visibility->visibleToOthers(TalentSkill::with('skill')->where('user_id', $user->id))
            ->sortBy([
                fn ($a, $b) => $b->is_top <=> $a->is_top,
                fn ($a, $b) => ($rank[$b->proficiency] ?? 0) <=> ($rank[$a->proficiency] ?? 0),
                fn ($a, $b) => strcasecmp((string) ($a->skill?->name ?? $a->custom_name), (string) ($b->skill?->name ?? $b->custom_name)),
            ])
            ->map(fn (TalentSkill $s) => [
                'id' => $s->id,
                'name' => $s->skill?->name ?? $s->custom_name,
                'proficiency' => CvLabels::proficiency($s->proficiency),
                'experience' => CvLabels::experienceBand($s->experience),
            ])->values();
    }
}
