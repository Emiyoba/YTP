<?php

namespace App\Modules\Payments\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * F10 (D-115): the person's payment and wallet routes answer only while the user-facing payment
 * features are switched on. Off, they look like routes that do not exist (404) to signed-in people;
 * signed-out callers get 401 first, because Laravel runs authentication before other middleware.
 */
class PaymentUserFeatures
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('payments.user_features'), 404);

        return $next($request);
    }
}
