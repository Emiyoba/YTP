<?php

namespace App\Modules\Learning\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Learning\Models\LearningCertificate as Certificate;
use App\Modules\Learning\Models\LearningCertificateEvent as Event;
use App\Modules\Learning\Models\LearningEnrolment as Enrolment;
use App\Modules\Talent\Models\TalentCertification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Certificates and records of completion (M8.8, M8_8_PLAN §4.2, D-253).
 *  - L1, L3: the learner asks for it once the course is completed, confirming the name to print.
 *  - L2: the pinned version decides the kind; L4: the certificate keeps its own text.
 *  - L6: the public view; L8, L9: the talent profile; L10, L11: revoke, reissue and one appeal.
 */
class Certificates
{
    public const NAME_PATTERN = "/^\\p{L}[\\p{L} .'’-]*$/u";

    public function __construct(private readonly Enrolments $enrolments, private readonly AuditLogger $audit) {}

    /** What this enrolment can get: `certificate`, `record` or null (L2). */
    public function offered(Enrolment $enrolment): ?string
    {
        $issues = $enrolment->version?->issues;

        return $enrolment->status === Enrolment::COMPLETED && in_array($issues, [Certificate::CERTIFICATE, Certificate::RECORD], true) ? $issues : null;
    }

    /** The enrolment's current certificate (not a replaced one), if any. */
    public function current(Enrolment $enrolment): ?Certificate
    {
        return Certificate::where('enrolment_id', $enrolment->id)->where('status', '<>', Certificate::REPLACED)->first();
    }

