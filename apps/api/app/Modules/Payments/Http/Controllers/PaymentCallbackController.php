<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateway\InvalidWebhook;
use App\Modules\Payments\Gateway\PaymentGateway;
use App\Modules\Payments\Gateway\PaymentsUnavailable;
use App\Modules\Payments\Services\PaymentLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Provider callbacks (M4.2, F9). No session: the gateway checks the signature and its time, and
 * the ledger records each provider event once. Only the configured provider's path answers.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $provider): JsonResponse
    {
        try {
            $gateway = app(PaymentGateway::class);
        } catch (PaymentsUnavailable) {
            abort(404);
        }
        abort_if($provider !== $gateway->name(), 404);

        try {
            $outcome = app(PaymentLedger::class)->handleCallback($request);
        } catch (InvalidWebhook $e) {
            Log::warning('payments.callback_refused', ['provider' => $provider, 'error_code' => $e->errorCode]);

            return response()->json(['message' => 'The callback was refused.'], 400);
        }

        return response()->json(['received' => true, 'outcome' => $outcome]);
    }
}
