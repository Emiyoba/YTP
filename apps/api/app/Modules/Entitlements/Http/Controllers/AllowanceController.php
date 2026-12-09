<?php

namespace App\Modules\Entitlements\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Entitlements\Services\EntitlementRefused;
use App\Modules\Entitlements\Services\EntitlementRequests;
use App\Modules\Entitlements\Services\Entitlements;
use App\Modules\Opportunities\Services\Organisations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What an organisation or a person holds (M5a §1.1, §1.4, D-139), read only, never another
 * account's; and an organisation asking for more. Any member sees the organisation's allowances and
 * may ask (E7); the person who asked may withdraw.
 */
class AllowanceController extends Controller
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly EntitlementRequests $requests,
        private readonly Organisations $organisations,
    ) {}

    public function organisation(Request $request, string $organisation): JsonResponse
    {
        $member = $this->organisations->membership($request->user(), $organisation);
        $org = $member->organisation;
        $features = EntitlementDefinition::where('subject', EntitlementDefinition::ORGANISATION)->orderBy('code')->get();
        $history = EntitlementRequest::with(['definition', 'grant'])->where('organisation_id', $org->id)->orderByDesc('created_at')->limit(50)->get();
        $since = now()->subDays(EntitlementRequest::REQUEST_WINDOW_DAYS);

        return response()->json(['data' => [
            'organisation' => ['id' => $org->id, 'name' => $org->name, 'suspended' => $org->isSuspended()],
            'features' => $features->map(fn (EntitlementDefinition $d) => $this->entitlements->explain($org, $d->code) + [
                'description' => $d->description,
                'open_request' => $history->first(fn ($r) => $r->feature === $d->code && $r->status === EntitlementRequest::OPEN)?->id,
                'requests_left' => max(0, EntitlementRequest::MAX_PER_WINDOW - $history->filter(fn ($r) => $r->feature === $d->code && $r->created_at->gt($since))->count()),
                'max_value' => $d->max_value,
            ])->values(),
            'holdings' => $this->entitlements->holdings($org)->map(fn (EntitlementGrant $g) => Entitlements::grantSummary($g) + [
                'feature' => $g->feature, 'feature_name' => $g->definition->name, 'unit' => $g->definition->unit, 'period' => $g->definition->period,
                'started' => $g->starts_at->lte(now()),
            ])->values(),
            'requests' => $history->map(fn (EntitlementRequest $r) => AdminEntitlementController::presentRequest($r) + [
                'yours' => $r->asked_by === $request->user()->id,
            ])->values(),
            'limits' => ['requests_per_window' => EntitlementRequest::MAX_PER_WINDOW, 'window_days' => EntitlementRequest::REQUEST_WINDOW_DAYS],
        ]]);
    }

    public function ask(Request $request, string $organisation): JsonResponse
    {
        $data = $request->validate([
            'feature' => ['required', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'value' => ['nullable', 'integer', 'min:1'],
        ], ['reason.min' => 'Say in a sentence or two why your organisation needs more (at least 10 characters).']);
        try {
            $row = $this->requests->ask($request->user(), $organisation, $data['feature'], $data['reason'], isset($data['value']) ? (int) $data['value'] : null);
        } catch (EntitlementRefused $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => AdminEntitlementController::presentRequest($row)], 201);
    }

    public function withdraw(Request $request, string $organisation, string $entitlementRequest): JsonResponse
    {
        $this->organisations->membership($request->user(), $organisation);
        try {
            $row = $this->requests->withdraw($request->user(), $organisation, $entitlementRequest);
        } catch (EntitlementRefused $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => AdminEntitlementController::presentRequest($row)]);
    }

    /** A person's own grants (none in M5a unless staff gave one): Settings shows the section only when there is one. */
    public function mine(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->entitlements->holdings($request->user())->map(fn (EntitlementGrant $g) => Entitlements::grantSummary($g) + [
            'feature' => $g->feature, 'feature_name' => $g->definition->name, 'unit' => $g->definition->unit, 'period' => $g->definition->period,
            'started' => $g->starts_at->lte(now()),
        ])->values()]);
    }
}
