<?php

namespace App\Modules\Entitlements\Services;

use App\Models\User;
use App\Modules\Entitlements\Models\EntitlementDefinition;
use App\Modules\Entitlements\Models\EntitlementGrant;
use App\Modules\Entitlements\Models\EntitlementRequest;
use App\Modules\Opportunities\Models\Organisation;
use App\Modules\Opportunities\Notifications\OpportunityNotice;
use App\Modules\Opportunities\Services\OpportunityNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Who is told what about allowances (M5a §1, §1.1, D-139). An organisation's owners hear about
 * everything (the person who asked hears about their own request); a person hears about their own
 * grants. In YTP and by email, after the change is committed. Never names staff.
 */
class EntitlementNotifier
{
    public function __construct(private readonly OpportunityNotifier $opportunities) {}

    public function requestMade(EntitlementRequest $request, Organisation $organisation, User $asker): void
    {
        $definition = $request->definition;
        $this->toOrganisation($organisation, new OpportunityNotice('allowance_requested', 'employer',
            "{$organisation->name} asked YTP for more {$definition->unit}",
            ["{$asker->full_name} asked YTP for a higher limit of {$definition->name} for {$organisation->name}.",
                'You will be told when YTP decides. You can see the request in Allowances.'],
            self::orgPath($organisation)), except: $asker->id);
    }

    public function requestGranted(EntitlementRequest $request, EntitlementGrant $grant): void
    {
        $organisation = Organisation::find($request->organisation_id);
        if ($organisation === null) {
            return;
        }
        $definition = $grant->definition;
        $this->toOrganisation($organisation, new OpportunityNotice('allowance_granted', 'employer',
            "YTP raised {$organisation->name}'s limit",
            [self::gives($grant, $organisation->name),
                'After that it goes back to '.$definition->free_value.' '.$definition->periodText().'.'],
            self::orgPath($organisation)), also: $request->asked_by);
    }

    public function requestDeclined(EntitlementRequest $request): void
    {
        $organisation = Organisation::find($request->organisation_id);
        if ($organisation === null) {
            return;
        }
        $this->toOrganisation($organisation, new OpportunityNotice('allowance_declined', 'employer',
            "YTP did not raise {$organisation->name}'s limit",
            ["YTP looked at the request for more {$request->definition->name} and did not raise the limit this time.", "YTP's message: {$request->message}"],
            self::orgPath($organisation)), also: $request->asked_by);
    }

    /** A grant that did not answer a request: an individual grant approved, or a place in an agreement. */
    public function grantGiven(EntitlementGrant $grant): void
    {
        $definition = $grant->definition;
        [$holder, $name] = $this->holder($grant);
        if ($holder === null) {
            return;
        }
        $lines = [self::gives($grant, $name)];
        if ($grant->agreement_id !== null) {
            $lines[] = 'This is part of a YTP partner programme ('.$grant->agreement->partner_name.').';
        }
        $this->toHolder($holder, $grant, new OpportunityNotice('allowance_granted', $this->workspace($grant),
            "More {$definition->name} for {$name}", $lines, $this->path($grant)));
    }

    /** Revoked (also when removed from an agreement or the agreement was cancelled): told at once. */
    public function grantRevoked(EntitlementGrant $grant): void
    {
        $definition = $grant->definition;
        [$holder, $name] = $this->holder($grant);
        if ($holder === null) {
            return;
        }
        $back = $this->valueAfter($grant);
        $first = $grant->starts_at->gt(now())
            ? "The higher limit of {$definition->name} for {$name} that was to start on ".self::date($grant->starts_at)." will not start. It stays at {$back} ".$definition->periodText().'.'
            : "The higher limit of {$definition->name} for {$name} ended today. It is back to {$back} ".$definition->periodText().'.';
        $this->toHolder($holder, $grant, new OpportunityNotice('allowance_ended', $this->workspace($grant),
            "{$name}'s higher limit has ended",
            [$first,
                "Reason: {$grant->revoke_reason}",
                'Nothing already done is undone.'],
            $this->path($grant)));
    }

