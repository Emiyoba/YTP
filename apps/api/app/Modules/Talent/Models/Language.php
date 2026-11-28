<?php

namespace App\Modules\Talent\Models;

/**
 * @property ?list<string> $alternative_names
 */
class Language extends ReferenceItem
{
    protected $fillable = ['slug', 'name', 'alternative_names', 'status', 'sort_order'];

    protected function casts(): array
    {
        return ['alternative_names' => 'array'];
    }
}
