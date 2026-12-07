<?php

namespace App\Modules\Payments\Gateways\Fake;

/**
 * What the FakeGateway pretends the provider does with a payment (M4_PLAN §M4.1). Chosen per
 * payment in development and tests only. Choosing a scenario never issues credits: credits come
 * only from a success the ledger has verified.
 */
enum FakeScenario: string
{
    /** The provider confirms the payment. */
    case Succeed = 'succeed';
    /** The provider declines the payment. */
    case Fail = 'fail';
    /** The payment stays pending at the provider. */
    case Pending = 'pending';
    /** The person cancels at the provider. */
    case Cancel = 'cancel';
    /** The provider lets the request expire. */
    case Expire = 'expire';
    /** Starting the payment times out (the outcome is unclear); verification later finds a success. */
    case Timeout = 'timeout';
    /** The provider reports a success for a different amount. */
    case WrongAmount = 'wrong_amount';
    /** The provider reports a success in a different currency. */
    case WrongCurrency = 'wrong_currency';
    /** The first verification finds the payment pending; later ones find a success. */
    case LateSuccess = 'late_success';
}
