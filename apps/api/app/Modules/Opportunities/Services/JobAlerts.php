<?php

namespace App\Modules\Opportunities\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\JobAlertDelivery;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\SavedOpportunity;
use App\Modules\Opportunities\Models\SavedSearch;
use App\Modules\Opportunities\Notifications\JobAlertNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saved searches and job alerts (M3.9.1, M3_9_PLAN §2A, D-128 J1–J4).
 *  - Alerts reuse the public search (Discovery::search), so an alert never shows what the public list
 *    would not: hidden or removed postings and suspended organisations are left out.
 *  - Only open postings published since the alert was turned on; each posting once per person; never
 *    one the person saved or applied for.
 *  - M3.10 (D-134): straight away by default (instant(), on publication and through the five-minute
 *    sweep), with recommendations from the Talent Profile; "once a day" people get one notice per day
 *    (key job-alerts:{person}:{day}) from the 07:30 round, which also emails what the daily limit held back.
 */
class JobAlerts
{
    public const LISTED = 10;

    /** M3.10 (D-134 T4): emails sent straight away per person and Lusaka day; more wait for the morning. */
    public const DAILY_EMAIL_LIMIT = 10;

    public function __construct(
        private readonly Discovery $discovery,
        private readonly AuditLogger $audit,
        private readonly OpportunityMatcher $matcher,
    ) {}

    /** @param array<string, mixed> $filters */
    public function create(User $user, string $name, array $filters, bool $alerts): SavedSearch
    {
        return DB::transaction(function () use ($user, $name, $filters, $alerts) {
            User::whereKey($user->id)->lockForUpdate()->first();
            if (SavedSearch::where('user_id', $user->id)->count() >= SavedSearch::MAX_PER_PERSON) {
                throw ValidationException::withMessages(['name' => 'You can keep at most '.SavedSearch::MAX_PER_PERSON.' saved searches. Delete one first.']);
            }
            $this->assertAlertRoom($user, $alerts, null);
            $search = SavedSearch::create([
                'user_id' => $user->id, 'name' => trim($name), 'filters' => $filters,
                'alerts_enabled' => $alerts, 'alerts_since' => $alerts ? now() : null,
            ]);
            $this->audit->record('job_alerts.search_saved', $user, $search, metadata: ['alerts' => $alerts]);

            return $search;
        });
    }

    public function update(User $user, SavedSearch $search, ?string $name, ?bool $alerts): SavedSearch
    {
        return DB::transaction(function () use ($user, $search, $name, $alerts) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $locked = SavedSearch::whereKey($search->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if ($name !== null) {
                $locked->name = trim($name);
            }
            if ($alerts !== null && $alerts !== $locked->alerts_enabled) {
                $this->assertAlertRoom($user, $alerts, $locked->id);
                $locked->alerts_enabled = $alerts;
                // Turning alerts on again starts from now: only postings published from then on.
                $locked->alerts_since = $alerts ? now() : $locked->alerts_since;
                $this->audit->record($alerts ? 'job_alerts.turned_on' : 'job_alerts.turned_off', $user, $locked);
            }
            $locked->save();

            return $locked;
        });
    }

    private function assertAlertRoom(User $user, bool $alerts, ?string $except): void
    {
        if (! $alerts) {
            return;
        }
        $on = SavedSearch::where('user_id', $user->id)->where('alerts_enabled', true)->when($except, fn ($q) => $q->whereKeyNot($except))->count();
        if ($on >= SavedSearch::MAX_WITH_ALERTS) {
            throw ValidationException::withMessages(['alerts_enabled' => 'You can have alerts on for at most '.SavedSearch::MAX_WITH_ALERTS.' saved searches. Turn one off first.']);
        }
    }

    public function delete(User $user, SavedSearch $search): void
    {
        SavedSearch::whereKey($search->id)->where('user_id', $user->id)->delete();
        $this->audit->record('job_alerts.search_deleted', $user, metadata: ['saved_search_id' => $search->id]);
    }

    public function setEmail(User $user, bool $enabled, string $how = 'settings'): JobAlertPreference
    {
        $preference = JobAlertPreference::for($user->id);
        if ($preference->email_enabled !== $enabled) {
            $preference->forceFill(['email_enabled' => $enabled, 'email_changed_at' => now()])->save();
            $this->audit->record($enabled ? 'job_alerts.email_on' : 'job_alerts.email_off', $user, metadata: ['via' => $how]);
        }

        return $preference;
    }

    /** The one-click unsubscribe link (no sign-in). @return bool whether the token was known */
    public function unsubscribe(string $token): bool
    {
        $preference = JobAlertPreference::where('unsubscribe_token', $token)->first();
        $user = $preference === null ? null : User::find($preference->user_id);
        if ($user === null) {
            return false;
        }
        $this->setEmail($user, false, 'unsubscribe_link');
        $this->setPreferences($user, ['recommendations_email' => false], 'unsubscribe_link');

        return true;
    }

