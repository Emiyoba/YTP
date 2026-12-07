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
 *  - One notice per person per day with every new match (key job-alerts:{person}:{day}); if the round
 *    runs again the same day, nothing more is sent and the new matches wait for the next day.
 */
class JobAlerts
{
    public const LISTED = 10;

    public function __construct(
        private readonly Discovery $discovery,
        private readonly AuditLogger $audit,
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

        return true;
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
     * The daily round (scheduled at 07:30 Lusaka).
     *
     * @return array{people: int, postings: int}
     */
    public function dailyRound(): array
    {
        $counts = ['people' => 0, 'postings' => 0];
        $day = now('Africa/Lusaka')->toDateString();
        $userIds = SavedSearch::where('alerts_enabled', true)->distinct()->pluck('user_id');
        foreach (User::whereIn('id', $userIds)->where('status', 'active')->get() as $user) {
            $key = "job-alerts:{$user->id}:{$day}";
            if ($user->notifications()->where('data->key', $key)->exists()) {
                continue;
            }
            $searches = SavedSearch::where('user_id', $user->id)->where('alerts_enabled', true)->orderBy('created_at')->get();
            $excluded = JobAlertDelivery::where('user_id', $user->id)->pluck('posting_id')
                ->merge(SavedOpportunity::where('user_id', $user->id)->pluck('posting_id'))
                ->merge(Application::where('user_id', $user->id)->pluck('posting_id'))->flip();
            $found = [];   // posting id => [posting, saved search id]
            foreach ($searches as $search) {
                foreach ($this->matches($search) as $posting) {
                    if (! $excluded->has($posting->id) && ! isset($found[$posting->id])) {
                        $found[$posting->id] = [$posting, $search->id];
                    }
                }
            }
            DB::transaction(function () use ($user, $searches, $found, $key, &$counts) {
                SavedSearch::whereIn('id', $searches->pluck('id'))->update(['last_alerted_at' => now()]);
                if ($found === []) {
                    return;
                }
                foreach ($found as [$posting, $searchId]) {
                    JobAlertDelivery::insertOrIgnore(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'posting_id' => $posting->id, 'saved_search_id' => $searchId, 'created_at' => now()]);
                }
                Notification::send($user, $this->notice($found, $key));
                $counts['people']++;
                $counts['postings'] += count($found);
            });
        }

        return $counts;
    }

    /** @param array<string, array{0: Posting, 1: string}> $found */
    private function notice(array $found, string $key): JobAlertNotice
    {
        $n = count($found);
        $postings = array_column(array_values($found), 0);
        $lines = [$n === 1 ? 'One new opportunity matches your saved search.' : "{$n} new opportunities match your saved searches."];
        foreach (array_slice($postings, 0, self::LISTED) as $p) {
            $p->loadMissing('organisation');
            $lines[] = "{$p->title}, {$p->organisation->name}: ".rtrim((string) config('app.frontend_url'), '/')."/opportunities/{$p->id}";
        }
        if ($n > self::LISTED) {
            $lines[] = 'And '.($n - self::LISTED).' more.';
        }
        $subject = $n === 1 ? "New opportunity: {$postings[0]->title}" : "{$n} new opportunities for you";

        return new JobAlertNotice('job_alert', 'talent', $subject, $lines, '/app/talent/jobs/alerts', $key);
    }
}
