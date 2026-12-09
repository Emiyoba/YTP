<?php

namespace App\Modules\Entitlements\Services;

use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Entitlements\Models\PartnerAgreement;
use App\Modules\Opportunities\Models\TalentInvitation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The staff usage report (M5a §1.3, D-139, E10): where limits are reached, what organisations asked
 * for and how it was decided, and what each partner agreement produced. Organisations and counts
 * only, never a young person.
 */
class UsageReport
{
    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 366;

    /** @return array<string, mixed> */
    public function build(Carbon $from, Carbon $to): array
    {
        return [
            'from' => $from->toIso8601ZuluString(),
            'to' => $to->toIso8601ZuluString(),
            'limits_reached' => $this->limitsReached($from, $to),
            'requests' => $this->requests($from, $to),
            'agreements' => $this->agreements($from, $to),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function limitsReached(Carbon $from, Carbon $to): array
    {
        $names = EntitlementDefinition::pluck('name', 'code');

        return DB::table('entitlement_refusals as r')->join('organisations as o', 'o.id', '=', 'r.organisation_id')
            ->whereBetween('r.created_at', [$from, $to])
            ->groupBy('r.feature', 'o.id', 'o.name')
            ->orderByDesc(DB::raw('count(*)'))->orderBy('o.name')
            ->get(['r.feature', 'o.id', 'o.name', DB::raw('count(*) as hours'), DB::raw('max(r.limit_value) as highest_limit'),
                DB::raw('min(r.limit_value) as lowest_limit'), DB::raw('max(r.created_at) as last_at')])
            ->map(fn ($r) => [
                'feature' => $r->feature, 'feature_name' => $names[$r->feature] ?? $r->feature,
                'organisation' => ['id' => $r->id, 'name' => $r->name],
                'hours_refused' => (int) $r->hours,
                'limit' => (int) $r->lowest_limit === (int) $r->highest_limit ? (string) $r->highest_limit : "{$r->lowest_limit} to {$r->highest_limit}",
                'last_at' => Carbon::parse($r->last_at)->toIso8601ZuluString(),
            ])->all();
    }

    /** @return array<string, mixed> */
    private function requests(Carbon $from, Carbon $to): array
    {
        $rows = EntitlementRequest::whereBetween('created_at', [$from, $to])->get(['status', 'created_at', 'decided_at']);
        $decided = $rows->filter(fn ($r) => in_array($r->status, [EntitlementRequest::GRANTED, EntitlementRequest::DECLINED], true));
        $hours = $decided->map(fn ($r) => $r->created_at->diffInMinutes($r->decided_at) / 60)->sort()->values();

        return [
            'made' => $rows->count(),
            'open' => $rows->where('status', EntitlementRequest::OPEN)->count(),
            'granted' => $rows->where('status', EntitlementRequest::GRANTED)->count(),
            'declined' => $rows->where('status', EntitlementRequest::DECLINED)->count(),
            'withdrawn' => $rows->where('status', EntitlementRequest::WITHDRAWN)->count(),
            'median_hours_to_decide' => $hours->isEmpty() ? null : round((float) $hours->median(), 1),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function agreements(Carbon $from, Carbon $to): array
    {
        $free = (int) EntitlementDefinition::whereKey(TalentInvitation::FEATURE)->value('free_value');

        return PartnerAgreement::whereIn('status', [PartnerAgreement::APPROVED, PartnerAgreement::CANCELLED])
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->orderBy('starts_at')->get()
            ->map(function (PartnerAgreement $a) use ($from, $to, $free) {
                $grants = EntitlementGrant::where('agreement_id', $a->id)->where('feature', TalentInvitation::FEATURE)->get();
                $invitations = ['sent' => 0, 'beyond_free' => 0, 'applied' => 0];
                foreach ($grants as $grant) {
                    $start = $grant->starts_at->max($from);
                    $end = $grant->endedAt()->min($to);
                    if ($end->lte($start)) {
                        continue;
                    }
                    // An invitation went beyond the free limit when the organisation had already sent the free
                    // number in the 24 hours before it.
                    $row = DB::selectOne(<<<'SQL'
                        SELECT count(*) AS sent,
                               count(*) FILTER (WHERE (SELECT count(*) FROM talent_invitations p
                                   WHERE p.organisation_id = i.organisation_id AND p.created_at > i.created_at - interval '24 hours'
                                     AND (p.created_at < i.created_at OR (p.created_at = i.created_at AND p.id < i.id))) >= ?) AS beyond,
                               count(*) FILTER (WHERE i.status = ?) AS applied
                        FROM talent_invitations i
                        WHERE i.organisation_id = ? AND i.created_at >= ? AND i.created_at < ?
                        SQL, [$free, TalentInvitation::APPLIED, $grant->organisation_id, $start, $end]);
                    $invitations['sent'] += (int) $row->sent;
                    $invitations['beyond_free'] += (int) $row->beyond;
                    $invitations['applied'] += (int) $row->applied;
                }

                return [
                    'id' => $a->id, 'reference' => $a->reference, 'partner_name' => $a->partner_name, 'status' => $a->status,
                    'starts_at' => $a->starts_at->toIso8601ZuluString(), 'ends_at' => $a->ends_at->toIso8601ZuluString(),
                    'organisations_covered' => EntitlementGrant::where('agreement_id', $a->id)->distinct()->count('organisation_id'),
                    'max_organisations' => $a->max_organisations,
                    'invitations' => $invitations,
                ];
            })->values()->all();
    }

    /** The report as CSV: one section after another, organisations and counts only. */
    public function csv(array $report): string
    {
        $out = fopen('php://temp', 'r+');
        // A cell starting with = + - or @ would run as a formula in a spreadsheet: keep it text.
        $put = fn (array $row) => fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row));
        $put(['YTP allowances usage report', $report['from'], $report['to']]);
        $put([]);
        $put(['Limits reached', 'Feature', 'Organisation', 'Hours refused', 'Limit', 'Last refused']);
        foreach ($report['limits_reached'] as $r) {
            $put(['', $r['feature_name'], $r['organisation']['name'], $r['hours_refused'], $r['limit'], $r['last_at']]);
        }
        $put([]);
        $put(['Requests', 'Made', 'Open', 'Granted', 'Declined', 'Withdrawn', 'Median hours to decide']);
        $q = $report['requests'];
        $put(['', $q['made'], $q['open'], $q['granted'], $q['declined'], $q['withdrawn'], $q['median_hours_to_decide'] ?? '']);
        $put([]);
        $put(['Agreements', 'Reference', 'Partner', 'Status', 'Starts', 'Ends', 'Organisations covered', 'Most organisations',
            'Invitations sent', 'Beyond the free limit', 'Led to an application']);
        foreach ($report['agreements'] as $a) {
            $put(['', $a['reference'], $a['partner_name'], $a['status'], $a['starts_at'], $a['ends_at'], $a['organisations_covered'],
                $a['max_organisations'], $a['invitations']['sent'], $a['invitations']['beyond_free'], $a['invitations']['applied']]);
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }
}