    /**
     * M3.10 (D-134 T3, T6): how often alerts come, and recommendations in YTP and by email.
     *
     * @param  array{frequency?: string, recommendations_enabled?: bool, recommendations_email?: bool}  $changes
     */
    public function setPreferences(User $user, array $changes, string $how = 'settings'): JobAlertPreference
    {
        return DB::transaction(function () use ($user, $changes, $how) {
            JobAlertPreference::for($user->id);
            $preference = JobAlertPreference::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $changed = [];
            foreach (['frequency', 'recommendations_enabled', 'recommendations_email'] as $field) {
                if (array_key_exists($field, $changes) && $preference->{$field} !== $changes[$field]) {
                    $preference->{$field} = $changes[$field];
                    $changed[$field] = $changes[$field];
                }
            }
            if ($changed === []) {
                return $preference;
            }
            if (array_key_exists('recommendations_enabled', $changed) || array_key_exists('recommendations_email', $changed)) {
                $preference->recommendations_changed_at = now();
            }
            $preference->save();
            $this->audit->record('job_alerts.preferences_changed', $user, metadata: $changed + ['via' => $how]);

            return $preference;
        });
    }

    /**
     * The postings a saved search would alert now (before the once-only and saved or applied checks).
     *
     * @return Collection<int, Posting>
     */
    public function matches(SavedSearch $search)
    {
        return $this->discovery->search($search->filters)
            ->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->where('postings.published_at', '>', $search->alerts_since)
            ->reorder()->orderByDesc('postings.published_at')->orderBy('postings.id')
            ->limit(200)->get();
    }

    /**
     * M3.10.2–M3.10.3 (D-134 T3–T5): tells people about a newly public posting straight away, once.
     * Saved-search alerts and profile recommendations for people who chose "straight away"; an
     * opportunity found both ways is sent once, as an alert. Each person gets at most
     * DAILY_EMAIL_LIMIT such emails per Lusaka day; further ones are shown in YTP at once and emailed
     * together the next morning. Returns null if the posting is not public yet or was already matched.
     *
     * @return array{alerted: int, recommended: int}|null
     */
    public function instant(Posting $posting): ?array
    {
        $posting->refresh();
        if (! $this->matcher->isOpenPublic($posting)) {
            return null;
        }
        if (DB::table('opportunity_match_runs')->insertOrIgnore(['posting_id' => $posting->id, 'matched_at' => now()]) === 0) {
            return null;
        }
        $alerts = $this->matcher->alertMatches($posting, JobAlertPreference::INSTANT);
        $recommended = array_diff_key($this->matcher->recommendationMatches($posting, JobAlertPreference::INSTANT), $alerts);
        $counts = ['alerted' => 0, 'recommended' => 0];
        $posting->loadMissing('organisation', 'province');
        foreach (User::whereIn('id', array_keys($alerts + $recommended))->where('status', 'active')->get() as $user) {
            $isAlert = isset($alerts[$user->id]);
            $sent = $this->sendInstant($user, $posting, $isAlert ? JobAlertDelivery::ALERT : JobAlertDelivery::RECOMMENDATION, $alerts[$user->id] ?? null);
            $counts[$isAlert ? 'alerted' : 'recommended'] += (int) $sent;
        }
        DB::table('opportunity_match_runs')->where('posting_id', $posting->id)->update($counts);

        return $counts;
    }

