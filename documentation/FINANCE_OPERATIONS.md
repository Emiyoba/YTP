# Finance operations

How YTP staff run payments and YTP Credits: who may do what, two-person control, refunds and
reversals, awards and adjustments, reconciliation, and what the test payment gateway can and cannot
do. Written for M4 (M4_PLAN §M4.7). The decision records hold the full detail: D-115 (the M4 plan and
options F1–F14), D-117 (payments), D-118 and D-119 (credits), D-120 (packages, delivery and refunds),
D-121 (finance roles and reconciliation), D-122 (screens), D-123 (security and recovery), and for the
packages and prices screen (M4.8) D-124 (plan and choices P1–P6) and D-125 (implementation).

Nothing here changes a decision. Where this guide and a decision record differ, the record is right.

---

## 1. Who does what

| Task | Permission | Roles |
|---|---|---|
| See all payments, their history and refunds | `payments.view_all` | YTP Finance Officer, Super Administrator |
| Request a refund of a payment error, record a bank or provider reversal | `payments.refund` | YTP Finance Officer, Super Administrator |
| See any person's credits | `credits.view_all` | YTP Finance Officer, Super Administrator |
| Request an award of credits | `credits.award` | YTP Finance Officer, Super Administrator |
| Request an adjustment of credits | `credits.adjust` | YTP Finance Officer, Super Administrator |
| Approve or reject someone else's refund, award or adjustment | `finance.approve` | YTP Finance Officer, Super Administrator |
| Run reconciliation and resolve findings | `finance.reconcile` | YTP Finance Officer, Super Administrator |
| See packages and prices | `credits.prices.manage` or `credits.view_all` | YTP Finance Officer, Super Administrator |
| Propose a new package or a price change; take a package off sale in an emergency | `credits.prices.manage` | YTP Finance Officer, Super Administrator |
| See allowances, grants, agreements, requests and the usage report (M5a) | `entitlements.view` | YTP Finance Officer, YTP Administrator, Super Administrator |
| Request grants and agreements, add or remove organisations, revoke, ask to cancel, decline requests (M5a) | `entitlements.grants.manage` | YTP Finance Officer, Super Administrator |

- YTP Staff have **no** finance access. YTP Administrators have none either, except seeing allowances (M5a).
- The Finance Officer role is given in **Administration → Users** like any other role, and every
  role change is in the audit log.
- Staff screen: **YTP Administration → Finance** (Payments, Requests to approve, Packages and prices, Reconciliation, Allowances).

## 2. Two-person control

Every action that moves money or credits needs **two different people**:

1. One person **requests** it (a refund, an award, an adjustment, a new package or a price change), with a note.
2. A **different** person with `finance.approve` approves or rejects it, with a note.

The person who requested cannot decide their own request: the screen shows no decision buttons on
your own requests, the API refuses, and a database rule refuses it even if both were bypassed. Only
the requester may cancel an award, adjustment or price request that is still waiting. If two officers decide the same
request at once, only one decision is kept (tested with simultaneous processes, D-123).

Bank or provider reversals are recorded by one person, because the money has already gone back; the
credits taken back are recorded with them.

## 3. Credits are non-refundable

People cannot ask for money back for credits they bought, spent or not (F5). Every purchase screen says
so before payment. There is no refund request for users. Credits cannot be withdrawn, transferred or
exchanged for cash, and they do not expire.

## 4. Refunds of payment errors

Only for a payment error (Finance → payment → **Request a refund**):

| Reason | When |
|---|---|
| Double charge | The person was charged twice for one purchase |
| Not delivered | Credits could not be issued because of a fault on YTP's side |
| Unauthorised | The account owner did not make the payment |

After approval the refund is sent through the gateway. When the gateway confirms it, any credits left
from that payment are taken back by a new reversal entry (the original entries are kept). The balance
never goes below zero: credits already spent are recorded as a **shortfall** finding for staff to
decide. A refund that the gateway reports as failed stays recorded as failed; request a new one if it
is still owed.

## 5. Bank or provider reversals

For a card chargeback or a mobile money reversal (Finance → payment → **Record a bank or provider
reversal**). The credits still left from that payment are taken back at once; any shortfall becomes a
reconciliation finding (for example, to decide whether to pause purchases on that account).

## 6. Awards and adjustments

Finance → a person's credits → **Request credits**. An award gives credits (for example, a programme
welcome award); an adjustment corrects a balance up or down. Both need a reason of at least ten
characters and a second person's approval. Nothing is posted until approval. Adjustments down cannot
take a balance below zero.

