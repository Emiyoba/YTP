<?php

namespace App\Modules\Documents\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Documents\Models\Document;
use App\Modules\Documents\Models\TalentEvidence;
use App\Modules\Talent\Models\TalentCertification;
use App\Modules\Talent\Models\TalentEducation;
use App\Modules\Talent\Models\TalentExperience;
use App\Modules\Talent\Models\TalentProject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Evidence links (M2 Stage 6.3, D-088): a user attaches their own clean
 * documents to their own profile records. Every lookup is owner-scoped, so
 * another user's record or document is "not found" (404). Only clean,
 * undeleted documents can be attached (D-038); the database enforces the same.
 * Attaching locks the document row, as deleting does, so a document cannot be
 * linked and deleted at once (D-039).
 */
class EvidenceLinks
{
    /** URL collection => [record type, model]. */
    public const COLLECTIONS = [
        'education' => ['education', TalentEducation::class],
        'certifications' => ['certification', TalentCertification::class],
        'experiences' => ['experience', TalentExperience::class],
        'projects' => ['project', TalentProject::class],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, TalentEvidence> the record's links after attaching */
    public function attach(User $user, string $collection, string $recordId, string $documentId): Collection
    {
        [$type, $model] = self::COLLECTIONS[$collection];

        return DB::transaction(function () use ($user, $type, $model, $recordId, $documentId) {
            $record = $model::where('user_id', $user->id)->whereKey($recordId)->lockForUpdate()->firstOrFail();
            $document = Document::where('user_id', $user->id)->where('purpose', 'evidence')->whereNull('deleted_at')->whereKey($documentId)->lockForUpdate()->firstOrFail();
            if (! $document->isUsable()) {
                abort(409, 'Only documents that passed the security check can be attached.');
            }

            $links = TalentEvidence::where('record_type', $type)->where('record_id', $record->getKey());
            if (! (clone $links)->where('document_id', $document->id)->exists()) {
                if ((clone $links)->count() >= TalentEvidence::MAX_PER_RECORD) {
                    throw ValidationException::withMessages([
                        'document' => 'You can attach up to '.TalentEvidence::MAX_PER_RECORD.' documents to each record.',
                    ]);
                }
                $link = new TalentEvidence;
                $link->forceFill([
                    'user_id' => $user->id,
                    'document_id' => $document->id,
                    'record_type' => $type,
                    'record_id' => $record->getKey(),
                ])->save();
                $this->audit->record('talent.evidence_attached', $user, $document, metadata: [
                    'document_id' => $document->id, 'record_type' => $type, 'record_id' => $record->getKey(),
                ]);
            }

            return $this->forRecord($type, $record->getKey());
        });
    }

    public function detach(User $user, string $collection, string $recordId, string $documentId): void
    {
        [$type, $model] = self::COLLECTIONS[$collection];

        DB::transaction(function () use ($user, $type, $model, $recordId, $documentId) {
            $record = $model::where('user_id', $user->id)->whereKey($recordId)->firstOrFail();
            $link = TalentEvidence::where('user_id', $user->id)->where('record_type', $type)
                ->where('record_id', $record->getKey())->where('document_id', $documentId)->firstOrFail();
            $link->delete();
            $this->audit->record('talent.evidence_detached', $user, null, metadata: [
                'document_id' => $documentId, 'record_type' => $type, 'record_id' => $record->getKey(),
            ]);
        });
    }

    /** @return Collection<int, TalentEvidence> */
    public function forRecord(string $type, string $recordId): Collection
    {
        return TalentEvidence::with('document')->where('record_type', $type)->where('record_id', $recordId)
            ->orderBy('created_at')->get();
    }

    /**
     * Where a document is used, for the 409 on deletion: record type, id and a short label.
     *
     * @return list<array{record_type: string, record_id: string, label: string}>
     */
    public function usage(Document $document): array
    {
        $models = collect(self::COLLECTIONS)->mapWithKeys(fn (array $c) => [$c[0] => $c[1]]);

        return TalentEvidence::where('document_id', $document->id)->orderBy('created_at')->get()
            ->map(function (TalentEvidence $link) use ($models) {
                $record = $models[$link->record_type]::find($link->record_id);

                return ['record_type' => $link->record_type, 'record_id' => $link->record_id, 'label' => $record ? self::label($record) : ''];
            })->all();
    }

    /** A short, human label for a record (no free text beyond its title fields). */
    public static function label(Model $record): string
    {
        return match (true) {
            $record instanceof TalentEducation => (string) ($record->qualification ?: $record->institution_name),
            $record instanceof TalentCertification => (string) $record->name,
            $record instanceof TalentExperience => trim($record->title.($record->organisation ? ' — '.$record->organisation : '')),
            $record instanceof TalentProject => (string) $record->title,
            default => '',
        };
    }
}
