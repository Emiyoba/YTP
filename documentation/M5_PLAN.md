# M5 Plan: Subscriptions and Entitlements

**Status:** Accepted with the recommended options S1 to S14 (D-132, 2026-12-08); test values for the Employer Premium price and limits until the product owner sets them. Nothing is built until it is
approved; each stage is then built, tested and committed under the usual rules, and migrations reach
`ytp` only through the D-085 gates (an approval naming the files).
**Owner:** Miotech IT Solutions (D-083).
**Source:** the product owner's M5 brief of 2026-12-08 (roadmap scope: subscription plans and an
entitlements service). The stage breakdown and design below are the proposed implementation of that
brief, not extra roadmap scope.

## 0. Purpose and fixed rules

**Purpose.** Give YTP a controlled way to sell access to defined extra capabilities for a period of
time, and one central service that every module asks "may this person or organisation use this, and
how much?". The **entitlements service is the foundation of M5**: M6 to M9 will rely on it, so
subscription checks, partner exceptions and usage limits are never rebuilt module by module.

| Concept | What it is | Source of truth |
|---|---|---|
| Plan | what is included and at what price (versioned) | M5 `subscription_plans`, `subscription_plan_versions` |
| Subscription | who subscribed, to which plan version, for which period | M5 `subscriptions` |
| Payment | the money movement | **M4 `payments`** (never duplicated) |
| Entitlement | whether an account may use a feature, and how much | M5 entitlements service |
| Credits | a separate balance for metered actions | **M4 credits ledger** (a subscription never creates, spends or converts credits unless a separately approved rule says so) |

| Fixed rule | Source |
|---|---|
| Core participation stays free: a young person's profile, documents, CVs, applying for opportunities, job alerts and notifications are never behind a plan | Product owner brief; YTP founding principles |
| Payments only through M4 (gateway interface, payments ledger, outbox, fulfilment, reconciliation); FakeGateway in development and tests; a real provider needs its own approval | D-013, D-115 |
| Money in integer minor units; times stored in UTC, shown in Lusaka time | D-115 |
| A subscription is activated only by a verified backend payment result, never by a browser redirect or message | M4.2 |
| Access is enforced in the API (and the database where possible), never only by hiding buttons | M1 |
| Every staff action is attributable and audited; no manual database edits | M1, M4.5 |
| Two-person control for money-affecting staff actions (prices, corrections that change paid periods) | M4.5, M4.8 |
| Partner benefits are time-limited, recorded entitlement grants with a reason and an approver, never hidden or unlimited free subscriptions; IAZ gets nothing automatically | Product owner brief; D-083 |

**Not in M5:** a payment gateway or a second ledger; real payment providers; automatic card or
mobile-money charging (see S5); M6 marketplace, M7 mentorship, M8 learning, M9 AI metering; a mobile
app; accounting or tax invoices; coupons, referrals or promotion engines.

## 1. Readiness inspection (M5.1, done 2026-12-08, read-only)

- **M4 payments** have one purpose today (`credit_purchase`). Delivery after success goes through a
  `PaymentFulfiller` per purpose (`payments.fulfillers`): `fulfil()` and `takeBack()`, both safe to
  repeat, run from the outbox and the `ytp:payments-fulfil` sweep. M5 adds a purpose
  `subscription` with its own fulfiller: **no change to the payments module itself**.
- A payment belongs to the paying person (`payments.user_id`). An organisation's subscription is
  paid by one of its owners; the subscription names the organisation, the payment names the payer.
- **The gateway interface has no saved payment methods or recurring charges** (FakeGateway, and
  mobile money in Zambia generally needs the payer to approve each payment). Automatic renewal
  charging is therefore not possible without a real provider that supports it (S5).
- M4 refunds call the fulfiller's `takeBack()`; M5 uses it to end or shorten the paid period.
- Reconciliation (`ytp:finance-reconcile`) compares payments and what they delivered; M5 adds a
  subscription check (every successful subscription payment has exactly one billing period).
- **M3 is complete:** organisations, owners and recruiters, verification and suspension exist, so
  employer (organisation) subscriptions are possible from the start.
- **What a plan could sell today is limited.** Existing limits that could become plan limits:
  employer invitations to apply (20 per organisation per 24 hours), talent profile openings, open
  postings (50 per organisation), saved searches with alerts (5 per young person). There are no
  premium features for young people yet; most will come with M6 to M9.
- Roles: `finance_officer` and `super_admin` handle money (`finance.approve`, `credits.prices.manage`);
  there is no plan-management permission yet.
- Notifications (M3.8) and the scheduler are available for renewal and expiry notices.

## 2. Stages

