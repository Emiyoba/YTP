<?php

namespace App\Modules\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Models\CreditPackagePrice;
use App\Modules\Finance\Models\CreditPriceRequest;
use App\Modules\Finance\Services\FinanceRefused;
use App\Modules\Finance\Services\PriceRequests;
use App\Modules\Payments\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Packages and prices (M4.8, D-124; F7, P1–P6). Staff see every package, on sale or not, with its
 * current prices and full price history; propose new packages and changes for a second person to
 * approve; and take a package off sale at once in an emergency.
 */
class PriceController extends Controller
{
    /** Seeing packages needs credits.prices.manage or credits.view_all (checked before anything else). */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('credits.prices.manage') || $request->user()->can('credits.view_all'), 403);
        $packages = CreditPackage::with(['prices' => fn ($q) => $q->orderByDesc('valid_from')])->orderBy('credits')->orderBy('code')->get();
        $names = $this->names($packages->flatMap(fn ($p) => $p->prices->pluck('set_by')));
        $open = CreditPriceRequest::where('status', CreditPriceRequest::REQUESTED)->whereNotNull('package_id')->pluck('package_id')->countBy();

        return response()->json([
            'data' => $packages->map(function (CreditPackage $p) use ($names, $open) {
                $current = fn (string $c) => $p->prices->first(fn ($x) => $x->currency === $c && $x->valid_until === null);

                return [
                    'id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'credits' => $p->credits, 'on_sale' => $p->active,
                    'prices' => [
                        'ZMW' => $this->price($current('ZMW'), $p->credits),
                        'USD' => $this->price($current('USD'), $p->credits),
                    ],
                    'open_requests' => $open->get($p->id, 0),
                    'history' => $p->prices->map(fn (CreditPackagePrice $x) => [
                        'id' => $x->id, 'currency' => $x->currency, 'amount' => $x->amount, 'display' => $x->money()->format(),
                        'valid_from' => $x->valid_from->toIso8601String(), 'valid_until' => $x->valid_until?->toIso8601String(),
                        'set_by' => $names->get($x->set_by),
                    ])->values(),
                ];
            })->values(),
            'limits' => collect(['ZMW', 'USD'])->mapWithKeys(fn ($c) => [$c => [
                'min' => PriceRequests::limits($c)[0], 'max' => PriceRequests::limits($c)[1],
                'display' => (new Money(PriceRequests::limits($c)[0], $c))->format().' to '.(new Money(PriceRequests::limits($c)[1], $c))->format(),
            ]]),
            'you_can_request' => $request->user()->can('credits.prices.manage'),
        ]);
    }

    public function store(Request $request, PriceRequests $requests): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([CreditPriceRequest::NEW_PACKAGE, CreditPriceRequest::CHANGE])],
            'note' => ['required', 'string', 'min:10', 'max:500'],
            'package_id' => ['exclude_unless:kind,change', 'required', 'uuid', 'exists:credit_packages,id'],
            'code' => ['exclude_unless:kind,new_package', 'required', 'string', 'regex:/^[a-z0-9][a-z0-9-]{1,39}$/'],
            'credits' => ['exclude_unless:kind,new_package', 'required', 'integer', 'between:1,1000000'],
            'name' => ['required_if:kind,new_package', 'nullable', 'string', 'min:2', 'max:80'],
            'zmw_amount' => ['required_if:kind,new_package', 'nullable', 'integer', 'min:1'],
            'usd_amount' => ['required_if:kind,new_package', 'nullable', 'integer', 'min:1'],
            'put_on_sale' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => 'Use 2 to 40 lower-case letters, digits and dashes, starting with a letter or digit.',
        ]);
        $note = trim($data['note']);
        $amount = fn (string $k) => isset($data[$k]) ? (int) $data[$k] : null;
        try {
            $created = $data['kind'] === CreditPriceRequest::NEW_PACKAGE
                ? $requests->requestNewPackage($request->user(), [
                    'code' => $data['code'], 'name' => $data['name'], 'credits' => (int) $data['credits'],
                    'zmw_amount' => (int) $data['zmw_amount'], 'usd_amount' => (int) $data['usd_amount'], 'put_on_sale' => $request->boolean('put_on_sale'),
                ], $note)
                : $requests->requestChange($request->user(), CreditPackage::findOrFail($data['package_id']), [
                    'name' => $data['name'] ?? null, 'zmw_amount' => $amount('zmw_amount'), 'usd_amount' => $amount('usd_amount'),
                    'put_on_sale' => $request->boolean('put_on_sale'),
                ], $note);
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => self::present($created)], 201);
    }

    public function decide(Request $request, PriceRequests $requests, string $priceRequest, string $decision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        try {
            $row = $requests->decide($request->user(), $priceRequest, $decision === 'approve', trim($data['note']));
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => self::present($row)]);
    }

    public function cancel(Request $request, PriceRequests $requests, string $priceRequest): JsonResponse
    {
        try {
            $row = $requests->cancel($request->user(), $priceRequest);
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => self::present($row)]);
    }

    public function withdraw(Request $request, PriceRequests $requests, string $package): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:10', 'max:500']]);
        try {
            $row = $requests->withdraw($request->user(), $package, trim($data['note']));
        } catch (FinanceRefused $e) {
            return $this->refused($e->getMessage());
        }

        return response()->json(['data' => ['id' => $row->id, 'code' => $row->code, 'on_sale' => $row->active]]);
    }

    /** A price request as staff see it, with the package's current prices for "old → new". */
    public static function present(CreditPriceRequest $r): array
    {
        $people = User::whereIn('id', array_filter([$r->requested_by, $r->decided_by]))->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => trim($u->first_name.' '.$u->last_name)]);
        $package = $r->package;
        $base = fn (?string $id) => $id === null ? null : CreditPackagePrice::find($id)?->amount;
        $money = fn (?int $amount, string $c) => $amount === null ? null : ['amount' => $amount, 'display' => (new Money($amount, $c))->format()];

        return [
            'id' => $r->id, 'kind' => $r->kind, 'status' => $r->status,
            'package' => $package === null ? null : ['id' => $package->id, 'code' => $package->code, 'name' => $package->name, 'credits' => $package->credits, 'on_sale' => $package->active],
            'code' => $r->code ?? $package?->code, 'credits' => $r->credits ?? $package?->credits,
            'name' => $r->name, 'put_on_sale' => $r->put_on_sale,
            'zmw' => $money($r->zmw_amount, 'ZMW'), 'usd' => $money($r->usd_amount, 'USD'),
            'was' => $r->kind === CreditPriceRequest::CHANGE ? [
                'zmw' => $money($base($r->base_zmw_price_id), 'ZMW'), 'usd' => $money($base($r->base_usd_price_id), 'USD'),
            ] : null,
            'note' => $r->note,
            'requested_by' => $people->get($r->requested_by), 'decided_by' => $people->get($r->decided_by),
            'decided_at' => $r->decided_at?->toIso8601String(), 'decision_note' => $r->decision_note,
            'created_at' => $r->created_at->toIso8601String(),
        ];
    }

    private function price(?CreditPackagePrice $price, int $credits): ?array
    {
        if ($price === null) {
            return null;
        }

        return [
            'id' => $price->id, 'amount' => $price->amount, 'display' => $price->money()->format(),
            // Rounded to the nearest minor unit, so K1.00 for 3 credits shows K0.33. Display only.
            'per_credit_display' => (new Money(intdiv(2 * $price->amount + $credits, 2 * $credits), $price->currency))->format(),
            'since' => $price->valid_from->toIso8601String(),
        ];
    }

    /** @return Collection<string, string> */
    private function names(Collection $ids): Collection
    {
        return User::whereIn('id', $ids->filter()->unique()->values())->get(['id', 'first_name', 'last_name'])
            ->mapWithKeys(fn (User $u) => [$u->id => trim($u->first_name.' '.$u->last_name)]);
    }

    private function refused(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
