<?php

namespace App\Modules\Cvs\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The user's primary CV: a pointer to one of their own versions (D-041). Deleting
 * that version removes the pointer; nothing is promoted automatically.
 *
 * @property string $user_id
 * @property string $cv_version_id
 */
class PrimaryCv extends Model
{
    public const CREATED_AT = null;

    protected $table = 'talent_primary_cv';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];
}
