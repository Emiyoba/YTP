<?php

namespace App\Modules\Entitlements\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Entitlements\Models\PartnerAgreement;
use App\Modules\Entitlements\Models\PartnerAgreementTerm;
use App\Modules\Opportunities\Models\Organisation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Grants and partner agreements under two-person control (M5a §1, §1.2, D-139, E3 to E5, E8).
 *  - Individual grants (complimentary, staff correction): one finance officer requests, someone else
 *    with finance.approve approves; at most 12 months.
 *  - Partner agreements: one requests (with its terms and the most organisations it may cover),
 *    someone else approves. Its approval is the approval of the sponsored grants made under it: a
 *    finance officer adds organisations within its terms and dates, and removes them, with a reason.
 *  - Cancelling an agreement is asked by one and confirmed by another; it revokes all its grants.
 *  - Revoking a grant is one person with a reason; nothing already done is undone.
 * Every step is audited; organisations are told about what they gain or lose.
 */
class Grants
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly EntitlementNotifier $notifier,
    ) {}

    /** A Lusaka date (inclusive) as the start of that day, and an end date as the start of the next day. */
    public static function startOf(string $date): Carbon
    {
        return Carbon::parse($date, 'Africa/Lusaka')->startOfDay()->utc();
    }

    public static function endOf(string $date): Carbon
    {
        return Carbon::parse($date, 'Africa/Lusaka')->startOfDay()->addDay()->utc();
    }

    // ----- Individual grants ------------------------------------------------------------------------

    /**
     * @param  array{feature: string, source: string, value: int, starts_at: Carbon, ends_at: Carbon, reason: string}  $data
     */
    public function requestGrant(User $by, Organisation|User $holder, array $data, ?EntitlementRequest $answering = null): EntitlementGrant
    {
        if (! in_array($data['source'], [EntitlementGrant::COMPLIMENTARY, EntitlementGrant::STAFF_CORRECTION], true)) {
            throw new EntitlementRefused('Sponsored grants are made by adding the organisation to a partner agreement.');
        }
        $definition = $this->checkFeature($holder, $data['feature'], $data['value']);
        $this->checkDates($data['starts_at'], $data['ends_at']);
        if ($answering !== null) {
            $this->checkAnswering($answering, $holder, $definition);
        }

        return DB::transaction(function () use ($by, $holder, $data, $answering) {
            $grant = EntitlementGrant::create([
                'feature' => $data['feature'], 'source' => $data['source'], 'value' => $data['value'],
                'organisation_id' => $holder instanceof Organisation ? $holder->id : null,
                'user_id' => $holder instanceof User ? $holder->id : null,
                'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'reason' => trim($data['reason']),
                'request_id' => $answering?->id, 'status' => EntitlementGrant::REQUESTED, 'requested_by' => $by->id,
            ]);
            $this->audit->record('entitlements.grant_requested', $by, $grant, metadata: $this->grantMeta($grant));

            return $grant;
        });
    }

    public function decideGrant(User $decider, string $grantId, bool $approve, string $note): EntitlementGrant
    {
        return DB::transaction(function () use ($decider, $grantId, $approve, $note) {
            $grant = EntitlementGrant::whereKey($grantId)->lockForUpdate()->firstOrFail();
            if ($grant->status !== EntitlementGrant::REQUESTED) {
                throw new EntitlementRefused('This grant has already been decided.');
            }
            if ($grant->requested_by === $decider->id) {
                throw new EntitlementRefused('A grant must be approved by someone other than the person who requested it.');
            }
            if ($approve && $grant->ends_at->lte(now())) {
                throw new EntitlementRefused('This grant would already have ended; request a new one.');
            }
            $request = $grant->request_id === null ? null : EntitlementRequest::whereKey($grant->request_id)->lockForUpdate()->first();
            if ($approve && $request !== null && $request->status !== EntitlementRequest::OPEN) {
                throw new EntitlementRefused('The organisation\'s request is no longer open (it was withdrawn or decided).');
            }
            $grant->forceFill([
                'status' => $approve ? EntitlementGrant::APPROVED : EntitlementGrant::REJECTED,
                'decided_by' => $decider->id, 'decided_at' => now(), 'decision_note' => trim($note),
            ])->save();
            $this->audit->record('entitlements.grant_'.($approve ? 'approved' : 'rejected'), $decider, $grant, metadata: $this->grantMeta($grant));
            if ($approve) {
                if ($request !== null) {
                    $this->markGranted($request, $grant, $decider);
                } else {
                    $this->notifier->grantGiven($grant);
                }
            }

            return $grant;
        });
    }

    public function cancelGrant(User $by, string $grantId): EntitlementGrant
    {
        return DB::transaction(function () use ($by, $grantId) {
            $grant = EntitlementGrant::whereKey($grantId)->lockForUpdate()->firstOrFail();
            if ($grant->status !== EntitlementGrant::REQUESTED || $grant->requested_by !== $by->id) {
                throw new EntitlementRefused('Only the person who made an open grant request can cancel it.');
            }
            $grant->forceFill(['status' => EntitlementGrant::CANCELLED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $this->audit->record('entitlements.grant_cancelled', $by, $grant, metadata: $this->grantMeta($grant));

            return $grant;
        });
    }

    /** One person, with a reason; the holder is told at once. Invitations already sent stay sent. */
    public function revokeGrant(User $by, string $grantId, string $reason, bool $notify = true): EntitlementGrant
    {
        return DB::transaction(function () use ($by, $grantId, $reason, $notify) {
            $grant = EntitlementGrant::whereKey($grantId)->lockForUpdate()->firstOrFail();
            if ($grant->status !== EntitlementGrant::APPROVED || $grant->revoked_at !== null || $grant->ends_at->lte(now())) {
                throw new EntitlementRefused('Only an approved grant that has not ended can be revoked.');
            }
            $grant->forceFill(['revoked_at' => now(), 'revoked_by' => $by->id, 'revoke_reason' => trim($reason)])->save();
            $this->audit->record('entitlements.grant_revoked', $by, $grant, metadata: $this->grantMeta($grant) + ['reason' => trim($reason)]);
            if ($notify) {
                $this->notifier->grantRevoked($grant);
            }

            return $grant;
        });
    }

    // ----- Partner agreements -----------------------------------------------------------------------

    /**
     * @param  array{reference: string, partner_name: string, starts_at: Carbon, ends_at: Carbon, max_organisations: int, contact_name: ?string, contact_email: ?string, notes: string, terms: array<string, int>}  $data
     */
    public function requestAgreement(User $by, array $data): PartnerAgreement
    {
        if ($data['terms'] === []) {
            throw new EntitlementRefused('Name at least one feature the agreement covers.');
        }
        if ($data['ends_at']->lte($data['starts_at']) || $data['ends_at']->lte(now())) {
            throw new EntitlementRefused('The agreement must end after it starts, and in the future.');
        }
        foreach ($data['terms'] as $feature => $value) {
            $definition = EntitlementDefinition::find($feature);
            if ($definition === null || $definition->subject !== EntitlementDefinition::ORGANISATION) {
                throw new EntitlementRefused('An agreement covers organisation features only.');
            }
            $this->checkValue($definition, $value);
        }

        try {
            return DB::transaction(function () use ($by, $data) {
                $agreement = PartnerAgreement::create([
                    'reference' => trim($data['reference']), 'partner_name' => trim($data['partner_name']),
                    'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'max_organisations' => $data['max_organisations'],
                    'contact_name' => self::blank($data['contact_name']), 'contact_email' => self::blank($data['contact_email']),
                    'notes' => trim($data['notes']), 'status' => PartnerAgreement::REQUESTED, 'requested_by' => $by->id,
                ]);
                foreach ($data['terms'] as $feature => $value) {
                    PartnerAgreementTerm::create(['agreement_id' => $agreement->id, 'feature' => $feature, 'value' => $value]);
                }
                $this->audit->record('entitlements.agreement_requested', $by, $agreement, metadata: $this->agreementMeta($agreement));

                return $agreement;
            });
        } catch (UniqueConstraintViolationException) {
            throw new EntitlementRefused('An agreement already uses this reference.');
        }
    }

    public function decideAgreement(User $decider, string $agreementId, bool $approve, string $note): PartnerAgreement
    {
        return DB::transaction(function () use ($decider, $agreementId, $approve, $note) {
            $agreement = PartnerAgreement::whereKey($agreementId)->lockForUpdate()->firstOrFail();
            if ($agreement->status !== PartnerAgreement::REQUESTED) {
                throw new EntitlementRefused('This agreement has already been decided.');
            }
            if ($agreement->requested_by === $decider->id) {
                throw new EntitlementRefused('An agreement must be approved by someone other than the person who requested it.');
            }
            if ($approve && $agreement->ends_at->lte(now())) {
                throw new EntitlementRefused('This agreement has already ended; request a new one.');
            }
            $agreement->forceFill([
                'status' => $approve ? PartnerAgreement::APPROVED : PartnerAgreement::REJECTED,
                'decided_by' => $decider->id, 'decided_at' => now(), 'decision_note' => trim($note),
            ])->save();
            $this->audit->record('entitlements.agreement_'.($approve ? 'approved' : 'rejected'), $decider, $agreement, metadata: $this->agreementMeta($agreement));

            return $agreement;
        });
    }

    public function withdrawAgreement(User $by, string $agreementId): PartnerAgreement
    {
        return DB::transaction(function () use ($by, $agreementId) {
            $agreement = PartnerAgreement::whereKey($agreementId)->lockForUpdate()->firstOrFail();
            if ($agreement->status !== PartnerAgreement::REQUESTED || $agreement->requested_by !== $by->id) {
                throw new EntitlementRefused('Only the person who requested an agreement can withdraw it before it is decided.');
            }
            $agreement->forceFill(['status' => PartnerAgreement::WITHDRAWN, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $this->audit->record('entitlements.agreement_withdrawn', $by, $agreement, metadata: $this->agreementMeta($agreement));

            return $agreement;
        });
    }

    /**
     * E8: one finance officer adds organisations within the approved agreement's terms, dates and
     * number of organisations; each gets a sponsored grant for every feature it covers.
     *
     * @param  list<string>  $organisationIds
     * @return list<EntitlementGrant>
     */
    public function addOrganisations(User $by, string $agreementId, array $organisationIds, string $reason, ?EntitlementRequest $answering = null): array
    {
        return DB::transaction(function () use ($by, $agreementId, $organisationIds, $reason, $answering) {
            $agreement = PartnerAgreement::with('terms.definition')->whereKey($agreementId)->lockForUpdate()->firstOrFail();
            if (! $agreement->acceptsOrganisations()) {
                throw new EntitlementRefused('Organisations can be added only to an approved agreement that has not ended or is not being cancelled.');
            }
            $covered = EntitlementGrant::where('agreement_id', $agreement->id)->whereNull('revoked_at')->distinct()->pluck('organisation_id');
            $new = collect($organisationIds)->unique()->reject(fn ($id) => $covered->contains($id))->values();
            if ($new->count() !== count(array_unique($organisationIds))) {
                throw new EntitlementRefused('An organisation chosen is already covered by this agreement.');
            }
            if ($covered->count() + $new->count() > $agreement->max_organisations) {
                throw new EntitlementRefused("This agreement covers at most {$agreement->max_organisations} organisations; {$covered->count()} are covered now.");
            }
            $organisations = Organisation::whereIn('id', $new)->get();
            if ($organisations->count() !== $new->count()) {
                throw new EntitlementRefused('An organisation chosen was not found.');
            }
            $request = null;
            if ($answering !== null) {
                $request = EntitlementRequest::whereKey($answering->id)->lockForUpdate()->firstOrFail();
                if ($organisations->count() !== 1 || $request->organisation_id !== $organisations->first()->id) {
                    throw new EntitlementRefused('A request is answered by adding its own organisation, alone.');
                }
                $this->checkAnswering($request, $organisations->first(), $request->definition);
                if (! $agreement->terms->contains('feature', $request->feature)) {
                    throw new EntitlementRefused('This agreement does not cover what the organisation asked for.');
                }
            }

            $starts = $agreement->starts_at->max(now());
            $ends = $agreement->ends_at->min($starts->copy()->addMonths(EntitlementGrant::MAX_MONTHS));
            $grants = [];
            foreach ($organisations as $organisation) {
                foreach ($agreement->terms as $term) {
                    $grant = EntitlementGrant::create([
                        'feature' => $term->feature, 'organisation_id' => $organisation->id, 'source' => EntitlementGrant::SPONSORED,
                        'value' => $term->value, 'starts_at' => $starts, 'ends_at' => $ends, 'reason' => trim($reason),
                        'agreement_id' => $agreement->id, 'request_id' => $request?->id,
                        'status' => EntitlementGrant::APPROVED, 'requested_by' => $by->id, 'decided_by' => $by->id, 'decided_at' => now(),
                    ]);
                    $this->audit->record('entitlements.agreement_organisation_added', $by, $grant, metadata: $this->grantMeta($grant) + ['reference' => $agreement->reference]);
                    $grants[] = $grant;
                    if ($request !== null && $term->feature === $request->feature) {
                        $this->markGranted($request, $grant, $by);
                    } else {
                        $this->notifier->grantGiven($grant);
                    }
                }
            }

            return $grants;
        });
    }

    /** Removing an organisation revokes its grants under the agreement; it is told at once. */
    public function removeOrganisation(User $by, string $agreementId, string $organisationId, string $reason): int
    {
        return DB::transaction(function () use ($by, $agreementId, $organisationId, $reason) {
            PartnerAgreement::whereKey($agreementId)->lockForUpdate()->firstOrFail();
            $grants = EntitlementGrant::where('agreement_id', $agreementId)->where('organisation_id', $organisationId)
                ->whereNull('revoked_at')->where('ends_at', '>', now())->pluck('id');
            if ($grants->isEmpty()) {
                throw new EntitlementRefused('This organisation is not covered by the agreement now.');
            }
            foreach ($grants as $id) {
                $this->revokeGrant($by, $id, $reason);
            }

            return $grants->count();
        });
    }

    public function requestCancellation(User $by, string $agreementId, string $reason): PartnerAgreement
    {
        return DB::transaction(function () use ($by, $agreementId, $reason) {
            $agreement = PartnerAgreement::whereKey($agreementId)->lockForUpdate()->firstOrFail();
            if ($agreement->status !== PartnerAgreement::APPROVED || $agreement->cancel_requested_at !== null) {
                throw new EntitlementRefused('Only an approved agreement not already being cancelled can be cancelled.');
            }
            $agreement->forceFill(['cancel_requested_by' => $by->id, 'cancel_requested_at' => now(), 'cancel_reason' => trim($reason)])->save();
            $this->audit->record('entitlements.agreement_cancel_requested', $by, $agreement, metadata: $this->agreementMeta($agreement) + ['reason' => trim($reason)]);

            return $agreement;
        });
    }

    /** A second person confirms (revoking every grant) or turns down the cancellation. */
    public function decideCancellation(User $decider, string $agreementId, bool $confirm): PartnerAgreement
    {
        return DB::transaction(function () use ($decider, $agreementId, $confirm) {
            $agreement = PartnerAgreement::whereKey($agreementId)->lockForUpdate()->firstOrFail();
            if ($agreement->status !== PartnerAgreement::APPROVED || $agreement->cancel_requested_at === null) {
                throw new EntitlementRefused('No cancellation is waiting for this agreement.');
            }
            if ($confirm && $agreement->cancel_requested_by === $decider->id) {
                throw new EntitlementRefused('A cancellation must be confirmed by someone other than the person who asked for it.');
            }
            if (! $confirm) {
                $agreement->forceFill(['cancel_requested_by' => null, 'cancel_requested_at' => null, 'cancel_reason' => null])->save();
                $this->audit->record('entitlements.agreement_cancel_turned_down', $decider, $agreement, metadata: $this->agreementMeta($agreement));

                return $agreement;
            }
            $reason = 'The partner agreement '.$agreement->reference.' was cancelled: '.$agreement->cancel_reason;
            foreach (EntitlementGrant::where('agreement_id', $agreement->id)->whereNull('revoked_at')->where('ends_at', '>', now())->pluck('id') as $id) {
                $this->revokeGrant($decider, $id, $reason);
            }
            $agreement->forceFill(['status' => PartnerAgreement::CANCELLED, 'cancelled_by' => $decider->id, 'cancelled_at' => now()])->save();
            $this->audit->record('entitlements.agreement_cancelled', $decider, $agreement, metadata: $this->agreementMeta($agreement) + ['reason' => $agreement->cancel_reason]);

            return $agreement;
        });
    }

    // ----- Shared -----------------------------------------------------------------------------------

    /** The request was answered: granted, linked to its grant, and the organisation told. */
    private function markGranted(EntitlementRequest $request, EntitlementGrant $grant, User $by): void
    {
        $request->forceFill(['status' => EntitlementRequest::GRANTED, 'grant_id' => $grant->id, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->record('entitlements.request_granted', $by, $request, metadata: ['organisation_id' => $request->organisation_id, 'feature' => $request->feature, 'grant_id' => $grant->id]);
        $this->notifier->requestGranted($request, $grant);
    }

    private function checkAnswering(EntitlementRequest $request, Organisation|User $holder, EntitlementDefinition $definition): void
    {
        if ($request->status !== EntitlementRequest::OPEN) {
            throw new EntitlementRefused('This request is no longer open.');
        }
        if (! $holder instanceof Organisation || $request->organisation_id !== $holder->id || $request->feature !== $definition->code) {
            throw new EntitlementRefused('A grant answering a request is for that organisation and feature.');
        }
    }

    private function checkFeature(Organisation|User $holder, string $feature, int $value): EntitlementDefinition
    {
        $definition = EntitlementDefinition::find($feature);
        $subject = $holder instanceof Organisation ? EntitlementDefinition::ORGANISATION : EntitlementDefinition::PERSON;
        if ($definition === null || $definition->subject !== $subject) {
            throw new EntitlementRefused($holder instanceof Organisation ? 'Choose a feature organisations hold.' : 'Choose a feature people hold.');
        }
        $this->checkValue($definition, $value);

        return $definition;
    }

    private function checkValue(EntitlementDefinition $definition, int $value): void
    {
        if ($definition->kind === EntitlementDefinition::BOOLEAN ? $value !== 1 : ($value <= $definition->free_value || $value > $definition->max_value)) {
            throw new EntitlementRefused($definition->kind === EntitlementDefinition::BOOLEAN
                ? 'A grant for this feature turns it on (value 1).'
                : "The value must be more than the free {$definition->free_value} and at most {$definition->max_value}.");
        }
    }

    private function checkDates(Carbon $starts, Carbon $ends): void
    {
        if ($ends->lte($starts) || $ends->lte(now())) {
            throw new EntitlementRefused('A grant must end after it starts, and in the future.');
        }
        if ($ends->gt($starts->copy()->addMonths(EntitlementGrant::MAX_MONTHS))) {
            throw new EntitlementRefused('A grant lasts at most 12 months; renew it with a new grant.');
        }
    }

    /** @return array<string, mixed> */
    private function grantMeta(EntitlementGrant $grant): array
    {
        return [
            'feature' => $grant->feature, 'source' => $grant->source, 'value' => $grant->value,
            'organisation_id' => $grant->organisation_id, 'user_id' => $grant->user_id, 'agreement_id' => $grant->agreement_id,
            'starts_at' => $grant->starts_at->toIso8601ZuluString(), 'ends_at' => $grant->ends_at->toIso8601ZuluString(),
            'status' => $grant->status,
        ];
    }

    /** @return array<string, mixed> */
    private function agreementMeta(PartnerAgreement $agreement): array
    {
        return [
            'reference' => $agreement->reference, 'partner_name' => $agreement->partner_name, 'status' => $agreement->status,
            'starts_at' => $agreement->starts_at->toIso8601ZuluString(), 'ends_at' => $agreement->ends_at->toIso8601ZuluString(),
            'max_organisations' => $agreement->max_organisations,
            'terms' => PartnerAgreementTerm::where('agreement_id', $agreement->id)->pluck('value', 'feature')->all(),
        ];
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