Each stage is planned in detail, built, tested and committed; one report at the end of M5 unless
the product owner asks otherwise.

### M5.1 Readiness and decisions (this document)
Inspection above; the decisions register (section 6) answered by the product owner. No migrations.

### M5.2 Plans and versions
- `subscription_plans`: stable identity (code, name, subscriber type: person or organisation, status
  draft / published / retired, public or private).
- `subscription_plan_versions`: price (minor units), currency (ZMW; USD where M4 allows), billing
  interval (monthly; annual only if S4 is approved later), included entitlements and limits,
  effective from and retired at, version number. **A published version never changes**; a new price
  or benefit is a new version. Existing subscribers keep their version until their paid period ends
  (S8).
- Staff create draft plans; **publishing a version or changing a price needs a second person**
  (as M4.8). Two published public plans at most at first (S2).

### M5.3 Subscription lifecycle and data model
States and moves (the database refuses any other):

```
            payment verified                period ends, not paid
 pending ───────────────────► active ───────────────────────────► expired
    │                          │  ▲ │                                ▲
    │ payment failed/expired   │  │ │ cancel (keeps access to end)   │
    ▼                          │  │ ▼                                │
 abandoned                     │  │ cancelled ──── period ends ──────┘
                               │  │
              renewal not paid │  │ renewal paid
              by period end    ▼  │
                             past_due (grace, S6) ── grace ends ──► expired
 active / past_due ── staff, with a reason ──► suspended ── lifted ──► previous state
```

- `pending`: checkout created, payment not yet verified (expires with the M4 payment).
- `active`: paid and entitled from `current_period_start` to `current_period_end`.
- `cancelled`: the person cancelled; **access continues to the end of the paid period** (S7), then
  `expired`. Cancelling again or undoing the cancellation before the end is allowed.
- `past_due`: the period ended without payment for the next one, inside the grace period (S6;
  default 0 days, so it goes straight to `expired`).
- `expired`: no access; history is kept. Subscribing again creates a new subscription.
- `suspended`: access stopped by authorised staff with a reason the subscriber sees (for example a
  suspended organisation); lifting it restores the previous state. Paid time is not extended
  automatically (a correction can extend it, M5.8).
- One live subscription (`pending`, `active`, `cancelled`, `past_due`, `suspended`) per subscriber
  and plan (partial unique index). Ending a subscription never deletes anything the person created.
- Tables: `subscriptions`, `subscription_billing_periods` (one row per paid period: start, end, the
  M4 payment id, unique per payment), `subscription_events` (append-only history: who, what, why).

### M5.4 Subscription service and M4 integration
- **Checkout:** the subscriber chooses a published plan; YTP creates a `pending` subscription and an
  M4 payment with purpose `subscription` and an idempotency key; the price, currency and plan version
  are fixed on the server (the browser sends only the plan id).
- **Activation:** the `SubscriptionFulfiller` runs on the verified M4 success (outbox or sweep), in
  one transaction: lock the subscription, check amount, currency and version against the payment,
  add the billing period, set `active`. Unique constraints make repeated callbacks, retries and
  parallel sweeps harmless.
- **Renewal (S5):** "pay for the next period" from 7 days before the end: the same checkout, and the
  new period starts where the current one ends (never overlaps, never doubles).
- **Late success:** a payment verified after its subscription was abandoned or replaced is flagged for
  finance (refund or manual application through M5.8), never applied twice.
- **Refund:** `takeBack()` ends the refunded period (or shortens it) and records an event.
- Reconciliation gains a check: every successful subscription payment has exactly one billing period,
  and every billing period has a successful payment or an approved staff grant.

### M5.5 Entitlements service (the foundation)
- `entitlement_definitions`: the catalogue of features: code, name, kind (`boolean`, `limit` per
  period, `quantity` at a time), who it applies to (person or organisation), the **free default**
  (what everyone gets without a plan), and the period for limits (day, month).
- `plan_entitlements`: what each plan version adds (enabled, or a higher limit).
- `entitlement_grants`: what an account actually holds and why: source (`subscription`,
  `sponsored`, `complimentary`, `staff_correction`), the subscription or partner agreement, granted
  by, reason, starts at, ends at, limits, revoked at and by whom. Grants are never edited: a change is
  a revocation plus a new grant.
- `entitlement_usage`: counts per account, feature and period, written in the same transaction as the
  action it counts, under a row lock so parallel requests cannot pass the limit.
- **The decision rule:** an account's value for a feature is the best of the free default and every
  grant that is current (started, not ended, not revoked, and whose subscription is `active`,
  `cancelled` within its paid period, or `past_due` within grace). Organisation grants apply only to
  that organisation and only for actions taken on its behalf by its members; a person's grants never
  reach an organisation and the reverse.
