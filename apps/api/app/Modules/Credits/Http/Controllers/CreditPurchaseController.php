<?php

namespace App\Modules\Credits\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Credits\Models\CreditPackage;
use App\Modules\Credits\Services\CreditPrices;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Http\Controllers\PaymentController;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Services\PaymentConflict;
use App\Modules\Payments\Services\PaymentLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Buying credits (M4.4, D-120; F2, F3). The person sees the packages with prices in the currency
 * of the billing country they confirm (kwacha in Zambia, US dollars elsewhere), then starts a
 * payment. The price is read from the database, never from the request, and kept on the payment.
 */
class CreditPurchaseController extends Controller
{
    public function packages(Request $request): JsonResponse
    {
        $data = $request->validate(['country' => ['nullable', 'string', 'size:2']]);
        $suggested = CreditPrices::suggestedCountry($request->user(), $request->header((string) config('payments.country_header')));
        $country = isset($data['country']) ? strtoupper($data['country']) : $suggested;
        if ($country !== null && ! CreditPrices::isCountry($country)) {
            return response()->json(['message' => 'Choose a country from the list.', 'errors' => ['country' => ['Choose a country from the list.']]], 422);
        }
        $currency = $country === null ? null : CreditPrices::currencyFor($country);

        $packages = CreditPackage::where('active', true)->orderBy('credits')->get()
            ->map(function (CreditPackage $p) use ($currency) {
                $price = $currency === null ? null : $p->currentPrice($currency);

                return $currency !== null && $price === null ? null : [
                    'code' => $p->code,
                    'name' => $p->name,
                    'credits' => $p->credits,
                    'price' => $price === null ? null : $price->money()->toArray() + ['display' => $price->money()->format()],
                ];
            })->filter()->values();

        return response()->json([
            'suggested_country' => $suggested,
            'country' => $country,
            'currency' => $currency,
            'currency_rule' => 'In Zambia you pay in kwacha (ZMW). Everywhere else you pay in US dollars (USD). Choose the country you are paying from.',
            'about' => 'Credits are not money. They cannot be refunded, exchanged or transferred, and they do not expire.',
            'packages' => $packages,
        ]);
    }

    public function store(Request $request, PaymentLedger $ledger): JsonResponse
    {
        $fake = config('payments.gateway') === 'fake';
        $data = $request->validate([
            'package' => ['required', 'string', 'max:40'],
            'country' => ['required', 'string', 'size:2'],
            'accept_terms' => ['accepted'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            // Only the test gateway takes a scenario (local and testing environments).
            'scenario' => $fake ? ['nullable', 'string', 'max:30'] : ['prohibited'],
        ], [
            'accept_terms.accepted' => 'Confirm that you understand credits are non-refundable.',
        ]);
        $country = strtoupper($data['country']);
        if (! CreditPrices::isCountry($country)) {
            return response()->json(['message' => 'Choose a country from the list.', 'errors' => ['country' => ['Choose a country from the list.']]], 422);
        }
        $package = CreditPackage::where('code', $data['package'])->where('active', true)->first();
        $price = $package?->currentPrice(CreditPrices::currencyFor($country));
        if ($price === null) {
            return response()->json(['message' => 'This package is not available.', 'errors' => ['package' => ['This package is not available.']]], 422);
        }

        try {
            $payment = $ledger->start($request->user(), Payment::CREDIT_PURCHASE, $price->money(), $data['idempotency_key'], [
                'package_code' => $package->code,
                'package_name' => $package->name,
                'credits' => $package->credits,
                'price_id' => $price->id,
                'billing_country' => $country,
            ], array_filter(['scenario' => $data['scenario'] ?? null]));
        } catch (PaymentConflict) {
            return response()->json(['message' => 'This request was already used for a different purchase. Start again.'], 409);
        } catch (PaymentsUnavailable) {
            return response()->json(['message' => 'Payments are not available right now. Nothing was charged.'], 503);
        }

        return response()->json(['data' => PaymentController::summary($payment)], $payment->wasRecentlyCreated ? 201 : 200);
    }
}
