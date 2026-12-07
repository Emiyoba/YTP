<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Services\CreditPrices;
use App\Modules\Finance\Models\CreditPriceRequest;
use App\Modules\Payments\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Packages and prices under two-person control (M4.8, D-124; F7, P1–P6).
 *  - One person requests a new package or a change (name, kwacha price, dollar price, back on sale);
 *    someone else with finance.approve approves it, and it takes effect at once (P6).
 *  - A request records the current prices it was made against; approving it after someone else's
 *    change was approved is refused, so no change is lost.
 *  - Taking a package off sale is one person, at once, with a note (P2, emergency stop).
 *  - Prices are only ever set through CreditPrices::set(), which ends the old price.
 */
class PriceRequests
{
    public const STALE = 'The prices have changed since this request was made; make a new request.';

    public function __construct(
        private readonly CreditPrices $prices,
        private readonly AuditLogger $audit,
    ) {}

    /** P4: the everyday limits, in minor units, from config. */
    public static function limits(string $currency): array
    {
        return config("payments.price_limits.{$currency}");
    }

    public static function checkAmount(?int $amount, string $currency): void
    {
        if ($amount === null) {
            return;
        }
        [$min, $max] = self::limits($currency);
        if ($amount < $min || $amount > $max) {
            throw new FinanceRefused(sprintf('A %s price must be between %s and %s.', $currency === 'ZMW' ? 'kwacha' : 'dollar',
                (new Money($min, $currency))->format(), (new Money($max, $currency))->format()));
        }
    }

    /** @param array{code: string, name: string, credits: int, zmw_amount: int, usd_amount: int, put_on_sale: bool} $data */
    public function requestNewPackage(User $requester, array $data, string $note): CreditPriceRequest
    {
        self::checkAmount($data['zmw_amount'], 'ZMW');
        self::checkAmount($data['usd_amount'], 'USD');
        $this->checkCodeFree($data['code']);

        return DB::transaction(function () use ($requester, $data, $note) {
            $request = CreditPriceRequest::create([
                'kind' => CreditPriceRequest::NEW_PACKAGE, 'code' => $data['code'], 'name' => trim($data['name']), 'credits' => $data['credits'],
                'zmw_amount' => $data['zmw_amount'], 'usd_amount' => $data['usd_amount'], 'put_on_sale' => $data['put_on_sale'],
                'note' => $note, 'status' => CreditPriceRequest::REQUESTED, 'requested_by' => $requester->id,
            ]);
            $this->audit->record('finance.price_change_requested', $requester, $request, metadata: [
                'kind' => $request->kind, 'code' => $request->code, 'credits' => $request->credits,
                'new' => ['name' => $request->name, 'ZMW' => $request->zmw_amount, 'USD' => $request->usd_amount, 'on_sale' => $request->put_on_sale],
            ]);

            return $request;
        });
    }

    /** @param array{name?: ?string, zmw_amount?: ?int, usd_amount?: ?int, put_on_sale?: bool} $data */
    public function requestChange(User $requester, CreditPackage $package, array $data, string $note): CreditPriceRequest
    {
        $name = isset($data['name']) ? trim($data['name']) : null;
        $name = $name === $package->name ? null : $name;
        $zmw = $data['zmw_amount'] ?? null;
        $usd = $data['usd_amount'] ?? null;
        $onSale = (bool) ($data['put_on_sale'] ?? false);
        $current = ['ZMW' => $package->currentPrice('ZMW'), 'USD' => $package->currentPrice('USD')];
        $zmw = $zmw !== null && $current['ZMW']?->amount === $zmw ? null : $zmw;
        $usd = $usd !== null && $current['USD']?->amount === $usd ? null : $usd;
        if ($onSale && $package->active) {
            throw new FinanceRefused('This package is already on sale.');
        }
        if ($name === null && $zmw === null && $usd === null && ! $onSale) {
            throw new FinanceRefused('Nothing would change: give a new name, a new price or put the package back on sale.');
        }
        self::checkAmount($zmw, 'ZMW');
        self::checkAmount($usd, 'USD');

        return DB::transaction(function () use ($requester, $package, $name, $zmw, $usd, $onSale, $current, $note) {
            $request = CreditPriceRequest::create([
                'kind' => CreditPriceRequest::CHANGE, 'package_id' => $package->id, 'name' => $name,
                'zmw_amount' => $zmw, 'usd_amount' => $usd, 'put_on_sale' => $onSale, 'note' => $note,
                'status' => CreditPriceRequest::REQUESTED, 'requested_by' => $requester->id,
                'base_zmw_price_id' => $current['ZMW']?->id, 'base_usd_price_id' => $current['USD']?->id,
            ]);
            $this->audit->record('finance.price_change_requested', $requester, $request, metadata: [
                'kind' => $request->kind, 'code' => $package->code,
                'old' => ['name' => $package->name, 'ZMW' => $current['ZMW']?->amount, 'USD' => $current['USD']?->amount, 'on_sale' => $package->active],
                'new' => ['name' => $name, 'ZMW' => $zmw, 'USD' => $usd, 'on_sale' => $onSale ? true : null],
            ]);

            return $request;
        });
    }

