<?php

namespace App\Modules\Documents\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A private document (M2 Stage 6, D-088). Never publicly addressable: files are
 * read only through the scanner or the owner's session-bound download link.
 *
 * @property string $id
 * @property ?string $user_id
 * @property string $purpose
 * @property ?string $original_name
 * @property string $extension
 * @property string $mime_type
 * @property int $size_bytes
 * @property ?string $sha256
 * @property ?string $storage_key
 * @property string $scan_status
 * @property int $scan_attempts
 * @property ?Carbon $scanned_at
 * @property ?string $scanner_version
 * @property ?string $threat_name
 * @property ?Carbon $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Document extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const CLEAN = 'clean';

    public const INFECTED = 'infected';

    public const FAILED = 'failed';

    /** Every column is written by the document services, never mass-assigned from input. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'scan_attempts' => 'integer',
            'scanned_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** The owner's live documents, plus infected ones for a while so the owner sees why they went. */
    public function scopeVisibleTo(Builder $query, string $userId): Builder
    {
        return $query->where('user_id', $userId)->where('purpose', 'evidence')->whereNull('deleted_at')
            ->where(fn (Builder $q) => $q->where('scan_status', '<>', self::INFECTED)
                ->orWhere('scanned_at', '>=', now()->subDays((int) config('documents.show_infected_for_days'))));
    }

    public function isUsable(): bool
    {
        return $this->scan_status === self::CLEAN && $this->deleted_at === null && $this->storage_key !== null;
    }

    /** @return HasMany<TalentEvidence, $this> where this document is attached as evidence (6.3) */
    public function evidenceLinks(): HasMany
    {
        return $this->hasMany(TalentEvidence::class);
    }
}
