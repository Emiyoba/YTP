<?php

namespace App\Modules\Talent\Models;

/**
 * ISO 3166-1 alpha-2 country (D-049), seeded from database/data/countries.json.
 *
 * @property string $iso_alpha2
 */
class Country extends ReferenceItem
{
    protected $fillable = ['slug', 'iso_alpha2', 'name', 'status', 'sort_order'];
}
