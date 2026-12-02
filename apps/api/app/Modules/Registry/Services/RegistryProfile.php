<?php

namespace App\Modules\Registry\Services;

use App\Models\User;
use App\Modules\Cvs\Services\CvSnapshotBuilder;
use App\Modules\Documents\Models\Document;
use App\Modules\Talent\Models\TalentProfile;

/**
 * The profile a registry officer sees (D-098 §8.1): the same filtered content as other third
 * parties (moderated skills and languages hidden). Never CVs, referees, consent records or the
 * email address. Clean supporting documents are listed only to holders of the document permission.
 */
class RegistryProfile
{
    /** Sections shown to registry staff. Referees (third-party data) are deliberately absent. */
    public const SECTIONS = ['experience', 'education', 'certifications', 'skills', 'languages', 'projects', 'links'];

    public function __construct(private readonly CvSnapshotBuilder $sections) {}

    /** @return array<string, mixed> */
    public function build(User $subject, bool $withDocuments): array
    {
        $profile = TalentProfile::with('province')->where('user_id', $subject->id)->first();

        $data = [
            'user_id' => $subject->id,
            'name' => $subject->full_name,
            'account_status' => $subject->status,
            'joined' => $subject->created_at->format('Y-m'),
            'profile' => $profile ? [
                'category' => $profile->category,
                'headline' => $profile->headline,
                'bio' => $profile->bio,
                'province' => $profile->province?->name,
                'town' => $profile->town,
                'availability' => $profile->availability,
                'visibility' => $profile->visibility,
            ] : null,
            'sections' => collect(self::SECTIONS)
                ->mapWithKeys(fn (string $key) => [$key => $this->sections->sectionItems($subject, $key)->all()])
                ->all(),
        ];

        if ($withDocuments) {
            $data['documents'] = Document::where('user_id', $subject->id)->where('purpose', 'evidence')
                ->where('scan_status', Document::CLEAN)->whereNull('deleted_at')->orderBy('created_at')->get()
                ->map(fn (Document $d) => [
                    'id' => $d->id,
                    'name' => $d->original_name,
                    'type' => $d->extension,
                    'size_bytes' => $d->size_bytes,
                    'uploaded_at' => $d->created_at->toIso8601ZuluString(),
                ])->all();
        }

        return $data;
    }
}