- **Interface** (names indicative): `can($account, 'feature')`, `limit(...)`, `remaining(...)`,
  `explain(...)` (which grant decides and until when), and `consume($account, 'feature', $n)` that
  checks and counts atomically or refuses.
- **No stale access:** decisions are read from the database in the request (no cross-request cache in
  M5); if caching is added later it is keyed on a version bumped by every grant, revocation and
  subscription change.
- A module never checks plans or subscriptions directly; the M3 security suite pattern gains a test
  that fails if one does.

### M5.6 Renewal, cancellation and expiry
- Scheduled `ytp:subscriptions-sweep` (every 15 minutes): moves ended periods to `past_due` or
  `expired`, ends grace, expires abandoned checkouts. Idempotent: running twice changes nothing more.
- Notices (M3.8 notifications, by email and in the list): payment confirmed; renewal open (7 days
  before the end); 1 day before the end; ended; past due; cancelled; suspended or restored.
- Cancellation by the subscriber at any time, without support; the screen says exactly when access
  ends.

### M5.7 Screens for subscribers
- **Plans** page (public): what each published plan includes, its price per month, what stays free.
- **My subscription** (Talent workspace, and in the Employer workspace for organisation owners):
  status, current period, next step (pay for next period, cancel, undo cancel), payment history from
  M4, what the plan unlocks and how much of each limit is used.
- Clear pending and failed payment messages (reusing the M4 payment screens). The browser shows
  status only and can never grant itself anything.

### M5.8 Administration
- Permissions (proposed): `subscriptions.view` (finance officer, YTP administrator),
  `subscriptions.plans.manage` (finance officer), `subscriptions.grants.manage` (finance officer),
  approvals with `finance.approve` by a **different** person.
- Plans: create and edit drafts; publish a version and change a price (two people); retire.
- Subscriptions: search, open one with its periods, payments and events; suspend or lift with a
  reason; a correction (extend or shorten a period) is two-person and audited.
- **Partner and complimentary grants** (S9): recipient (organisation or named people, or a group up
  to a set number), the feature or plan benefits, start and end (required, at most 12 months), the
  reason, the partner agreement reference, whether sponsored, complimentary or discounted, and the
  approver (a second person). Listed separately from purchased subscriptions.

### M5.9 Security, tests and completion
- API tests for every rule above; database guard tests; a route-table permission and ownership suite
  (as M3.8 and M4.7) covering another person's or organisation's subscription and grants.
- Payment tests with FakeGateway: success, failure, pending, expiry, repeated and late callbacks,
  wrong amount or currency, parallel activation, refund.
- Entitlement tests: free defaults, plan grants, partner grants, expiry, cancellation within the paid
  period, suspension, revocation and restoration, organisation boundaries, parallel `consume` at the
  limit.
- Web unit tests, a browser test of the whole journey (choose a plan, pay with FakeGateway, see the
  benefit, cancel, expire), axe and 44 px checks at 390 px, the full regression.
- Documentation: `SUBSCRIPTIONS_OPERATIONS.md` (plans, grants, corrections, renewals, support
  questions), architecture, roadmap, decisions, and the M5 report.

## 3. Proposed database tables

| Table | Purpose | Key rules |
|---|---|---|
| `subscription_plans` | stable plan identity | code unique; subscriber type person or organisation |
| `subscription_plan_versions` | price, interval, benefits | never changed once published; one current version per plan |
| `subscriptions` | subscriber, plan version, state, current period | subscriber is exactly one of person or organisation; one live per subscriber and plan; state moves guarded |
| `subscription_billing_periods` | each paid or granted period | unique per M4 payment; periods of one subscription never overlap |
| `subscription_events` | history | append-only |
| `subscription_price_requests` | two-person price and publish requests | as M4.8 |
| `entitlement_definitions` | feature catalogue and free defaults | code unique; changing a free default is two-person |
| `plan_entitlements` | benefits per plan version | frozen with the version |
| `entitlement_grants` | what an account holds and why | never edited; revocation is a separate record; partner grants need an end date and an approver |
| `entitlement_usage` | counts per account, feature and period | unique per account, feature and period; never above the limit (checked under lock) |

M4's `payments` gains no columns; the subscription purpose and its details (plan version, period)
live in `payments.details`, and M5 tables point to the payment id.

## 4. API outline

