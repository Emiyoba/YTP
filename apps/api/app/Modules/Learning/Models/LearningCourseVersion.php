<?php

namespace App\Modules\Learning\Models;

use App\Modules\Documents\Models\Document;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One version of a course (M8.3): the course page fields, the rights declaration and an edit revision (C7).
 *
 * @property string $id
 * @property string $course_id
 * @property int $version_no
 * @property string $status
 * @property string $title
 * @property ?string $summary
 * @property list<string> $objectives
 * @property ?string $category_id
 * @property ?string $level
 * @property string $language
 * @property ?string $language_other
 * @property ?string $estimated_hours
 * @property ?string $prerequisites
 * @property string $issues
 * @property string $access
 * @property ?string $image_document_id
 * @property ?string $rights_confirmed_by
 * @property ?Carbon $rights_confirmed_at
 * @property ?string $third_party_material
 * @property int $revision
 * @property ?string $created_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LearningCourse $course
 * @property-read ?LearningCategory $category
 * @property-read ?Document $image
 */
class LearningCourseVersion extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    /** Versions not yet decided; at most one per course (partial unique index). */
    public const OPEN = ['draft', 'submitted', 'in_review', 'changes_requested'];

    /** C12. */
    public const LANGUAGES = [
        'en' => 'English', 'bem' => 'Bemba', 'nya' => 'Nyanja', 'toi' => 'Tonga', 'loz' => 'Lozi',
        'kqn' => 'Kaonde', 'lun' => 'Lunda', 'lue' => 'Luvale', 'other' => 'Other',
    ];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    /** C11: what the editor offers in M8.3; the CHECK allows `certificate`, `invitation` and `cohort` too. */
    public const ISSUES_OFFERED = ['record', 'none'];

    public const ACCESS_OFFERED = ['open'];

    protected $fillable = [
        'course_id', 'version_no', 'status', 'title', 'summary', 'objectives', 'category_id', 'level', 'language',
        'language_other', 'estimated_hours', 'prerequisites', 'issues', 'access', 'image_document_id',
        'rights_confirmed_by', 'rights_confirmed_at', 'third_party_material', 'revision', 'created_by',
    ];

    protected function casts(): array
    {
        return ['objectives' => 'array', 'rights_confirmed_at' => 'datetime', 'revision' => 'integer', 'version_no' => 'integer'];
    }

    /** @return BelongsTo<LearningCourse, $this> */
    public function course(): BelongsTo
    {
        return $this->belongsTo(LearningCourse::class, 'course_id');
    }

    /** @return BelongsTo<LearningCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(LearningCategory::class, 'category_id');
    }

    /** @return BelongsTo<Document, $this> */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'image_document_id');
    }

    /** @return HasMany<LearningModule, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(LearningModule::class, 'version_id')->orderBy('position');
    }
}
