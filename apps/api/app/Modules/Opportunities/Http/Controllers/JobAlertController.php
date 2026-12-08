<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Models\JobAlertPreference;
use App\Modules\Opportunities\Models\Posting;
use App\Modules\Opportunities\Models\SavedSearch;
use App\Modules\Opportunities\Services\JobAlerts;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Province;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A young person's saved searches and job alerts (M3.9.1, D-128 J1–J4), and the one-click unsubscribe
 * link from alert emails (public, by token).
 */
class JobAlertController extends Controller
{
    public function __construct(private readonly JobAlerts $alerts) {}

    public function index(Request $request): JsonResponse
    {
        $settings = JobAlertPreference::settings($request->user()->id);

        return response()->json([
            'data' => SavedSearch::where('user_id', $request->user()->id)->orderBy('created_at')->get()->map(fn (SavedSearch $s) => self::present($s))->values(),
            'email_enabled' => $settings['email_enabled'],
            // M3.10 (D-134): how often, and recommendations in YTP and by email.
            'preferences' => $settings,
            'limits' => ['saved' => SavedSearch::MAX_PER_PERSON, 'alerts' => SavedSearch::MAX_WITH_ALERTS, 'emails_per_day' => JobAlerts::DAILY_EMAIL_LIMIT],
        ]);
    }

    /** M3.10 (D-134 T3, T6): how often alerts come; recommendations in YTP and by email; job alert emails. */
    public function preferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'frequency' => ['sometimes', Rule::in(JobAlertPreference::FREQUENCIES)],
            'recommendations_enabled' => ['sometimes', 'boolean'],
            'recommendations_email' => ['sometimes', 'boolean'],
            'email_enabled' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('email_enabled', $data)) {
            $this->alerts->setEmail($request->user(), (bool) $data['email_enabled']);
        }
        $changes = collect($data)->only(['frequency', 'recommendations_enabled', 'recommendations_email'])
            ->map(fn ($v, $k) => $k === 'frequency' ? $v : (bool) $v)->all();
        $this->alerts->setPreferences($request->user(), $changes);

        return response()->json(['preferences' => JobAlertPreference::settings($request->user()->id)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'alerts_enabled' => ['sometimes', 'boolean'],
            'filters' => ['present', 'array:'.implode(',', SavedSearch::FILTER_KEYS)],
            'filters.q' => ['nullable', 'string', 'max:100'],
            'filters.type' => ['nullable', Rule::in(Posting::TYPES)],
            'filters.province' => ['nullable', 'uuid', Rule::exists(Province::class, 'id')->where('status', 'active')],
            'filters.remote' => ['nullable', 'boolean'],
            'filters.arrangement' => ['nullable', Rule::in(Posting::WORK_ARRANGEMENTS)],
            'filters.experience' => ['nullable', Rule::in(Posting::EXPERIENCE_LEVELS)],
            'filters.industry' => ['nullable', 'uuid', Rule::exists(Industry::class, 'id')->where('status', 'active')],
            'filters.paid' => ['nullable', Rule::in(['paid', 'unpaid'])],
        ]);
        if (trim($data['name']) === '') {
            return response()->json(['message' => 'Give the search a name.', 'errors' => ['name' => ['Give the search a name.']]], 422);
        }
        $filters = collect($data['filters'])->only(SavedSearch::FILTER_KEYS)->filter(fn ($v) => $v !== null && $v !== '' && $v !== false)
            ->map(fn ($v, $k) => $k === 'remote' ? true : ($k === 'q' ? trim(preg_replace('/[^\P{C}]/u', '', (string) $v) ?? '') : $v))
            ->filter(fn ($v) => $v !== '')->all();
        $search = $this->alerts->create($request->user(), $data['name'], $filters, $request->boolean('alerts_enabled'));

        return response()->json(['data' => self::present($search)], 201);
    }

    public function update(Request $request, string $savedSearch): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:1', 'max:80'],
            'alerts_enabled' => ['sometimes', 'boolean'],
        ]);
        $search = SavedSearch::where('user_id', $request->user()->id)->findOrFail($savedSearch);
        $updated = $this->alerts->update($request->user(), $search, isset($data['name']) && trim($data['name']) !== '' ? $data['name'] : null,
            array_key_exists('alerts_enabled', $data) ? (bool) $data['alerts_enabled'] : null);

        return response()->json(['data' => self::present($updated)]);
    }

    public function destroy(Request $request, string $savedSearch): JsonResponse
    {
        $this->alerts->delete($request->user(), SavedSearch::where('user_id', $request->user()->id)->findOrFail($savedSearch));

        return response()->json(null, 204);
    }

    public function email(Request $request): JsonResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        return response()->json(['email_enabled' => $this->alerts->setEmail($request->user(), (bool) $data['enabled'])->email_enabled]);
    }

    /** Public: the one-click unsubscribe from an alert email. Answers the same whether or not the token is known. */
    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:64']]);
        $this->alerts->unsubscribe($data['token']);

        return response()->json(['message' => 'Job alert and recommendation emails are off. They stay in your notifications on YTP. You can turn emails on again in Jobs & Internships, Job alerts.']);
    }

    /** @return array<string, mixed> */
    public static function present(SavedSearch $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'filters' => (object) $s->filters, 'alerts_enabled' => $s->alerts_enabled,
            'alerts_since' => $s->alerts_since?->toIso8601ZuluString(), 'last_alerted_at' => $s->last_alerted_at?->toIso8601ZuluString(),
            'created_at' => $s->created_at->toIso8601ZuluString(),
        ];
    }
}
