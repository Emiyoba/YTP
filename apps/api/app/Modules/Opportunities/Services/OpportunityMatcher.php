<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\SavedSearch;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Who should hear about an opportunity, and which opportunities suit a person (M3.10, D-134 T5).
 *  - Saved-search alerts reuse the public search (Discovery::search), so an alert never shows what the
 *    public list would not.
 *  - Recommendations use only the person's own Talent Profile and are shown only to them:
 *      the kind of work they are open to must match (jobs; internships; attachments = internships that
 *      count as an attachment), and their province must match unless the opportunity is remote, and at
 *      least one skill (catalogue or custom, compared by name) or career interest (against the title and
 *      description) must match. More matching skills rank higher.
 */
class OpportunityMatcher
{
    public const RECOMMENDED_LISTED = 10;

    /** How many matching skills or interests are named in a reason. */
    private const REASONS_NAMED = 3;

    public function __construct(private readonly Discovery $discovery) {}

    /** Whether the posting is in the public list and open for applications now. */
    public function isOpenPublic(Posting $posting): bool
    {
        return $this->discovery->visible()->whereKey($posting->id)
            ->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())->exists();
    }

    /**
     * Saved searches with alerts on that match the posting: user id => saved search id (the oldest).
     *
     * @return array<string, string>
     */
    public function alertMatches(Posting $posting, ?string $frequency = null): array
    {
        $found = [];
        $searches = SavedSearch::query()->where('alerts_enabled', true)->where('alerts_since', '<', $posting->published_at)
            ->whereIn('user_id', User::query()->select('id')->where('status', 'active'))
            ->when($frequency, fn ($q) => $this->whereFrequency($q, 'saved_searches.user_id', $frequency))
            ->orderBy('created_at')->orderBy('id');
        foreach ($searches->lazy(200) as $search) {
            if (isset($found[$search->user_id])) {
                continue;
            }
            if ($this->discovery->search($search->filters)->where('postings.id', $posting->id)->exists()) {
                $found[$search->user_id] = $search->id;
            }
        }

        return $found;
    }

    /**
     * People whose profile matches the posting, with recommendations on: user id => score.
     *
     * @return array<string, int>
     */
    public function recommendationMatches(Posting $posting, ?string $frequency = null): array
    {
        $kinds = self::kindsFor($posting);
        $postingKeys = $this->postingSkillKeys($posting->id);
        $rows = DB::table('talent_profiles as tp')
            ->join('users as u', 'u.id', '=', 'tp.user_id')
            ->leftJoin('job_alert_preferences as jp', 'jp.user_id', '=', 'tp.user_id')
            ->where('u.status', 'active')
            ->whereRaw('COALESCE(jp.recommendations_enabled, true)')
            ->when($frequency, fn ($q) => $q->whereRaw("COALESCE(jp.frequency, 'instant') = ?", [$frequency]))
            ->whereRaw('jsonb_exists_any(tp.open_to, ?::text[])', ['{'.implode(',', $kinds).'}'])
            ->when($posting->work_arrangement !== 'remote', fn ($q) => $q->where('tp.province_id', $posting->province_id))
            ->select('tp.user_id')
            ->selectRaw("({$this->skillCountSql('tp.user_id')}) AS skills", [$postingKeys === [] ? '{}' : '{'.implode(',', array_map(self::pgQuote(...), $postingKeys)).'}'])
            ->selectRaw("(SELECT count(*) FROM talent_career_interests ci WHERE ci.talent_profile_id = tp.id
                AND (SELECT search_vector FROM postings WHERE id = ?) @@ plainto_tsquery('english', ci.title)) AS interests", [$posting->id])
            ->get();

        $found = [];
        foreach ($rows as $r) {
            $score = 2 * (int) $r->skills + (int) $r->interests;
            if ($score > 0) {
                $found[$r->user_id] = $score;
            }
        }

        return $found;
    }

    /**
     * The person's recommended open opportunities, best first, each with a short reason; empty when
     * recommendations are off or the profile has nothing to match.
     *
     * @return array{state: string, items: list<array{posting: Posting, reason: string}>}
     */
    public function recommendedFor(User $user): array
    {
        if (! JobAlertPreference::settings($user->id)['recommendations_enabled']) {
            return ['state' => 'off', 'items' => []];
        }
        $profile = DB::table('talent_profiles')->where('user_id', $user->id)->first();
        if ($profile === null) {
            return ['state' => 'no_profile', 'items' => []];
        }
        $openTo = json_decode((string) $profile->open_to, true) ?: [];
        $kinds = array_values(array_intersect($openTo, ['jobs', 'internships', 'attachments']));
        $skills = $this->userSkills($user->id);
        $interests = DB::table('talent_career_interests')->where('talent_profile_id', $profile->id)->orderBy('position')->pluck('title')->all();
        if ($kinds === [] || ($skills === [] && $interests === [])) {
            return ['state' => 'incomplete', 'items' => []];
        }

        $keys = '{'.implode(',', array_map(self::pgQuote(...), array_keys($skills))).'}';
        $query = $this->discovery->search([])
            ->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->whereNotIn('postings.id', Application::query()->select('posting_id')->where('user_id', $user->id))
            ->where(function ($q) use ($kinds) {
                if (in_array('jobs', $kinds, true)) {
                    $q->orWhere('postings.type', 'job');
                }
                if (in_array('internships', $kinds, true)) {
                    $q->orWhere('postings.type', 'internship');
                }
                if (in_array('attachments', $kinds, true)) {
                    $q->orWhere(fn ($w) => $w->where('postings.type', 'internship')->where('postings.counts_as_attachment', true));
                }
            })
            ->where(fn ($q) => $q->where('postings.work_arrangement', 'remote')->orWhere('postings.province_id', $profile->province_id));

        $skillSql = '(SELECT count(DISTINCT COALESCE(s.name_key, ps.custom_key)) FROM posting_skills ps LEFT JOIN skills s ON s.id = ps.skill_id
            WHERE ps.posting_id = postings.id AND COALESCE(s.name_key, ps.custom_key) = ANY(?::text[]))';
        $interestSql = $interests === [] ? '0' : '('.implode(' + ', array_fill(0, count($interests),
            "CASE WHEN postings.search_vector @@ plainto_tsquery('english', ?) THEN 1 ELSE 0 END")).')';
        $query->reorder()
            ->selectRaw("{$skillSql} AS matched_skills", [$keys])
            ->selectRaw("{$interestSql} AS matched_interests", $interests)
            ->whereRaw("(2 * {$skillSql} + {$interestSql}) > 0", array_merge([$keys], $interests))
            ->orderByRaw("(2 * {$skillSql} + {$interestSql}) DESC", array_merge([$keys], $interests))
            ->orderByDesc('postings.published_at')->orderBy('postings.id')
            ->limit(self::RECOMMENDED_LISTED);

        $items = [];
        foreach ($query->get() as $posting) {
            $items[] = ['posting' => $posting, 'reason' => $this->reason($posting, $skills, $interests)];
        }

        return ['state' => 'ready', 'items' => $items];
    }

    /** "Matches your skills: Bookkeeping, Excel · Lusaka" */
    public function reason(Posting $posting, array $userSkills, array $interests): string
    {
        $postingKeys = $this->postingSkillKeys($posting->id);
        $named = array_values(array_intersect_key($userSkills, array_flip($postingKeys)));
        $parts = [];
        if ($named !== []) {
            $shown = array_slice($named, 0, self::REASONS_NAMED);
            $parts[] = (count($named) === 1 ? 'Matches your skill: ' : 'Matches your skills: ').implode(', ', $shown);
        } else {
            $matched = array_values(array_filter($interests, fn (string $title) => DB::table('postings')->where('id', $posting->id)
                ->whereRaw("search_vector @@ plainto_tsquery('english', ?)", [$title])->exists()));
            if ($matched !== []) {
                $parts[] = 'Matches your career interest: '.implode(', ', array_slice($matched, 0, self::REASONS_NAMED));
            }
        }
        $parts[] = $posting->work_arrangement === 'remote' ? 'Remote' : ($posting->province?->name ?? 'Your province');

        return implode(' · ', $parts);
    }

    /** The person's skills: name key => name as they wrote it or as in the catalogue. @return array<string, string> */
    public function userSkills(string $userId): array
    {
        return DB::table('talent_skills as ts')->leftJoin('skills as s', 's.id', '=', 'ts.skill_id')->where('ts.user_id', $userId)
            ->orderByDesc('ts.is_top')->orderBy('ts.position')
            ->selectRaw('COALESCE(s.name_key, ts.custom_key) AS k, COALESCE(s.name, ts.custom_name) AS n')
            ->get()->filter(fn ($r) => $r->k !== null)->pluck('n', 'k')->all();
    }

    /** @return list<string> the posting's skills, compared by name key */
    private function postingSkillKeys(string $postingId): array
    {
        return DB::table('posting_skills as ps')->leftJoin('skills as s', 's.id', '=', 'ps.skill_id')->where('ps.posting_id', $postingId)
            ->selectRaw('COALESCE(s.name_key, ps.custom_key) AS k')->pluck('k')->filter()->unique()->values()->all();
    }

    private function skillCountSql(string $userColumn): string
    {
        return "SELECT count(DISTINCT COALESCE(s.name_key, ts.custom_key)) FROM talent_skills ts LEFT JOIN skills s ON s.id = ts.skill_id
            WHERE ts.user_id = {$userColumn} AND COALESCE(s.name_key, ts.custom_key) = ANY(?::text[])";
    }

    private function whereFrequency(mixed $query, string $userColumn, string $frequency): mixed
    {
        return $frequency === JobAlertPreference::INSTANT
            ? $query->whereNotIn($userColumn, fn (QueryBuilder $q) => $q->select('user_id')->from('job_alert_preferences')->where('frequency', JobAlertPreference::DAILY))
            : $query->whereIn($userColumn, fn (QueryBuilder $q) => $q->select('user_id')->from('job_alert_preferences')->where('frequency', JobAlertPreference::DAILY));
    }

    /** @return list<string> the profile "open to" values this posting suits */
    public static function kindsFor(Posting $posting): array
    {
        if ($posting->type === 'job') {
            return ['jobs'];
        }

        return $posting->counts_as_attachment ? ['internships', 'attachments'] : ['internships'];
    }

    /** Quotes one element of a PostgreSQL text array literal. */
    private static function pgQuote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }
}
