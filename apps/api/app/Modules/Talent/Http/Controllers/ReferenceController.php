<?php

namespace App\Modules\Talent\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Talent\Models\Country;
use App\Modules\Talent\Models\Industry;
use App\Modules\Talent\Models\Language;
use App\Modules\Talent\Models\Province;
use App\Modules\Talent\Models\ReferenceItem;
use Illuminate\Http\JsonResponse;

/**
 * Selectable reference data (active entries only). Slugs are stable
 * identifiers for clients; ids are used in profile payloads.
 */
class ReferenceController extends Controller
{
    public function industries(): JsonResponse
    {
        return $this->list(Industry::class);
    }

    public function provinces(): JsonResponse
    {
        // Districts are not exposed until an approved official dataset is imported (D-037).
        return $this->list(Province::class);
    }

    public function languages(): JsonResponse
    {
        return $this->list(Language::class, fn (Language $l) => ['alternative_names' => $l->alternative_names ?? []]);
    }

    /** ISO 3166-1 alpha-2 countries (D-049), ordered by name. */
    public function countries(): JsonResponse
    {
        return $this->list(Country::class, fn (Country $c) => ['iso_alpha2' => $c->iso_alpha2], 'name');
    }

    /**
     * @param  class-string<ReferenceItem>  $model
     */
    private function list(string $model, ?callable $extra = null, ?string $orderBy = null): JsonResponse
    {
        $query = $model::query()->active();
        if ($orderBy !== null) {
            $query->reorder($orderBy);
        }
        $items = $query->get()->map(fn (ReferenceItem $i) => [
            'id' => $i->id,
            'slug' => $i->slug,
            'name' => $i->name,
        ] + ($extra ? $extra($i) : []));

        return response()->json(['data' => $items])->header('Cache-Control', 'private, max-age=300');
    }
}
