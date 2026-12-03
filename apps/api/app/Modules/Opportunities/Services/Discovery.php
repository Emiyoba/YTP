<?php

namespace App\Modules\Opportunities\Services;

use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\PostingSkill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Public opportunity discovery (M3.4, D-102 item D4, D-106). Shows published postings from their
 * opening date until they close; closed postings stay viewable, marked closed, for 30 days after
 * closing and then drop out. Never touches young people's profiles. Never shows who in the
 * organisation created a posting.
 */
class Discovery
{
    public const CLOSED_VISIBLE_DAYS = 30;

    public const CLOSING_SOON_DAYS = 7;

    public const PER_PAGE = 20;

    /** @return Builder<Posting> postings anyone may see */
    public function visible(): Builder
    {
        $today = now(SavePostingRequest::TIMEZONE)->toDateString();
        $closedSince = now()->subDays(self::CLOSED_VISIBLE_DAYS);

        return Posting::query()
            ->whereIn('postings.status', [Posting::PUBLISHED, Posting::CLOSED, Posting::ARCHIVED])
            ->whereNotNull('postings.published_at')
            ->where('postings.opens_on', '<=', $today)
            // M3.6: hidden or removed postings and suspended organisations are not public.
            ->where('postings.moderation_status', Posting::VISIBLE)
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('organisations as visible_org')
                ->whereColumn('visible_org.id', 'postings.organisation_id')->whereNull('visible_org.suspended_at'))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $open) => $open->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now()))
                ->orWhere(DB::raw('COALESCE(postings.closed_at, postings.closes_at)'), '>=', $closedSince));
    }

    /**
     * Search and filters. `q` uses PostgreSQL full-text search (websearch syntax) over title,
     * skills and description.
     *
     * @param  array<string, mixed>  $f
     * @return Builder<Posting>
     */
    public function search(array $f): Builder
    {
        $query = $this->visible()->select('postings.*')
            ->join('organisations', 'organisations.id', '=', 'postings.organisation_id')
            ->with(['organisation.logo', 'organisation.province', 'province']);

        if (! empty($f['q'])) {
            $query->whereRaw("postings.search_vector @@ websearch_to_tsquery('english', ?)", [$f['q']]);
        }
        if (! empty($f['type'])) {
            $query->where('postings.type', $f['type']);
        }
        if (! empty($f['remote'])) {
            $query->where('postings.work_arrangement', 'remote');
        } elseif (! empty($f['province'])) {
            $query->where('postings.province_id', $f['province']);
        }
        foreach (['arrangement' => 'work_arrangement', 'experience' => 'experience_level'] as $key => $column) {
            if (! empty($f[$key])) {
                $query->where("postings.{$column}", $f[$key]);
            }
        }
        if (! empty($f['industry'])) {
            $query->where('organisations.industry_id', $f['industry']);
        }
        if (($f['paid'] ?? null) === 'unpaid') {
            $query->where('postings.type', 'internship')->where('postings.is_paid', false);
        } elseif (($f['paid'] ?? null) === 'paid') {
            // Jobs are paid; internships only when declared paid.
            $query->where(fn (Builder $q) => $q->where('postings.type', 'job')->orWhere('postings.is_paid', true));
        }
        if (! empty($f['closing_soon'])) {
            $query->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
                ->where('postings.closes_at', '<=', now()->addDays(self::CLOSING_SOON_DAYS));
        }

        // Open postings first. Then the chosen order: closing soonest, newest, or (the default when
        // searching) best match, with the most recently published after that.
        $query->orderByRaw("CASE WHEN postings.status = 'published' AND postings.closes_at > now() THEN 0 ELSE 1 END");
        $sort = $f['sort'] ?? (empty($f['q']) ? 'newest' : 'relevance');
        if ($sort === 'closing') {
            $query->orderBy('postings.closes_at');
        } elseif ($sort === 'relevance' && ! empty($f['q'])) {
            $query->orderByRaw("ts_rank(postings.search_vector, websearch_to_tsquery('english', ?)) DESC", [$f['q']]);
        }

        return $query->orderByDesc('postings.published_at')->orderBy('postings.id');
    }

    /**
     * Up to 4 other open postings like this one: the same type and province first, then the same
     * type or the same province, newest first (D-109).
     *
     * @return Collection<int, Posting>
     */
    public function similar(Posting $posting): Collection
    {
        return $this->visible()->with(['organisation.logo', 'organisation.province', 'province'])
            ->whereKeyNot($posting->id)
            ->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->where(fn (Builder $q) => $q->where('postings.type', $posting->type)
                ->when($posting->province_id, fn (Builder $p) => $p->orWhere('postings.province_id', $posting->province_id)))
            ->orderByRaw('CASE WHEN postings.type = ? AND postings.province_id IS NOT DISTINCT FROM ? THEN 0 WHEN postings.type = ? THEN 1 ELSE 2 END',
                [$posting->type, $posting->province_id, $posting->type])
            ->orderByDesc('postings.published_at')
            ->limit(4)->get();
    }

    /** A listing card. @return array<string, mixed> */
    public function summary(Posting $p): array
    {
        return [
            'id' => $p->id,
            'type' => $p->type,
            'title' => $p->title,
            'status' => $p->isOpen() ? 'open' : 'closed',
            'organisation' => $this->organisation($p->organisation),
            'province' => $p->province?->name,
            'town' => $p->town,
            'work_arrangement' => $p->work_arrangement,
            'employment_type' => $p->employment_type,
            'experience_level' => $p->experience_level,
            'is_paid' => $p->type === 'job' ? null : $p->is_paid,
            'pay' => $p->pay_min === null ? null : ['min' => $p->pay_min, 'max' => $p->pay_max, 'period' => $p->pay_period],
            'duration_weeks' => $p->duration_weeks,
            'openings' => $p->openings,
            'closing_date' => $p->closes_at?->setTimezone(SavePostingRequest::TIMEZONE)->toDateString(),
            // The exact closing moment, for the countdown (D-109).
            'closes_at' => $p->closes_at?->toIso8601ZuluString(),
            'published_at' => $p->published_at?->toIso8601ZuluString(),
        ];
    }

    /** The full public posting. @return array<string, mixed> */
    public function detail(Posting $p): array
    {
        $p->loadMissing(['skills.skill', 'revisions']);

        return $this->summary($p) + [
            'description' => $p->description,
            'responsibilities' => $p->responsibilities,
            'requirements' => $p->requirements,
            'education_level' => $p->education_level,
            'openings' => $p->openings,
            'opens_on' => $p->opens_on?->toDateString(),
            'supervisor_role' => $p->supervisor_role,
            'learning_objectives' => $p->learning_objectives,
            'counts_as_attachment' => $p->counts_as_attachment,
            'questions' => $p->questions ?? [],
            'skills' => $p->skills->map(fn (PostingSkill $s) => $s->skill?->name ?? $s->custom_name)->values()->all(),
            // Applicants are told about changed terms (M3_PLAN §M3.3): the dates of changes are public.
            'terms_changed_at' => $p->revisions->map(fn ($r) => $r->created_at->toIso8601ZuluString())->values()->all(),
        ];
    }

    /** An organisation as shown with its postings. @return array<string, mixed> */
    public function organisation(Organisation $o): array
    {
        $logo = $o->logo;

        return [
            'id' => $o->id,
            'name' => $o->name,
            'logo_url' => $logo !== null && $logo->purpose === 'organisation_logo' && $logo->isUsable()
                ? url("/api/v1/organisations/{$o->id}/logo").'?v='.substr($logo->id, 0, 8) : null,
            // "Verified organisation" with the date, or nothing (M3_PLAN §M3.2).
            'verified_at' => $o->isVerified() ? $o->verified_at?->toIso8601ZuluString() : null,
            'location' => implode(', ', array_filter([$o->town, $o->province?->name])) ?: null,
        ];
    }
}