    private function sendInstant(User $user, Posting $posting, string $source, ?string $searchId): bool
    {
        return DB::transaction(function () use ($user, $posting, $source, $searchId) {
            // The person's row serialises their deliveries, so the daily email limit holds.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->alreadyKnown($user->id, $posting->id)) {
                return false;
            }
            $settings = JobAlertPreference::settings($user->id);
            $wantsEmail = $source === JobAlertDelivery::RECOMMENDATION ? $settings['recommendations_email'] : $settings['email_enabled'];
            $emailedToday = JobAlertDelivery::where('user_id', $user->id)->where('emailed', true)->where('channel', 'instant')
                ->where('created_at', '>=', now('Africa/Lusaka')->startOfDay()->utc())->count();
            $email = $wantsEmail && $emailedToday < self::DAILY_EMAIL_LIMIT;
            JobAlertDelivery::create([
                'user_id' => $user->id, 'posting_id' => $posting->id, 'saved_search_id' => $searchId,
                'source' => $source, 'channel' => 'instant', 'emailed' => $email, 'email_pending' => $wantsEmail && ! $email,
            ]);
            $search = $searchId === null ? null : SavedSearch::find($searchId);
            Notification::send($user, $this->postingNotice($posting, $source, $search?->name, $user, $email ? ['mail', 'database'] : ['database']));

            return true;
        });
    }

    /** Already sent, saved or applied for: never told again. */
    private function alreadyKnown(string $userId, string $postingId): bool
    {
        return JobAlertDelivery::where('user_id', $userId)->where('posting_id', $postingId)->exists()
            || SavedOpportunity::where('user_id', $userId)->where('posting_id', $postingId)->exists()
            || Application::where('user_id', $userId)->where('posting_id', $postingId)->exists();
    }

    /** @param list<string> $channels */
    private function postingNotice(Posting $posting, string $source, ?string $searchName, User $user, array $channels): JobAlertNotice
    {
        $closes = 'Applications close on '.$posting->closes_at->copy()->setTimezone('Africa/Lusaka')->format('j F Y').'.';
        $place = "{$posting->title} at {$posting->organisation->name}";
        if ($source === JobAlertDelivery::ALERT) {
            return new JobAlertNotice('job_alert', 'talent', "New opportunity: {$posting->title}",
                [$searchName === null ? "{$place} matches your saved search." : "{$place} matches your saved search \"{$searchName}\".", $closes],
                "/opportunities/{$posting->id}", null, $channels, ['posting_id' => $posting->id]);
        }
        $interests = DB::table('talent_career_interests as ci')->join('talent_profiles as tp', 'tp.id', '=', 'ci.talent_profile_id')
            ->where('tp.user_id', $user->id)->orderBy('ci.position')->pluck('ci.title')->all();
        $reason = $this->matcher->reason($posting, $this->matcher->userSkills($user->id), $interests);

        return new JobAlertNotice('recommendation', 'talent', "Recommended for you: {$posting->title}",
            ["{$place} matches your Talent Profile. {$reason}.", $closes],
            "/opportunities/{$posting->id}", null, $channels, ['posting_id' => $posting->id]);
    }

    /**
     * The five-minute sweep: matches postings that became public without being matched (an opening date
     * in the future at publication, or a lost queued job). Only postings published in the last 7 days.
     */
    public function sweep(): int
    {
        $done = 0;
        $ids = $this->discovery->visible()->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->where('postings.published_at', '>', now()->subDays(7))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('opportunity_match_runs as r')->whereColumn('r.posting_id', 'postings.id'))
            ->limit(100)->pluck('postings.id');
        foreach (Posting::whereIn('id', $ids)->get() as $posting) {
            $done += (int) ($this->instant($posting) !== null);
        }

        return $done;
    }

    /**
     * The daily round (scheduled at 07:30 Lusaka):
     *  - people who chose "once a day": one notice with every new saved-search match and recommendation;
     *  - everyone whose instant emails were held back by the daily limit: one email listing them (they
     *    were already shown in YTP).
     * Each kind carries a key per person and day, so a second run sends nothing again.
     *
     * @return array{people: int, postings: int, summaries: int}
     */
    public function dailyRound(): array
    {
        $counts = ['people' => 0, 'postings' => 0, 'summaries' => 0];
        $day = now('Africa/Lusaka')->toDateString();

        // Recommendations for "once a day" people, from postings published in the last two days.
        $recommended = [];   // user id => [posting id => posting]
        $recent = $this->discovery->visible()->where('postings.status', Posting::PUBLISHED)->where('postings.closes_at', '>', now())
            ->where('postings.published_at', '>', now()->subDays(2))->get();
        foreach ($recent as $posting) {
            foreach (array_keys($this->matcher->recommendationMatches($posting, JobAlertPreference::DAILY)) as $userId) {
                $recommended[$userId][$posting->id] = $posting;
            }
        }

        $alertUsers = SavedSearch::where('alerts_enabled', true)->distinct()->pluck('user_id')
            ->filter(fn (string $id) => JobAlertPreference::settings($id)['frequency'] === JobAlertPreference::DAILY);
        foreach (User::whereIn('id', $alertUsers->merge(array_keys($recommended))->unique())->where('status', 'active')->get() as $user) {
            $key = "job-alerts:{$user->id}:{$day}";
            if ($user->notifications()->where('data->key', $key)->exists()) {
                continue;
            }
            $searches = SavedSearch::where('user_id', $user->id)->where('alerts_enabled', true)->orderBy('created_at')->get();
            $excluded = JobAlertDelivery::where('user_id', $user->id)->pluck('posting_id')
                ->merge(SavedOpportunity::where('user_id', $user->id)->pluck('posting_id'))
                ->merge(Application::where('user_id', $user->id)->pluck('posting_id'))->flip();
            $found = [];   // posting id => [posting, saved search id or null, source]
            foreach ($searches as $search) {
                foreach ($this->matches($search) as $posting) {
                    if (! $excluded->has($posting->id) && ! isset($found[$posting->id])) {
                        $found[$posting->id] = [$posting, $search->id, JobAlertDelivery::ALERT];
                    }
                }
            }
            foreach ($recommended[$user->id] ?? [] as $posting) {
                if (! $excluded->has($posting->id) && ! isset($found[$posting->id])) {
                    $found[$posting->id] = [$posting, null, JobAlertDelivery::RECOMMENDATION];
                }
            }
            DB::transaction(function () use ($user, $searches, $found, $key, &$counts) {
                SavedSearch::whereIn('id', $searches->pluck('id'))->update(['last_alerted_at' => now()]);
                if ($found === []) {
                    return;
                }
                $settings = JobAlertPreference::settings($user->id);
                foreach ($found as [$posting, $searchId, $source]) {
                    $wants = $source === JobAlertDelivery::ALERT ? $settings['email_enabled'] : $settings['recommendations_email'];
                    JobAlertDelivery::insertOrIgnore(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'posting_id' => $posting->id,
                        'saved_search_id' => $searchId, 'source' => $source, 'channel' => 'daily', 'emailed' => $wants, 'email_pending' => false, 'created_at' => now()]);
                }
                $sources = array_unique(array_column($found, 2));
                $wantsEmail = in_array(JobAlertDelivery::ALERT, $sources, true) && $settings['email_enabled']
                    || in_array(JobAlertDelivery::RECOMMENDATION, $sources, true) && $settings['recommendations_email'];
                Notification::send($user, $this->notice(array_map(fn ($f) => [$f[0], $f[1]], $found), $key,
                    count($sources) === 1 && $sources[0] === JobAlertDelivery::RECOMMENDATION ? 'recommendation' : 'job_alert',
                    $wantsEmail ? ['mail', 'database'] : ['database']));
                $counts['people']++;
                $counts['postings'] += count($found);
            });
        }

        // Emails held back by yesterday's limit: one email per person (already in their YTP list).
        foreach (JobAlertDelivery::where('email_pending', true)->distinct()->pluck('user_id') as $userId) {
            $user = User::where('id', $userId)->where('status', 'active')->first();
            if ($user === null) {
                continue;
            }
            DB::transaction(function () use ($user, &$counts) {
                $pending = JobAlertDelivery::where('user_id', $user->id)->where('email_pending', true)->lockForUpdate()->get();
                $postings = Posting::with('organisation')->whereIn('id', $pending->pluck('posting_id'))->get()->keyBy('id');
                $found = [];
                foreach ($pending as $d) {
                    if ($postings->has($d->posting_id)) {
                        $found[$d->posting_id] = [$postings[$d->posting_id], $d->saved_search_id];
                    }
                }
                JobAlertDelivery::whereIn('id', $pending->pluck('id'))->update(['email_pending' => false, 'emailed' => true]);
                if ($found !== []) {
                    // Mail only (already in the list). The pending flags are cleared in this transaction, so
                    // a second run finds nothing to send.
                    Notification::send($user, $this->notice($found, null, 'job_alert_summary', ['mail']));
                    $counts['summaries']++;
                }
            });
        }

        return $counts;
    }

    /**
     * @param  array<string, array{0: Posting, 1: ?string}>  $found
     * @param  list<string>  $channels
     */
    private function notice(array $found, ?string $key, string $kind, array $channels): JobAlertNotice
    {
        $n = count($found);
        $postings = array_column(array_values($found), 0);
        $lines = [match ($kind) {
            'recommendation' => $n === 1 ? 'One new opportunity matches your Talent Profile.' : "{$n} new opportunities match your Talent Profile.",
            'job_alert_summary' => $n === 1 ? 'One more opportunity for you, already in your notifications on YTP.' : "{$n} more opportunities for you, already in your notifications on YTP.",
            default => $n === 1 ? 'One new opportunity matches your saved searches or your Talent Profile.' : "{$n} new opportunities match your saved searches or your Talent Profile.",
        }];
        foreach (array_slice($postings, 0, self::LISTED) as $p) {
            $p->loadMissing('organisation');
            $lines[] = "{$p->title}, {$p->organisation->name}: ".rtrim((string) config('app.frontend_url'), '/')."/opportunities/{$p->id}";
        }
        if ($n > self::LISTED) {
            $lines[] = 'And '.($n - self::LISTED).' more.';
        }
        $subject = $n === 1 ? "New opportunity: {$postings[0]->title}" : "{$n} new opportunities for you";

        return new JobAlertNotice($kind, 'talent', $subject, $lines, '/app/talent/jobs/alerts', $key, $channels);
    }
}
