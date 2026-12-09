<?php

namespace App\Modules\Entitlements\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Models\OrganisationMember;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * An organisation asking YTP for more (M5a §1.1, D-139, E7, E9). Any member who uses the feature may
 * ask; the owners are told. One open request per organisation and feature, at most three in 30 days.
 * Staff grant (a grant request for a second person, or a place in a partner agreement, see Grants) or
 * decline with a message; the person who asked may withdraw an open request.
 */
class EntitlementRequests
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EntitlementNotifier $notifier,
    ) {}

    public function ask(User $member, string $organisationId, string $feature, string $reason, ?int $value): EntitlementRequest
    {
        $definition = EntitlementDefinition::find($feature);
        if ($definition === null || $definition->subject !== EntitlementDefinition::ORGANISATION || $definition->kind !== EntitlementDefinition::LIMIT) {
            throw new EntitlementRefused('Organisations can ask for more of an organisation limit only.');
        }
        if ($value !== null && ($value <= $definition->free_value || $value > $definition->max_value)) {
            throw new EntitlementRefused("Ask for more than {$definition->free_value} and at most {$definition->max_value}, or leave the number empty.");
        }

        try {
            return DB::transaction(function () use ($member, $organisationId, $definition, $reason, $value) {
                // The organisation row orders requests, so the limits below hold when two people ask at once.
                $organisation = Organisation::whereKey($organisationId)->lockForUpdate()->firstOrFail();
                abort_unless(OrganisationMember::where('organisation_id', $organisation->id)->where('user_id', $member->id)->exists(), 404);
                if ($organisation->isSuspended()) {
                    throw new EntitlementRefused('A suspended organisation cannot ask for more.');
                }
                $existing = EntitlementRequest::where('organisation_id', $organisation->id)->where('feature', $definition->code);
                if ((clone $existing)->where('status', EntitlementRequest::OPEN)->exists()) {
                    throw new EntitlementRefused('Your organisation already has a request waiting for YTP. You will be told when it is decided.');
                }
                if ((clone $existing)->where('created_at', '>', now()->subDays(EntitlementRequest::REQUEST_WINDOW_DAYS))->count() >= EntitlementRequest::MAX_PER_WINDOW) {
                    throw new EntitlementRefused('Your organisation can ask at most '.EntitlementRequest::MAX_PER_WINDOW.' times in '.EntitlementRequest::REQUEST_WINDOW_DAYS.' days for this.');
                }
                $request = EntitlementRequest::create([
                    'organisation_id' => $organisation->id, 'feature' => $definition->code, 'asked_by' => $member->id,
                    'reason' => trim($reason), 'value_asked' => $value, 'status' => EntitlementRequest::OPEN,
                ]);
                $this->audit->record('entitlements.request_made', $member, $request, metadata: [
                    'organisation_id' => $organisation->id, 'feature' => $definition->code, 'value_asked' => $value,
                ]);
                $this->notifier->requestMade($request, $organisation, $member);

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            throw new EntitlementRefused('Your organisation already has a request waiting for YTP. You will be told when it is decided.');
        }
    }

    public function withdraw(User $member, string $organisationId, string $requestId): EntitlementRequest
    {
        return DB::transaction(function () use ($member, $organisationId, $requestId) {
            $request = EntitlementRequest::whereKey($requestId)->where('organisation_id', $organisationId)->lockForUpdate()->firstOrFail();
            if ($request->status !== EntitlementRequest::OPEN || $request->asked_by !== $member->id) {
                throw new EntitlementRefused('Only the person who asked can withdraw a request, while it is waiting.');
            }
            $request->forceFill(['status' => EntitlementRequest::WITHDRAWN, 'decided_by' => $member->id, 'decided_at' => now()])->save();
            $this->audit->record('entitlements.request_withdrawn', $member, $request, metadata: ['organisation_id' => $organisationId, 'feature' => $request->feature]);

            return $request;
        });
    }

    public function decline(User $staff, string $requestId, string $message): EntitlementRequest
    {
        return DB::transaction(function () use ($staff, $requestId, $message) {
            $request = EntitlementRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->status !== EntitlementRequest::OPEN) {
                throw new EntitlementRefused('This request has already been decided.');
            }
            $request->forceFill([
                'status' => EntitlementRequest::DECLINED, 'decided_by' => $staff->id, 'decided_at' => now(), 'message' => trim($message),
            ])->save();
            $this->audit->record('entitlements.request_declined', $staff, $request, metadata: ['organisation_id' => $request->organisation_id, 'feature' => $request->feature]);
            $this->notifier->requestDeclined($request);

            return $request;
        });
    }
}