| Method and path | Who | What |
|---|---|---|
| `GET /subscription-plans` | anyone | published public plans with prices and benefits |
| `GET /me/subscriptions` | signed in | the person's subscriptions and entitlements summary |
| `POST /me/subscriptions` | signed in | checkout for a person plan → M4 payment |
| `POST /me/subscriptions/{id}/renew`, `/cancel`, `/resume` | the subscriber | pay for next period, cancel, undo cancel |
| `GET/POST /employer/organisations/{org}/subscriptions[...]` | organisation owners | the same for organisation plans |
| `GET /me/entitlements` and `/employer/organisations/{org}/entitlements` | the account | values, sources and usage (read only) |
| `/admin/subscriptions/...` | staff with the M5 permissions | plans, versions, requests, subscriptions, events, suspensions, corrections, grants |

## 5. Acceptance checklist (end of M5)

- [ ] Plans and versions; a published version cannot change; prices and publishing need two people.
- [ ] Checkout through M4 with FakeGateway; activation only after a verified success; no duplicates.
- [ ] Renewal by paying for the next period; no overlapping or doubled periods.
- [ ] Cancellation keeps access to the end of the paid period; expiry removes access, keeps history.
- [ ] Refunds end or shorten the period; reconciliation checks subscriptions.
- [ ] One entitlements service used by modules; free defaults, plan, partner and complimentary grants;
      organisation boundaries; atomic limits under concurrency; no stale access.
- [ ] At least one real feature reads the entitlements service end to end (S3 pilot).
- [ ] Partner grants are time-limited, reasoned, approved by a second person and listed separately.
- [ ] Notices for confirmation, renewal, ending, cancellation and suspension.
- [ ] Subscriber and staff screens pass axe and 44 px checks at 390 px.
- [ ] API, web, browser and full regression suites pass; `ytp` fingerprint unchanged by test runs.
- [ ] Operations guide, architecture, roadmap, decisions and the M5 report.

## 6. Decisions register (recommended option first; the product owner approves or changes each)

| # | Decision | Recommended | Alternatives |
|---|---|---|---|
| S1 | Who can subscribe in M5 | Build for both persons and organisations; **publish the employer (organisation) plan first**, because M3 employer features exist; the individual plan is defined but kept unpublished until there are real premium features for young people (M6 to M9) | Publish both now; individuals only |
| S2 | Plans at first | Free (everyone, not a purchasable plan) plus **one** paid plan, Employer Premium; at most two paid public plans in M5 | Three or more plans |
| S3 | What Employer Premium unlocks (pilot entitlements) | More invitations to apply (for example 100 instead of 20 a day) and more talent profile openings; the 50 open postings limit stays the same for everyone. Exact numbers set by the product owner | Other employer features; no pilot (infrastructure only) |
| S4 | Billing interval | Monthly only; annual later, showing the total and the saving; never switched silently | Monthly and annual now |
| S5 | Renewal | **Pay for the next period** with reminders (7 days and 1 day before); no automatic charging in M5, because M4's gateway has no saved payment methods and mobile money needs the payer's approval each time. Automatic renewal comes with an approved real provider and explicit consent | Build automatic renewal now (not possible with the current gateway) |
| S6 | Grace after the period ends | 0 days at first (configurable up to 7) | 3 or 7 days from the start |
| S7 | Cancellation | Any time, without support; access continues to the end of the paid period; can be undone before then | Immediate loss of access |
| S8 | Price changes | New version; current subscribers keep their price until their paid period ends, are told 30 days before a new price applies to their next period | Change at once for everyone |
| S9 | Partner and complimentary access | Time-limited entitlement grants (at most 12 months each), with recipient, reason, agreement reference, type (sponsored, complimentary, discounted) and a second person's approval; **IAZ receives nothing automatically** | Free subscriptions; unlimited partner access |
| S10 | Free trial | None in M5 | 14-day trial |
| S11 | Refunds | M4 refund rules apply; the written subscription refund policy is a launch item before real payments | Define the policy now |
| S12 | Subscriptions and credits | Separate: no plan includes credits in M5; a monthly credit allowance can be a later approved rule, issued through the M4 ledger with a source and expiry | Include credits in plans now |
| S13 | Prices | Set by the product owner; development uses clearly marked test prices only (as M4.6) | Developers propose prices |
| S14 | Suspended organisations | Their subscription is suspended with the organisation and restored when the suspension is lifted; no automatic extension (a correction can extend it) | Keep running while suspended |

## 7. Migrations (indicative names, numbered at build time)

`5xxxxx_subscription_plans`, `5xxxxx_subscriptions`, `5xxxxx_entitlements`,
`5xxxxx_subscription_permissions` (RBAC sync). Each reaches `ytp_test` and `ytp_e2e` with the test
runs and `ytp` only after the D-085 gates.

## 8. Gate for every stage

Planned → approved → built with tests → API, web and browser suites green → committed without
trailers → reported. Anything that changes `ytp` waits for an approval naming the files.