## 7. Reconciliation

Runs every day at 04:15 (`ytp:finance-reconcile`) and on demand (Finance → Reconciliation → **Run
now**). It only reads: it never changes a payment, a balance or a credit. Each problem it finds is a
**finding**, one open finding per problem; when a later run no longer sees the problem, the finding is
**cleared** automatically. Staff can **resolve** a finding with a note (what was done about it).

| Check | Means |
|---|---|
| `paid_without_credits` | A successful credit purchase has no credits issued |
| `credits_without_payment` | Credits were issued for a payment that is missing or did not succeed |
| `duplicate_issue` | A payment issued credits more than once |
| `balance_mismatch` | An account balance differs from its entries |
| `books_unbalanced` | All credit accounts together do not add up to zero |
| `pending_past_expiry` | A payment is still pending well after it should have expired |
| `flagged_payment` | The provider reported a different amount or currency |
| `late_success_ignored` | The provider reported success after the payment had ended: money may have been taken without credits |
| `refund_without_reversal` | A refund or reversal succeeded but the credits taken back were not recorded |
| `reversal_shortfall` | Credits had already been spent when a payment was refunded or reversed |
| `undelivered_outbox` | A successful payment is still waiting to be delivered |

A fresh success gets 15 minutes for delivery before it becomes a finding. If the worker was down, the
every-minute sweep (`ytp:payments-fulfil`) delivers anything waiting once it is back, and the next run
clears the finding (tested in D-123). `books_unbalanced`, `balance_mismatch` and `duplicate_issue`
should never appear: the database refuses such entries. Treat one as an incident and tell the
developers.

## 8. How a payment is confirmed

"Successful" is shown only when YTP has confirmed the payment with the provider: from a signed
callback or from asking the provider. Amounts, currencies, statuses or prices sent by a browser are
ignored. Forged, altered, stale and repeated callbacks change nothing, and repeated or simultaneous
confirmations issue credits once (D-123). Pending payments expire after 30 minutes.

## 9. The test payment gateway (FakeGateway)

M4 has **no real payment provider**. Only the test gateway exists, and:

- it works only when `APP_ENV` is `local` or `testing`; the API refuses to start with
  `PAYMENT_GATEWAY=fake` anywhere else;
- with no gateway configured, buying is refused with a clear message;
- no money moves; it simulates success, failure, cancellation and pending payments;
- the screens for people are hidden unless `PAYMENTS_USER_FEATURES=true` (off by default outside
  testing).

Connecting a real provider (for example a Zambian mobile money aggregator) needs its own plan and
approval: a contract, a gateway class behind the same interface, its callback signatures and a
security review.

## 10. Packages and prices (M4.8)

Screen: **YTP Administration → Finance → Packages and prices**. Every package, on sale or not, with
its kwacha and dollar prices, the price per credit, and (on the package's page) every price it has had,
who approved it and when.

- **One fixed price per currency.** Kwacha for people paying from Zambia, US dollars elsewhere; never
  converted from an exchange rate. A price is never edited or deleted: a new price ends the old one.
- **Changes need two people (P1).** Propose a change on the package's page (a new name, a new kwacha
  price, a new dollar price, or putting it back on sale) or a new package on the list page, with a
  reason. A different person with `finance.approve` approves it in **Requests to approve**, and it takes
  effect at once (P6). Before sending, the form shows old → new and warns if a price moves by more
  than half.
- **Limits (P4):** K1.00 to K100,000.00 and US$0.50 to US$5,000.00. A developer can change them in
  `config/payments.php`.
- **New packages** need a code (never changes), a name, a number of credits and both prices. They start
  **off sale** unless the request asks for them to go on sale when approved (P5).
- **The number of credits never changes (P3).** To sell a different number, create a new package and take
  the old one off sale. The database refuses any change to a package's code or credits.
- **Lost updates are refused.** A request remembers the prices it was made against. If someone else's
  change was approved in between, approval is refused: "The prices have changed since this request was
  made; make a new request." Cancel or reject the old request and make a new one.
- **Emergency stop (P2).** **Take off sale now** on the package's page: one person, at once, with a note
  and a confirmation tick. Buyers stop seeing the package immediately. Putting it back on sale needs a
  request and a second person.
- **Payments already started** keep the price and credits they started with, whatever changes later.
- Every step is in the audit log: `finance.price_change_requested`, `…_approved`, `…_rejected`,
  `…_cancelled` and `finance.package_withdrawn`, with old and new amounts.

