<?php

namespace App\Modules\Talent\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Talent\Models\ConsentRecord;
use App\Modules\Talent\Models\TalentProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place profile visibility changes (D-040). Discoverable requires a
 * current consent record for employer_discovery; going private records a
 * withdrawal. Both happen in one transaction.
 *
 * Employer discovery (M3.7): a profile can be found and opened by members of verified
 * organisations only while it is discoverable AND the latest consent record is a grant of the
 * CURRENT policy version (findable()). Consents to an older version do not carry over.
 */
class PrivacyService
{
    public const PURPOSE = 'employer_discovery';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{version: string, title: string, text: string, sha256: string} */
    public static function policy(string $purpose = self::PURPOSE): array
    {
        $policy = config("privacy.policies.{$purpose}");

        return [
            'version' => (string) $policy['version'],
            'title' => $policy['title'],
            'text' => $policy['text'],
            'sha256' => hash('sha256', $policy['text']),
        ];
    }

    public function currentConsent(User $user): ?ConsentRecord
    {
        $latest = ConsentRecord::where('user_id', $user->id)->where('purpose', self::PURPOSE)
            ->orderByDesc('created_at')->orderByDesc('id')->first();

        return $latest?->action === ConsentRecord::GRANTED ? $latest : null;
    }

    /**
     * Profiles that members of verified organisations may find and open (M3.7): discoverable, the
     * account active, and the latest employer_discovery record a grant of the current version.
     * Withdrawal (or a newer policy version) removes a profile at once: this is checked on every query.
     *
     * @return Builder<TalentProfile>
     */
    public static function findable(): Builder
    {
        $version = self::policy()['version'];

        return TalentProfile::query()
            ->where('talent_profiles.visibility', TalentProfile::DISCOVERABLE)
            ->whereExists(fn ($u) => $u->selectRaw('1')->from('users')->whereColumn('users.id', 'talent_profiles.user_id')
                ->where('users.status', 'active')->whereNull('users.suspended_at')->whereNotNull('users.email_verified_at'))
            ->whereExists(fn ($c) => $c->selectRaw('1')->from('consent_records as c')
                ->whereColumn('c.user_id', 'talent_profiles.user_id')
                ->where('c.purpose', self::PURPOSE)->where('c.action', ConsentRecord::GRANTED)->where('c.policy_version', $version)
                ->whereNotExists(fn ($n) => $n->selectRaw('1')->from('consent_records as n')
                    ->whereColumn('n.user_id', 'c.user_id')->whereColumn('n.purpose', 'c.purpose')
                    ->whereRaw('(n.created_at, n.id) > (c.created_at, c.id)')));
    }

    /**
     * @param  array{policy_version?: ?string, agreed?: ?bool}  $consent
     */
    public function setVisibility(User $user, string $visibility, array $consent = [], string $channel = 'web'): TalentProfile
    {
        return DB::transaction(function () use ($user, $visibility, $consent, $channel) {
            $profile = TalentProfile::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $profile) {
                throw ValidationException::withMessages(['visibility' => 'Save your profile before changing its visibility.']);
            }

            $policy = self::policy();
            $before = $profile->visibility;

            if ($visibility === TalentProfile::DISCOVERABLE) {
                if (($consent['agreed'] ?? false) !== true) {
                    throw ValidationException::withMessages(['consent.agreed' => 'Please read the statement and confirm that you agree.']);
                }
                if (($consent['policy_version'] ?? null) !== $policy['version']) {
                    throw ValidationException::withMessages(['consent.policy_version' => 'The statement has changed. Please read the current version and agree again.']);
                }
                if ($this->currentConsent($user)?->policy_version !== $policy['version']) {
                    $this->record($user, ConsentRecord::GRANTED, $policy, $channel);
                }
            } elseif ($this->currentConsent($user)) {
                $this->record($user, ConsentRecord::WITHDRAWN, $policy, $channel);
            }

            if ($before !== $visibility) {
                $profile->forceFill(['visibility' => $visibility])->save();
                // Hidden from general audit access (D-044).
                $this->audit->record('privacy.visibility_changed', $user, $profile, ['visibility' => $before], ['visibility' => $visibility]);
            }

            return $profile;
        });
    }

    /** @param  array{version: string, sha256: string}  $policy */
    private function record(User $user, string $action, array $policy, string $channel): void
    {
        ConsentRecord::create([
            'user_id' => $user->id,
            'purpose' => self::PURPOSE,
            'policy_version' => $policy['version'],
            'policy_text_sha256' => $policy['sha256'],
            'action' => $action,
            'channel' => $channel,
        ]);

        $this->audit->record(
            $action === ConsentRecord::GRANTED ? 'privacy.consent_granted' : 'privacy.consent_withdrawn',
            $user,
            $user,
            metadata: ['purpose' => self::PURPOSE, 'policy_version' => $policy['version']],
        );
    }
}
