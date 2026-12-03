<?php

namespace App\Modules\Opportunities\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An opening of an application's CV or document by the organisation (M3.5). The applicant sees
 * the organisation's name and the date, never who in the organisation opened it.
 *
 * @property string $id
 * @property string $application_id
 * @property ?string $viewer_id
 * @property string $resource
 * @property ?string $document_id
 * @property Carbon $created_at
 */
class ApplicationView extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];
}
