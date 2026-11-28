<?php

namespace App\Modules\Talent\Rules;

use App\Modules\Talent\Models\ReferenceItem;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * A reference id that is active, or one the user already has saved (so an
 * entry retired later does not block saving the rest of the profile, D-045).
 */
class SelectableReference implements ValidationRule
{
    /**
     * @param  class-string<ReferenceItem>  $model
     * @param  list<string>  $alreadySaved
     */
    public function __construct(private readonly string $model, private readonly array $alreadySaved = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Str::isUuid($value)) {
            $fail('The selected :attribute is invalid.');

            return;
        }

        if (in_array($value, $this->alreadySaved, true)) {
            if (! $this->model::whereKey($value)->exists()) {
                $fail('The selected :attribute is invalid.');
            }

            return;
        }

        if (! $this->model::whereKey($value)->where('status', ReferenceItem::ACTIVE)->exists()) {
            $fail('The selected :attribute is not available.');
        }
    }
}
