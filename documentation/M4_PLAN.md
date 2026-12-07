# M4 Technical Plan: Payments and Credits Core

**Status:** Accepted (D-115, 2026-12-07) with every recommended option in section 5 (F5 and F7 as
decided by the product owner). Under the standing approval D-116, stages M4.1 to M4.7 are built,
fully tested and committed in order without a stop between them, with one report at the end of M4.
**Owner:** Miotech IT Solutions (D-083). Visible names follow D-101 ("YTP", "Powered by Miotech").
**Source:** the roadmap's M4 scope (`DEVELOPMENT_ROADMAP.md`: payment adapter interface,
FakeGateway, payments ledger, credits ledger), expanded from the product owner's proposed M4
implementation outline (2026-12-07). That outline is a proposal, not a set of approved decisions.
This plan keeps that distinction: what is already decided is in section 0, and what still needs a
decision is in section 5.

## 0. Purpose and fixed rules

**Purpose.** Give YTP a reliable financial foundation that later paid features (M5 subscriptions,
M6 marketplace, M7 to M9 paid services) must use. At the end of M4, YTP can create a payment
through a standard interface, simulate its outcome with a FakeGateway, record every payment and
its history, issue credits exactly once when a payment is confirmed, deduct and reverse credits
safely, and give authorised staff an auditable view of all of it.

**Three separate things.** Payments are money collected. Credits are internal platform value.
Entitlements decide what a person may use. M4 builds the first two only. Entitlements are M5 and
are not mixed into M4.

**Rules already accepted. This plan keeps them and does not reopen them:**

| Rule | Source |
|---|---|
| Money is stored as integer minor units (ngwee for ZMW) with an explicit currency; no floats | D-012, ARCHITECTURE §4.4 |
| Separate payments and credits ledgers, linked only by reference | D-012, PROJECT_CONTEXT |
| Financial operations run inside database transactions and are idempotent | D-012, PROJECT_CONTEXT |
| A payment succeeds only after server-side verification with the provider, never because the browser says so | D-012, PROJECT_CONTEXT |
| No live payment integration until separately approved; development uses a fake gateway | D-013 |
| Real providers are built only from official documentation and sandbox credentials; gateway endpoints are never invented | PROJECT_CONTEXT |
| Every provider sits behind an adapter; no provider-specific code in business logic | PROJECT_CONTEXT, ARCHITECTURE §5 |
| Essential youth services stay free: profile, applying for opportunities, core learning and mentorship | PROJECT_CONTEXT |
| Least privilege, staff roles assigned only by a super administrator, append-only audit | D-021, D-027, D-034 |
| No new infrastructure: Next.js, Laravel, PostgreSQL, Redis, MinIO, ClamAV | D-090 |
| Personal data minimisation | D-035 |

**What M4 does not build:** subscription plans or recurring billing (M5); marketplace listings,
orders or commission (M6); mentorship, course or AI payments (M7 to M9); any live gateway such as
mobile money, card or bank (needs its own approval, D-013); tax invoices or receipts with legal
effect (section 5, F11).

## 1. Readiness inspection (done 2026-12-07, read-only)

What M4 builds on:
- **API:** Laravel 13 modules under `app/Modules` (Identity, Audit, Talent, Documents, Cvs,
  Registry, Opportunities). M4 adds a new `Payments` module and a new `Credits` module, matching
  the two ledgers.
- **Conventions:** UUIDv7 keys on domain tables (D-018); database guards as CHECK constraints and
  triggers (M2 and M3 pattern); per-route rate limits; `AuditLogger::record` for sensitive
  actions; RBAC permissions in `config/rbac.php`, applied by `RbacSeeder`; queued work on Redis
  with `afterCommit`; a daily scheduler.
- **Earlier design notes:** `ARCHITECTURE.md` §5 already sketches the gateway interface
  (`initiate`, `verify`, `refund`, `parseWebhook`) and a **double-entry**, append-only credits
  ledger with row-locked balances. The product owner's outline proposes one
  `credit_transactions` table with balances before and after. Decision F6 settles which one.
- **Not present today:** no payment, credit, price or currency code; no Composer package for
  payments; **no country on user accounts or organisations** (talent profiles have only a
  province). This affects the currency rule (F2).