    /** L3: the name a learner is offered: their account name. */
    public function defaultName(User $user): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', "{$user->first_name} {$user->last_name}") ?? ''), 0, 120);
    }

    /** L1: issue the enrolment's certificate or record, once, with the confirmed name. */
    public function issue(User $user, string $enrolmentId, string $name): Certificate
    {
        $name = $this->name($name);

        return DB::transaction(function () use ($user, $enrolmentId, $name) {
            $enrolment = $this->enrolments->locked($user, $enrolmentId, false);
            $existing = $this->current($enrolment);
            if ($existing !== null) {
                return $existing; // L16: a second tap gets the same certificate
            }
            $kind = $this->offered($enrolment);
            abort_if($kind === null, 409, $enrolment->status === Enrolment::COMPLETED
                ? 'This course doesn\'t issue a certificate or record.' : 'Complete the course first.');
            $certificate = Certificate::create([
                'kind' => $kind, 'reference' => $this->reference(), 'user_id' => $user->id, 'enrolment_id' => $enrolment->id,
                'course_id' => $enrolment->course_id, 'version_id' => $enrolment->version_id, 'holder_name' => $name,
                'course_title' => $enrolment->version->title, 'version_no' => $enrolment->version->version_no,
                'provider_name' => $enrolment->course->provider->public_name, 'issued_at' => now(), 'status' => Certificate::VALID,
            ]);
            $this->event($certificate, 'issued', $user);
            app(LearnerNotices::class)->certificateIssued($certificate); // M8.10 (N4)

            return $certificate;
        });
    }

    /** @return Collection<int, Certificate> the holder's certificates, newest first, without replaced ones */
    public function mine(User $user): Collection
    {
        return Certificate::where('user_id', $user->id)->where('status', '<>', Certificate::REPLACED)->orderByDesc('issued_at')->get();
    }

    /** The holder's own certificate (any status), or 404. */
    public function own(User $user, string $id): Certificate
    {
        $certificate = Certificate::where('user_id', $user->id)->find($id);
        abort_if($certificate === null, 404);

        return $certificate;
    }

    /** L8: add the holder's valid certificate to their talent profile, once. */
    public function addToProfile(User $user, string $id): TalentCertification
    {
        return DB::transaction(function () use ($user, $id) {
            $certificate = Certificate::where('user_id', $user->id)->lockForUpdate()->find($id);
            abort_if($certificate === null, 404);
            abort_unless($certificate->status === Certificate::VALID, 409, 'Only a valid certificate can be added to your profile.');
            $row = TalentCertification::where('learning_certificate_id', $certificate->id)->first();
            if ($row !== null) {
                return $row;
            }
            abort_if(TalentCertification::where('user_id', $user->id)->count() >= TalentCertification::MAX_PER_USER, 422, 'Your profile already has the most certifications it can hold.');
            $row = new TalentCertification;
            $row->forceFill([
                'user_id' => $user->id, 'name' => mb_substr($certificate->course_title, 0, 150),
                'issuer' => mb_substr($certificate->provider_name, 0, 150), 'issued_on' => $certificate->issued_at->copy()->setTimezone('Africa/Lusaka')->startOfMonth()->toDateString(),
                'credential_id' => $certificate->reference, 'position' => (int) TalentCertification::where('user_id', $user->id)->max('position') + 1,
                'source' => TalentCertification::SOURCE_YTP, 'learning_certificate_id' => $certificate->id,
                'verification_status' => 'verified', 'verified_at' => $certificate->issued_at,
            ])->save();
            $this->event($certificate, 'added_to_profile', $user);

            return $row;
        });
    }

    /** L9: the holder removed it from their profile (through the talent route). */
    public function removedFromProfile(User $user, TalentCertification $row): void
    {
        if ($row->learning_certificate_id !== null && ($certificate = Certificate::find($row->learning_certificate_id)) !== null) {
            $this->event($certificate, 'removed_from_profile', $user);
        }
    }

    /** L11: the holder appeals a revocation, once. */
    public function appeal(User $user, string $id, string $text): Certificate
    {
        return DB::transaction(function () use ($user, $id, $text) {
            $certificate = Certificate::where('user_id', $user->id)->lockForUpdate()->find($id);
            abort_if($certificate === null, 404);
            abort_unless($certificate->status === Certificate::REVOKED && $certificate->appeal_text === null, 409, 'This decision can\'t be appealed (again).');
            $certificate->update(['appeal_text' => trim($text), 'appealed_at' => now()]);
            $this->event($certificate, 'appealed', $user);

            return $certificate;
        });
    }

    /* Staff (learning.certificates.manage) ------------------------------------------------------------------- */

    public function find(string $id): Certificate
    {
        $certificate = Certificate::with(['events', 'predecessor', 'successor'])->find($id);
        abort_if($certificate === null, 404);

        return $certificate;
    }

    /** L10: revoke a valid certificate with a reason the holder sees; it leaves the profile (L9). */
    public function revoke(User $staff, string $id, string $reason): Certificate
    {
        return DB::transaction(function () use ($staff, $id, $reason) {
            $certificate = Certificate::lockForUpdate()->find($id);
            abort_if($certificate === null, 404);
            abort_unless($certificate->status === Certificate::VALID, 409, 'Only a valid certificate can be revoked.');
            $certificate->update(['status' => Certificate::REVOKED, 'revoked_at' => now(), 'revoked_by' => $staff->id, 'revocation_reason' => trim($reason)]);
            TalentCertification::where('learning_certificate_id', $certificate->id)->delete();
            $this->event($certificate, 'revoked', $staff, $reason);
            $this->audit->record('learning.certificate.revoked', $staff, $certificate, metadata: ['reference' => $certificate->reference]);
            app(LearnerNotices::class)->certificateRevoked($certificate); // M8.10 (N3): always emailed

            return $certificate;
        });
    }

    /** L10: a corrected reissue with a new reference; the old one shows "replaced"; the profile row moves with it. */
    public function reissue(User $staff, string $id, string $name, string $reason): Certificate
    {
        $name = $this->name($name);

        return DB::transaction(function () use ($staff, $id, $name, $reason) {
            $old = Certificate::lockForUpdate()->find($id);
            abort_if($old === null, 404);
            abort_unless($old->status === Certificate::VALID && $old->user_id !== null, 409, 'Only a valid certificate can be reissued.');
            $new = Certificate::create([
                ...$old->only(['kind', 'user_id', 'enrolment_id', 'course_id', 'version_id', 'course_title', 'version_no', 'provider_name']),
                'reference' => $this->reference(), 'replaces_id' => $old->id, 'holder_name' => $name, 'issued_at' => now(), 'status' => Certificate::VALID,
            ]);
            $old->update(['status' => Certificate::REPLACED]);
            TalentCertification::where('learning_certificate_id', $old->id)->update(['learning_certificate_id' => $new->id, 'credential_id' => $new->reference]);
            $this->event($old, 'reissued', $staff, $reason);
            $this->event($new, 'issued', $staff, $reason);
            $this->audit->record('learning.certificate.reissued', $staff, $new, metadata: ['reference' => $new->reference, 'replaces' => $old->reference]);
            app(LearnerNotices::class)->certificateReissued($new, trim($reason)); // M8.10 (N3): always emailed

            return $new;
        });
    }

    /** L11: a different administrator keeps the revocation or restores the certificate. */
    public function decide(User $staff, string $id, bool $restore, string $reason): Certificate
    {
        return DB::transaction(function () use ($staff, $id, $restore, $reason) {
            $certificate = Certificate::lockForUpdate()->find($id);
            abort_if($certificate === null, 404);
            abort_unless($certificate->status === Certificate::REVOKED && $certificate->appeal_text !== null && $certificate->appeal_outcome === null, 409, 'There is no open appeal on this certificate.');
            abort_if($certificate->revoked_by === $staff->id, 403, 'A different administrator decides the appeal.');
            $certificate->update([
                'status' => $restore ? Certificate::VALID : Certificate::REVOKED, 'appeal_outcome' => $restore ? 'restored' : 'kept',
                'appeal_decided_by' => $staff->id, 'appeal_decided_at' => now(), 'appeal_reason' => trim($reason),
            ]);
            $this->event($certificate, $restore ? 'restored' : 'appeal_kept', $staff, $reason);
            $this->audit->record($restore ? 'learning.certificate.restored' : 'learning.certificate.appeal_kept', $staff, $certificate, metadata: ['reference' => $certificate->reference]);
            app(LearnerNotices::class)->certificateAppealDecided($certificate); // M8.10 (N3): always emailed

            return $certificate;
        });
    }

    /* Shared -------------------------------------------------------------------------------------------------- */

    /** @return array<string, mixed>|null L6: the public view of a reference, or null when unknown */
    public function verify(string $typed): ?array
    {
        $certificate = Certificate::with('successor')->where('reference', Certificate::normalise($typed))->first();
        if ($certificate === null) {
            return null;
        }
        if ($certificate->holder_name === null) {
            return ['reference' => Certificate::display($certificate->reference), 'available' => false];
        }

        return [
            'reference' => Certificate::display($certificate->reference), 'available' => true, 'kind' => $certificate->kind,
            'holder_name' => $certificate->holder_name, 'course_title' => $certificate->course_title, 'version_no' => $certificate->version_no,
            'provider_name' => $certificate->provider_name, 'issued_on' => $certificate->issued_at->copy()->setTimezone('Africa/Lusaka')->toDateString(),
            'status' => $certificate->status,
            'revoked_on' => $certificate->status === Certificate::REVOKED ? $certificate->revoked_at?->copy()->setTimezone('Africa/Lusaka')->toDateString() : null,
            'replaced_by' => $certificate->status === Certificate::REPLACED && $certificate->successor !== null ? Certificate::display($certificate->successor->reference) : null,
        ];
    }

    /** The public verification address of a reference (L5, L6). */
    public static function verifyUrl(string $reference): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/certificates/verify/'.Certificate::display($reference);
    }

    /** L3: trimmed, single-spaced, 2 to 120 characters of letters, spaces, hyphens, apostrophes and full stops. */
    public function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw ValidationException::withMessages(['name' => 'Use 2 to 120 letters, spaces, hyphens, apostrophes or full stops.']);
        }

        return $name;
    }

    /** L5: YTP- and 16 characters from a secure random source; retried on the (unlikely) clash. */
    private function reference(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 16; $i++) {
                $code .= Certificate::ALPHABET[random_int(0, 31)];
            }
            $reference = 'YTP-'.$code;
        } while (Certificate::where('reference', $reference)->exists());

        return $reference;
    }

    private function event(Certificate $certificate, string $event, ?User $actor, ?string $reason = null): void
    {
        Event::create(['certificate_id' => $certificate->id, 'event' => $event, 'actor_id' => $actor?->id, 'reason' => $reason === null ? null : trim($reason)]);
    }

    /** For the learner's views: their certificate in short (L12). @return array<string, mixed>|null */
    public function brief(?Certificate $c, ?User $holder = null): ?array
    {
        if ($c === null) {
            return null;
        }

        return [
            'id' => $c->id, 'kind' => $c->kind, 'reference' => Certificate::display($c->reference), 'status' => $c->status,
            'holder_name' => $c->holder_name, 'course_title' => $c->course_title, 'version_no' => $c->version_no, 'provider_name' => $c->provider_name,
            'issued_at' => $c->issued_at->toIso8601ZuluString(), 'verify_url' => self::verifyUrl($c->reference),
            'revoked_at' => $c->revoked_at?->toIso8601ZuluString(), 'revocation_reason' => $c->revocation_reason,
            'appeal' => $c->appeal_text === null ? null : [
                'text' => $c->appeal_text, 'appealed_at' => $c->appealed_at?->toIso8601ZuluString(), 'outcome' => $c->appeal_outcome,
                'reason' => $c->appeal_reason, 'decided_at' => $c->appeal_decided_at?->toIso8601ZuluString(),
            ],
            'can_appeal' => $c->status === Certificate::REVOKED && $c->appeal_text === null,
            'on_profile' => TalentCertification::where('learning_certificate_id', $c->id)->exists(),
            'enrolment_id' => $c->enrolment_id,
        ];
    }
}
