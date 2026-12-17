<?php

namespace App\Modules\Learning\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One option a learner chose in an attempt (M8.7 K10). Changes only while the attempt is open (trigger).
 *
 * @property string $id
 * @property string $attempt_id
 * @property string $question_id
 * @property string $option_id
 */
class LearningQuizAnswer extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['attempt_id', 'question_id', 'option_id'];
}