- **Lessons from M3 that apply:** new personal data must be added to the personal data download
  (D-113 item 9), and account deletion must say what happens to it.

## 2. Stages (each planned in detail, accepted, built, tested and committed)

The owner's outline had ten phases. They are grouped here into seven stages of buildable size.
The phase numbers in brackets show where each part of the outline went.

| Stage | Content | Depends on |
|---|---|---|
| M4.1 | Payment domain, gateway interface and FakeGateway (phases 1 to 3) | Plan and section 5 decisions accepted |
| M4.2 | Payments ledger and payment APIs (phase 4) | M4.1 |
| M4.3 | Credits ledger and balance service (phase 5) | — (can follow M4.2) |
| M4.4 | Credit packages, prices and currency; payment to credits; refunds and reversals (phase 6) | M4.2, M4.3 |
| M4.5 | Finance administration, two-person adjustments and reconciliation (phases 7 and 8) | M4.4 |
| M4.6 | Web screens: wallet, payment history, payment status, staff finance screens (phase 9) | M4.5 |
| M4.7 | Security suite, recovery tests, documentation and completion (phase 10) | all |

### M4.1 Payment domain, gateway interface and FakeGateway

> **Implementation (2026-12-07):** M4.1 is built as code only, with no database change: the payment
> record, its database guards and its history are created in M4.2, which owns the payments tables.
> How M4.1 implements this subsection is recorded in D-117.

- **Payment record:** id, account owner (user), unique human-readable reference (for example
  `YTP-PAY-2026-000123`), purpose (`credit_purchase` in M4; more purposes later), amount in minor
  units, currency, provider, provider reference, status, idempotency key, and the times it was
  created, paid, failed, cancelled or expired.
- **Statuses and allowed moves** (enforced by a database trigger as well as in code):

  | From | To |
  |---|---|
  | pending | succeeded, failed, cancelled, expired |
  | succeeded, failed, cancelled, expired | none (final) |

  A final status never changes. A late or repeated callback is recorded as an event, and it does
  not change a final status. A refund is a separate record (M4.4); it never rewrites a successful
  payment.
- **Gateway interface** `PaymentGateway`: `name()`, `initiate(PaymentRequest)`,
  `verify(providerReference)`, `refund(RefundRequest)`, `parseWebhook(request)`. Every method
  returns a normalised `PaymentResult` (internal payment id, provider reference, status, amount,
  currency, safe error code and message). The gateway in use is chosen by configuration, and
  business code depends only on the interface.
- **Uncertain outcomes:** a timeout or provider error leaves the payment `pending`, never failed.
  The outcome is settled by `verify`, by a signed callback, or by the expiry job.
- **FakeGateway** simulates, by a scenario chosen in the test request: success, failure, staying
  pending, cancellation, expiry, timeout (uncertain), duplicate callback, wrong amount, wrong
  currency, and a late confirmation after expiry. It sends **signed** fake callbacks so the real
  webhook path (signature check, replay protection, idempotency) is exercised.
- **FakeGateway safety:**
  - it is available only when `APP_ENV` is `local` or `testing` (browser tests run as `local`); the application refuses
    to start with it configured in production;
  - every screen that uses it says "Test payment, no real money";
  - it never issues receipts and never bypasses validation;
  - choosing a scenario does not issue credits: credits come only from a verified success (M4.4).

### M4.2 Payments ledger and payment APIs

> **Implementation (2026-12-07):** M4.2 is built (migration `400100`). Starting a payment over the
> API arrives with credit packages in M4.4, so that the amount always comes from a server-side
> price; the ledger itself is built and tested here. Details in D-118.

- **Tables:** `payments` (current state), `payment_events` (append-only history: initiated, sent
  to gateway, gateway response, callback received, verified, succeeded, failed, cancelled,
  expired, flagged, refund events). Provider callbacks are deduplicated by a unique
  (provider, provider event id). Only the minimal provider fields needed are kept, never full
  payloads with personal or card data.
- **Integrity in the database:** unique reference; idempotency key unique per account and
  purpose; amount above zero; currency from the allowed list; status moves by trigger; events
  and final payments cannot be updated or deleted.
- **Mismatches:** if the confirmed amount or currency differs from the payment, the payment is
  flagged, issues nothing, and appears in reconciliation (M4.5).
