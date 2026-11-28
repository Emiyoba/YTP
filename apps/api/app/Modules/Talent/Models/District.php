<?php

namespace App\Modules\Talent\Models;

/**
 * Imported only from an approved official dataset (D-037); none in Stage 2.
 *
 * @property string $province_id
 * @property string $source
 * @property string $edition
 */
class District extends ReferenceItem
{
    protected $fillable = ['province_id', 'slug', 'name', 'official_code', 'source', 'edition', 'status'];
}
