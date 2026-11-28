<?php

namespace App\Modules\Talent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $title
 * @property int $position
 */
class TalentCareerInterest extends Model
{
    use HasUuids;

    protected $fillable = ['title', 'position'];
}