    /** 14 days before (or less, for a shorter grant) and on the day a grant ends. @return int notices sent */
    public function grantEnding(EntitlementGrant $grant, bool $today): int
    {
        $definition = $grant->definition;
        [$holder, $name] = $this->holder($grant);
        if ($holder === null) {
            return 0;
        }
        $back = $this->valueAfter($grant);
        $date = self::date($grant->ends_at->copy()->subSecond());
        $notice = $today
            ? new OpportunityNotice('allowance_ending', $this->workspace($grant), "{$name}'s higher limit ends today",
                ["The higher limit of {$definition->name} for {$name} ends today. From tomorrow it is {$back} ".$definition->periodText().'.'],
                $this->path($grant), "allowance-ends-today:{$grant->id}")
            : new OpportunityNotice('allowance_ending', $this->workspace($grant), "{$name}'s higher limit ends on {$date}",
                ["The higher limit of {$definition->name} for {$name} ({$grant->value} ".$definition->periodText().") ends on {$date}. After that it is {$back}.",
                    $grant->organisation_id !== null ? 'If you still need more, you can ask YTP in Allowances.' : 'If you still need more, contact YTP.'],
                $this->path($grant), "allowance-ending:{$grant->id}");

        return $this->toHolder($holder, $grant, $notice);
    }

    /** The value that applies once this grant has ended: the free default or another grant still running. */
    public function valueAfter(EntitlementGrant $grant): int
    {
        $at = $grant->revoked_at ?? $grant->ends_at;
        $other = EntitlementGrant::where('feature', $grant->feature)->whereKeyNot($grant->id)
            ->where($grant->organisation_id !== null ? 'organisation_id' : 'user_id', $grant->organisation_id ?? $grant->user_id)
            ->current($at->copy()->addSecond())->max('value');

        return max($grant->definition->free_value, (int) $other);
    }

    /** "Acme can now use up to 50 invitations in any 24 hours until 8 June 2027." (or "From 1 January …") */
    public static function gives(EntitlementGrant $grant, string $name): string
    {
        $later = $grant->starts_at->gt(now());
        $sentence = self::valueSentence($grant->definition, $grant->value, $name, $later ? 'can' : 'can now').' '.self::until($grant->ends_at).'.';

        return $later ? 'From '.self::date($grant->starts_at).', '.$sentence : $sentence;
    }

    public static function valueSentence(EntitlementDefinition $definition, int $value, string $name, string $can = 'can now'): string
    {
        return $definition->kind === EntitlementDefinition::BOOLEAN
            ? "{$name} {$can} use {$definition->name}"
            : "{$name} {$can} use up to {$value} {$definition->unit} ".$definition->periodText();
    }

    private static function until(Carbon $endsAt): string
    {
        return 'until '.self::date($endsAt->copy()->subSecond());
    }

    private static function date(Carbon $at): string
    {
        return $at->copy()->setTimezone('Africa/Lusaka')->format('j F Y');
    }

    private static function orgPath(Organisation $organisation): string
    {
        return "/app/employer/organisations/{$organisation->id}/allowances";
    }

    private function path(EntitlementGrant $grant): string
    {
        return $grant->organisation_id !== null ? "/app/employer/organisations/{$grant->organisation_id}/allowances" : '/app/talent/settings';
    }

    private function workspace(EntitlementGrant $grant): string
    {
        return $grant->organisation_id !== null ? 'employer' : 'talent';
    }

    /** @return array{0: Organisation|User|null, 1: string} */
    private function holder(EntitlementGrant $grant): array
    {
        if ($grant->organisation_id !== null) {
            $organisation = Organisation::find($grant->organisation_id);

            return [$organisation, $organisation?->name ?? ''];
        }

        return [User::find($grant->user_id), 'Your account'];
    }

    private function toHolder(Organisation|User $holder, EntitlementGrant $grant, OpportunityNotice $notice): int
    {
        return $holder instanceof Organisation ? $this->toOrganisation($holder, $notice) : $this->send(collect([$holder]), $notice);
    }

    /** The organisation's owners, plus one more member (the person who asked), less one (who did it). */
    private function toOrganisation(Organisation $organisation, OpportunityNotice $notice, ?string $also = null, ?string $except = null): int
    {
        $people = $this->opportunities->organisationRecipients($organisation, null);
        if ($also !== null && ! $people->contains('id', $also)) {
            $member = User::whereKey($also)->where('status', 'active')
                ->whereExists(fn ($q) => $q->from('organisation_members')->whereColumn('organisation_members.user_id', 'users.id')
                    ->where('organisation_members.organisation_id', $organisation->id))->first();
            if ($member !== null) {
                $people->push($member);
            }
        }

        return $this->send($people->reject(fn (User $u) => $u->id === $except), $notice);
    }

    /** @param Collection<int, User> $people */
    private function send(Collection $people, OpportunityNotice $notice): int
    {
        $sent = 0;
        foreach ($people as $user) {
            if ($user->status !== 'active') {
                continue;
            }
            if ($notice->key !== null && $user->notifications()->where('data->key', $notice->key)->exists()) {
                continue;
            }
            Notification::send($user, $notice);
            $sent++;
        }

        return $sent;
    }
}