- **Expiry:** pending payments older than the expiry time (proposed 30 minutes; F12) are verified
  once more and then expired by a scheduled job.
- **APIs** (`/api/v1`, final names in the stage plan): start a payment (`POST
  me/payments`, idempotency key required), see one payment and its events, list my payments,
  ask for verification again (`POST me/payments/{id}/verify`, rate limited), the gateway callback
  endpoint (signature required, no session), and staff search (M4.5).
- **Access:** a person sees only their own payments (404 for anyone else's, as in M3).

### M4.3 Credits ledger and balance service

> **Implementation (2026-12-07):** M4.3 is built (migration `400200`, module `Credits`). The
> database itself applies each entry, refuses a person's balance below zero and checks that every
> journal adds up to zero. Genuine two-connection tests come in M4.7. Details in D-119.

- **Credits** belong to one YTP account, are not cash, cannot be withdrawn or transferred, and do
  not expire in M4 (F1, F4).
- **Ledger (recommended design, F6): double-entry, append-only.**
  - `credit_accounts`: one per person, plus a few platform accounts (credits sold, credits
    awarded, credits used, adjustments). Each holds a balance that changes only inside a
    transaction that locks the row.
  - `credit_journals`: one movement, with type (purchase, award, use, refund, reversal,
    adjustment), reason, source type and source reference, and who made it.
  - `credit_entries`: the lines of a journal; the lines of every journal add up to zero; each line
    stores the account's balance after it.
  - The person's balance is checked against the sum of their entries by reconciliation.
- **Rules in the database:** a person's balance can never go below zero; entries and journals
  cannot be updated or deleted; a source (for example a payment) can issue a purchase journal
  only once (unique source reference); a reversal points to the journal it reverses and can
  happen once.
- **Service:** `issue`, `use` (spend), `reverse`, `balance`, `history`. All take an idempotency
  key. Two simultaneous spends larger than the balance cannot both succeed (row lock, tested with
  real parallel connections as in the M2 concurrency harness).
- **No API lets anyone set a balance.** People can read their own balance and history only.
  Nothing spends credits in M4; spending is tested through the service and arrives with M5 and
  later modules.

### M4.4 Credit packages, prices, currency, payment to credits, refunds

> **Implementation (2026-12-07):** M4.4 is built (migration `400300`). Prices are fixed per
> currency and versioned; the billing country is chosen at checkout and only suggested; credits are
> issued once through an outbox; error refunds need two people; reversals record any shortfall.
> Finance screens are M4.5. Details in D-120.

- **Credit packages:** for example "50 credits". Each package has one fixed price per currency
  (ZMW and USD, F2). Prices are set by authorised staff, versioned, and never converted
  automatically from an exchange rate, so Zambian prices stay round kwacha amounts. A payment
  stores a snapshot of the package, the number of credits, the price and the currency, so a
  later price change never alters history. **No real prices are set in M4**; test data only (F3).
- **Currency rule (F2, recommended):**
  - people in Zambia see and pay prices in **kwacha (ZMW)**; people outside Zambia see and pay in
    **US dollars (USD)**;
  - the country is the **billing country confirmed at checkout**. It is pre-filled as Zambia when
    the person has a Zambian province on their profile or when the request clearly comes from
    Zambia. The person can correct it;
  - the prefill is a hint only: no IP address or location is stored; only the chosen currency is
    kept on the payment;
  - a person's currency is fixed for each payment; credits are the same whatever currency paid
    for them.
- **Payment to credits:**
  1. The person picks a package and the price is fixed for their currency.
  2. A `pending` payment is created.
  3. The gateway result is verified on the server.
  4. If amount, currency and reference match, the payment becomes `succeeded` and an outbox row
     is written in the same transaction.
  5. A queued job processes the outbox and issues the purchase journal once (unique source).
  6. If issuing fails, the job retries, and reconciliation catches anything left over.

  Closing the browser, refreshing, a late callback or a repeated confirmation cannot issue credits
  twice.
- **Credits are non-refundable (F5, owner's choice 2026-12-07).** People cannot ask for money
  back for credits they have bought, spent or not. Every purchase screen says so before payment:
  "Credits are non-refundable and have no cash value." There is no refund request for users.
- **Refunds of payment errors only** (`payment_refunds`): a double charge, a payment whose credits
  cannot be issued because of a fault on YTP's side, or a payment the account owner did not make.
  A Finance Officer requests the refund, a second person approves it (M4.5), it is sent through
  the gateway and recorded with its outcome. When the money refund is confirmed, any credits from
  that payment are taken back by a new reversal journal, and the originals are kept.
- **Reversals forced by the bank or provider** (for example a card chargeback or a mobile money
  reversal): the credits still left from that payment are taken back; the balance never goes below
  zero; any shortfall is recorded as a reconciliation finding for staff to decide (for example
  pausing purchases on that account).

### M4.5 Finance administration, two-person adjustments and reconciliation

> **Implementation (2026-12-07):** M4.5 is built (migration `400400`, module `Finance`, role
> `finance_officer`). Refunds, awards and adjustments need two people; reconciliation runs daily and
> on demand, stores its findings and repairs nothing. Details in D-121.

- **New permissions** (proposed names, F7): `payments.view_all`, `payments.refund`,
  `credits.view_all`, `credits.adjust`, `credits.award`, `finance.approve`,
  `finance.reconcile`. They are held by a new **YTP Finance Officer** staff role and by Super
  Administrator. Assigning them follows the existing rank rules (D-021).
- **Two-person control** (same pattern as redactions, D-077): refunds, manual adjustments and
  awards are requested by one person and approved by another. Nobody approves their own request.
  Every request and decision records who, what, why, when and the related reference, in the
  audit log.
- **Staff views:** search payments by reference, person or status; see payment events, a
  person's credit balance and history; see pending requests; see reconciliation findings. Staff
  never see provider payloads or anything a person did not give YTP.
- **Reconciliation** (daily job and on demand): successful payments without credits; credits
  without a valid source; duplicate issues; account balances that differ from their entries;
  pending payments past expiry; flagged mismatches; reversals without an original; shortfalls left
  by bank or provider reversals (F5). Findings are
  stored and listed for staff; repairs go through the two-person adjustment flow, never silent
  edits. When a real gateway is added, its settlement reports are reconciled the same way.

### M4.6 Web screens

> **Implementation (2026-12-07):** M4.6 is built: wallet, buying credits and payment status in the
> Talent and Employer workspaces (only while the switch is on) and the Finance pages in YTP
> Administration. Details in D-122.

- **Talent and Employer workspaces** (only when the feature switch is on, F10): a wallet (balance,
  what credits are and are not, history labelled purchase, award, use, refund, reversal,
  adjustment), payment history, buying a credit package, and payment status screens (being
  verified, successful, failed, cancelled, expired). A success message appears only after the API
  confirms success.
- **YTP Administration:** finance search, payment detail, credit history, requests to approve,
  reconciliation findings.
- Accessibility as in M2 and M3 (axe, 44 px targets at 390 px). Amounts are shown in the payment's
  currency (for example K50.00, US$3.00).

### M4.7 Security, recovery and completion

> **Implementation (2026-12-07):** M4.7 is built: the M4 security, recovery and concurrency tests,
> payments and credits in the personal data download, and `FINANCE_OPERATIONS.md`. Details in D-123.

- A route-table-driven permission and ownership suite, as in M3.8.
- Tampering tests: changed amounts, currency, package or status in requests; forged, replayed and
  repeated callbacks; another person's payment or wallet.
- Recovery tests: worker stopped between payment success and credit issue; database failure
  mid-transaction; repeated verification; parallel spends and confirmations; reconciliation after
  partial failure.
- Personal data download includes the person's payments and credit history (F13).
- Documentation: a `FINANCE_OPERATIONS.md` guide (roles, two-person control, reconciliation,
  refunds, FakeGateway limits), API notes, configuration notes, known limits, and the M4 report.

## 3. Roles and permissions (proposed)

| Who | How they get it | Can |
|---|---|---|
| Any signed-in, active, verified person (when the switch is on) | Existing account | Buy credit packages; see their own wallet and payments |
| YTP Finance Officer (new role) | Assigned by a super administrator | View all payments and credits; request refunds, adjustments and awards; approve requests made by someone else; run reconciliation |
| Super Administrator | Existing | All of the above; assign the Finance Officer role |
| YTP Administrator, YTP Staff | Existing | No finance access by default (least privilege) |

## 4. Technical outline

- **Modules:** `app/Modules/Payments` (gateway interface, FakeGateway, payments, refunds,
  callbacks) and `app/Modules/Credits` (accounts, journals, packages, prices, reconciliation).
  They talk only through services and references.
- **Data:** about 11 tables (`payments`, `payment_events`, `payment_refunds`, `payment_outbox`,
  `credit_packages`, `credit_package_prices`, `credit_accounts`, `credit_journals`,
  `credit_entries`, `finance_requests`, `reconciliation_findings`), in a new migration series named
  in the M4.1 stage plan. Guards are CHECK constraints and triggers, as in M2 and M3.
- **Money:** `bigint` minor units; currency `char(3)` limited to `ZMW` and `USD`; formatting in one
  shared helper in API and web.
- **Security:** idempotency keys on every write; callbacks verified by signature and timestamp;
  rate limits per route; no card numbers, PINs, passwords or mobile money credentials ever stored
  by YTP.
- **Data protection (Act No. 3 of 2021):** keep only what payments need; financial records are
  kept when an account is deleted, with the person's identity removed after the retention period
  (F13). A legal and accounting review of retention, tax and payment terms is recommended before
  any live gateway.

## 5. Decisions needed before stage plans (recommended option first)

| # | Decision | Recommendation |
|---|---|---|
| F1 | What a credit is | Belongs to one person's account; not cash; cannot be withdrawn, transferred or sold back. Organisation wallets are left until a module needs them (the design allows adding them) |
| F2 | Currency | **ZMW for people in Zambia, USD outside Zambia**, decided by the billing country confirmed at checkout (prefilled, never enforced by location alone). Fixed prices per currency, no automatic conversion. Ask an accountant whether charging Zambian residents only in ZMW is required (we recommend it either way) |
| F3 | Prices and packages | Owner sets them before any live gateway. M4 uses test packages only and shows no prices publicly |
| F4 | Expiry | Credits do not expire in M4. Any expiry needs its own approved policy |
| F5 | Refunds | **Decided by the product owner (2026-12-07):** credits are non-refundable, spent or not, and this is shown before every purchase. Staff refund payment errors only (double charge, credits not deliverable, unauthorised payment), with two-person approval, taking back any credits from that payment. A bank or provider reversal takes back the credits left; the balance never goes negative; any shortfall goes to staff. A lawyer should check the "non-refundable" wording before any live gateway |
| F6 | Credits ledger design | Double-entry, append-only, row-locked balances (as already sketched in ARCHITECTURE §5), rather than a single table with balances before and after |
| F7 | Who administers finance | **Decided by the product owner (2026-12-07):** new YTP Finance Officer role plus Super Administrator, both with full finance access (section 3); two-person control for refunds, adjustments and awards, whatever the rank, so at least two people need finance access before a live gateway |
| F8 | FakeGateway | Local, testing and browser-test environments only; the app refuses to start with it in production; always labelled "Test payment, no real money" |
| F9 | How payments are confirmed | Both: signed callbacks and server-side verify, with an expiry job. Whichever comes first settles the payment once |
| F10 | Are wallet and buying screens shown to users in M4? | Built, but behind a feature switch that is **off** on `ytp` and production until a live gateway and something to spend credits on exist; on in development and browser tests |
| F11 | Tax and receipts | M4 shows a payment confirmation, not a tax invoice. VAT and ZRA invoicing are decided with an accountant before any live gateway |
| F12 | Pending payment expiry | 30 minutes, then one last verification before expiring |
| F13 | Personal data and deletion | Payments and credit history are added to the personal data download. On account deletion, financial records are kept with the person's identity removed; the retention period is set with an accountant |
| F14 | Awards (free credits) | Allowed only through the two-person approval flow, with a recorded reason (for example a programme or campaign) |

## 6. Gate for every stage

The same gate as M2 and M3:
- every earlier suite still passes, along with Pint, lint and typecheck;
- browser tests run on `ytp_e2e` only;
- no migration reaches `ytp` without the staged approval (D-085);
- documentation is updated, a stage report is given, and the product owner accepts before the
  next stage starts.