    public function decide(User $decider, string $requestId, bool $approve, string $note): CreditPriceRequest
    {
        return DB::transaction(function () use ($decider, $requestId, $approve, $note) {
            $request = CreditPriceRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->status !== CreditPriceRequest::REQUESTED) {
                throw new FinanceRefused('This request has already been decided.');
            }
            if ($request->requested_by === $decider->id) {
                throw new FinanceRefused('A request must be approved by someone other than the person who made it.');
            }
            $old = null;
            $result = [];
            if ($approve) {
                [$old, $result] = $request->kind === CreditPriceRequest::NEW_PACKAGE
                    ? $this->createPackage($request, $decider)
                    : $this->applyChange($request, $decider);
            }
            $request->forceFill($result + [
                'status' => $approve ? CreditPriceRequest::APPROVED : CreditPriceRequest::REJECTED,
                'decided_by' => $decider->id, 'decided_at' => now(), 'decision_note' => $note,
            ])->save();
            $this->audit->record('finance.price_change_'.($approve ? 'approved' : 'rejected'), $decider, $request, metadata: [
                'kind' => $request->kind, 'package_id' => $request->package_id, 'old' => $old,
                'new' => ['name' => $request->name, 'ZMW' => $request->zmw_amount, 'USD' => $request->usd_amount, 'on_sale' => $request->put_on_sale ?: null],
            ]);

            return $request;
        });
    }

    /** @return array{0: null, 1: array<string, string>} */
    private function createPackage(CreditPriceRequest $request, User $decider): array
    {
        $this->checkCodeFree((string) $request->code, $request->id);
        try {
            $package = CreditPackage::create(['code' => $request->code, 'name' => $request->name, 'credits' => $request->credits, 'active' => $request->put_on_sale]);
        } catch (UniqueConstraintViolationException) {
            throw new FinanceRefused('A package already uses this code.');
        }

        return [null, [
            'package_id' => $package->id,
            'new_zmw_price_id' => $this->prices->set($package, new Money((int) $request->zmw_amount, 'ZMW'), $decider)->id,
            'new_usd_price_id' => $this->prices->set($package, new Money((int) $request->usd_amount, 'USD'), $decider)->id,
        ]];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>} */
    private function applyChange(CreditPriceRequest $request, User $decider): array
    {
        // The package lock orders approvals for one package; the prices are read after it is held.
        $package = CreditPackage::whereKey($request->package_id)->lockForUpdate()->firstOrFail();
        $current = ['ZMW' => $package->currentPrice('ZMW'), 'USD' => $package->currentPrice('USD')];
        if ($current['ZMW']?->id !== $request->base_zmw_price_id || $current['USD']?->id !== $request->base_usd_price_id) {
            throw new FinanceRefused(self::STALE);
        }
        if ($request->put_on_sale && $package->active) {
            throw new FinanceRefused('This package is already on sale.');
        }
        $old = ['name' => $package->name, 'ZMW' => $current['ZMW']?->amount, 'USD' => $current['USD']?->amount, 'on_sale' => $package->active];
        $result = [];
        if ($request->zmw_amount !== null) {
            $result['new_zmw_price_id'] = $this->prices->set($package, new Money($request->zmw_amount, 'ZMW'), $decider)->id;
        }
        if ($request->usd_amount !== null) {
            $result['new_usd_price_id'] = $this->prices->set($package, new Money($request->usd_amount, 'USD'), $decider)->id;
        }
        if ($request->name !== null) {
            $package->name = $request->name;
        }
        if ($request->put_on_sale) {
            if ($package->currentPrice('ZMW') === null || $package->currentPrice('USD') === null) {
                throw new FinanceRefused('A package goes on sale only with a kwacha and a dollar price.');
            }
            $package->active = true;
        }
        $package->save();

        return [$old, $result];
    }

    public function cancel(User $requester, string $requestId): CreditPriceRequest
    {
        return DB::transaction(function () use ($requester, $requestId) {
            $request = CreditPriceRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();
            if ($request->status !== CreditPriceRequest::REQUESTED || $request->requested_by !== $requester->id) {
                throw new FinanceRefused('Only the person who made an open request can cancel it.');
            }
            $request->forceFill(['status' => CreditPriceRequest::CANCELLED, 'decided_by' => $requester->id, 'decided_at' => now()])->save();
            $this->audit->record('finance.price_change_cancelled', $requester, $request, metadata: ['kind' => $request->kind, 'package_id' => $request->package_id]);

            return $request;
        });
    }

    /** P2: one person, at once, with a note. Putting it back on sale needs a request and a second person. */
    public function withdraw(User $by, string $packageId, string $note): CreditPackage
    {
        return DB::transaction(function () use ($by, $packageId, $note) {
            $package = CreditPackage::whereKey($packageId)->lockForUpdate()->firstOrFail();
            if (! $package->active) {
                throw new FinanceRefused('This package is already off sale.');
            }
            $package->forceFill(['active' => false])->save();
            $this->audit->record('finance.package_withdrawn', $by, $package, metadata: ['code' => $package->code, 'note' => $note]);

            return $package;
        });
    }

    private function checkCodeFree(string $code, ?string $exceptRequest = null): void
    {
        $taken = CreditPackage::where('code', $code)->exists()
            || CreditPriceRequest::where('code', $code)->where('status', CreditPriceRequest::REQUESTED)
                ->when($exceptRequest, fn ($q) => $q->whereKeyNot($exceptRequest))->exists();
        if ($taken) {
            throw new FinanceRefused('A package or an open request already uses this code.');
        }
    }
}