## 11. Allowances (M5a)

Screen: **YTP Administration → Finance → Allowances** (`M5A_PLAN.md`, D-139). Allowances are
limits on what organisations (and later people) may use, such as **invitations to apply: 20 in any
24 hours**. They are not money and nothing is sold: M5a only lets YTP raise a limit for a time.

- **Free defaults** are the same for everyone and are listed in the feature catalogue on the screen.
  They change only through a database migration approved by the product owner; the database refuses
  any other change.
- **Three kinds of grant:** a **partner programme** (under a partner agreement), **complimentary** and
  a **staff correction**. Each has a value within the feature's highest grant, a first and last day
  (Lusaka dates, at most 12 months), and a reason. The highest current grant applies. A suspended
  organisation gets only the free limit while it is suspended.
- **Individual grants need two people.** Request it on **Grants** (or answer an organisation's request
  from the waiting list); a different person with `finance.approve` approves or rejects it. Only the
  requester may cancel it while it waits.
- **Partner agreements:** record the signed agreement (reference, partner, dates of at most five years,
  what each organisation gets, the most organisations it may cover, and an optional partner contact
  seen only by staff). A different person approves it. After that, **one** officer adds organisations
  within its terms, and each gets a grant until the earlier of the agreement's last day and 12 months.
  Removing an organisation ends its grant at once, with a reason.
- **Cancelling an agreement needs two people:** one asks with a reason; a different person with
  `finance.approve` confirms it (every grant under it ends and each organisation is told) or it is
  turned down (or withdrawn by the person who asked).
- **Revoking a grant** is one person, at once, with a reason the holder reads; nothing already done is
  undone.
- **Organisations' requests:** any member may ask, with a reason and optionally a number. One request
  waits at a time, at most 3 in 30 days, none while suspended. Staff answer with a grant, a place in an
  agreement, or a decline with a message. The owners and the person who asked are told the outcome.
- **Notices:** the holder is told when a grant is given or revoked, 14 days before it ends and on its last
  day (`ytp:entitlement-notices`, daily 07:15 Lusaka), unless another grant follows on.
- **Usage report** (Allowances → Usage report, CSV download): where limits were reached (counted per
  organisation and hour), the requests and how long they took to decide, and what each agreement
  produced (invitations sent, beyond the free limit, and leading to an application). Organisations and
  counts only, never a young person.
- Every step is in the audit log: `entitlements.grant_requested`, `…_approved`, `…_rejected`,
  `…_cancelled`, `…_revoked`; `entitlements.agreement_requested`, `…_approved`, `…_rejected`,
  `…_withdrawn`, `…_organisation_added`, `…_cancel_requested`, `…_cancel_turned_down`,
  `…_cancelled`; `entitlements.request_made`, `…_granted`, `…_declined`, `…_withdrawn`.

## 12. Configuration

| Variable | Default | Purpose |
|---|---|---|
| `PAYMENT_GATEWAY` | `fake` in local and testing, none elsewhere | Which gateway is used |
| `PAYMENT_FAKE_SECRET` | derived from the app key | Signing secret for test callbacks |
| `PAYMENTS_USER_FEATURES` | on in testing only | Shows the wallet and buying screens |
| `PAYMENTS_TRUST_COUNTRY_HEADER` | `false` | Use a proxy's country header to suggest the paying country |
| `PAYMENTS_COUNTRY_HEADER` | `CF-IPCountry` | The header name, when trusted |
| `payments.price_limits` (config file, not an environment variable) | K1.00 to K100,000.00; US$0.50 to US$5,000.00 | Everyday price limits (P4); the database refuses more than 10,000,000 minor units |

The paying country is only suggested; the person chooses it. Zambia pays in kwacha (ZMW), elsewhere
in US dollars (USD). Test packages (`ytp:credit-packages-test`) exist only in local and testing.

## 13. Known limits

- No real provider, so no real money, refunds or chargebacks have been processed.
- Prices take effect at once on approval; a future start date is not offered (P6).
- No discounts, promotion codes or taxes on the price; only kwacha and US dollars.
- Spending credits on services is in place in the ledger, but no YTP service charges credits yet.
- A person's personal data download includes their payments and credit history (F13); staff identities
  and provider details are left out.
- Allowances (M5a) cannot be bought: plans, prices and checkout are M5b, not approved (D-133, D-139). Only one feature is limited so far (invitations to apply).
