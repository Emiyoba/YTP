# M6 Plan: Skills Marketplace

**Version:** v1.2 (2026-12-09). v1.0 (2026-12-09) revised with the independent review corrections A to L
(v1.1); v1.2 adds the six remaining issues from the second review as a register (§11), each tied to the
stage plan that must settle it, and links them from the sections they affect. Nothing else changed from
v1.1. What changed and where is in `M6_REVIEW_RESPONSE.md`.
**Status:** Proposed; **deferred** by the product owner pending stakeholder engagement (D-144, 2026-12-09). Nothing is built until it is approved. Each stage
is then planned in detail, accepted, built, tested and committed under the usual rules. Migrations reach
`ytp` only through the D-085 gates (inspection, backup approval, an approval naming the files).
**Owner:** Miotech IT Solutions (D-083).
**Roadmap scope (unchanged):** M6 — Skills Marketplace: listings, orders, completion and configurable
commission (default 10%). M6.1 to M6.11 below are implementation stages of that milestone, not new
roadmap milestones.
**Source:** the product owner's M6 brief of 2026-12-09 (protected payments, earnings and withdrawals,
fair acceptance, disputes, anti-exploitation, and providers who are not job seekers), fitted to what YTP
already has, and the independent review of v1.0.

**How to read the status labels in this plan:**

| Label | Meaning |
|---|---|
| **[Accepted rule]** | An existing YTP decision; this plan keeps it and does not reopen it |
| **[Recommended]** | Proposed in this plan; awaiting the product owner's approval; not a decision |
| **[Open]** | No recommendation yet; must be decided before the stage that needs it is accepted |
| **[Legal/partner]** | Needs written confirmation from a Zambian payments lawyer or the payment partner |

## 0. Purpose and fixed rules

**Purpose.** A managed marketplace: customers pay through YTP when they order, work starts only once an
order (or milestone) is funded, delivery and acceptance are recorded, a customer cannot hold back payment
by going silent, a provider cannot take payment by declaring a job done, disputes are decided on
evidence, and providers see their earnings and withdraw what has cleared. It is not a directory where
people swap phone numbers.

**[Accepted rule] Rules already accepted. This plan keeps them and does not reopen them:**

| Rule | Source |
|---|---|
| Money as integer minor units with an explicit currency; no floats | D-012 |
| Payments, credits and entitlements are separate; ledgers linked only by reference | D-012, M4 plan §0, ARCHITECTURE §4.4 |
| Financial operations in database transactions, idempotent | D-012 |
| A payment succeeds only after server-side verification, never because the browser says so; the confirmed amount and currency must match | D-012, F9, ARCHITECTURE |
| No live payment integration until separately approved; development uses the FakeGateway | D-013, F8 |
| Real providers are built only from official documentation and sandbox credentials | PROJECT_CONTEXT |
| Every provider sits behind an adapter; no provider code in business logic | ARCHITECTURE §5 |
| Credits are not cash, cannot be withdrawn, transferred or sold back, and are non-refundable | F1, F5 |
| Credits ledger: append-only double-entry journals whose entries add up to zero; a person's balance never goes below zero; a reversal takes back only what the balance allows and reports the shortfall to staff | F6, D-119 |
| Two-person control for refunds, awards and adjustments, whatever the rank; the decider is never the requester; a provider reversal is recorded by one person because it records what the bank or provider did | F7, D-121 |
| Finance permissions held only by the YTP Finance Officer and Super Administrator | D-121 |
| Commission rate in versioned platform settings (default 10%), snapshotted on each order, posted when an order completes | ARCHITECTURE |
| Paid screens stay behind a switch that is off on `ytp` and production until a live gateway exists | F10 |
| No tax invoices until VAT and ZRA invoicing are settled with an accountant | F11 |
| Financial records go in the data download; on deletion they are kept without the person's identity | F13 |
| Append-only audit log | D-027 |
| No NRC, date of birth or gender stored without an approved requirement and privacy case | D-035 |
| Age range and minor-consent policy are open | D-035, founding principles §8 |
| Essential youth services stay free | PROJECT_CONTEXT |
| No new infrastructure (Next.js, Laravel, PostgreSQL, Redis, MinIO, ClamAV) | D-090 |
| Limits go through the entitlements service; no module reads grants directly | D-139 |

**Real money is a separate gate.** M6 can be built and tested end to end on the FakeGateway and a fake
payout, as M4 was. Taking real customer money and paying providers needs the real-money launch gate in §4
to be passed. Nothing in this plan assumes YTP or Miotech may hold customer money or operate an escrow
service. The marketplace's paid screens stay behind the F10 switch until §4 is passed.

## 1. Readiness inspection (done 2026-12-09, read-only)

What M6 builds on:
- **Accounts:** registration offers two self-registrable account types, **Youth** (talent workspace) and
  **Client** (client workspace, a placeholder page today). A Client has no talent profile. A person can
  hold both. Roles grant workspaces; one account has one identity and one sign-in.
- **Re-authentication:** changing email or password needs the current password. There is **no two-factor
  sign-in** today.
- **Organisations (M3):** members with one of two organisation roles, **owner** and **recruiter**;
  invitations, verification, suspension; account deletion hands ownership on. Types `company`, `ngo`,
  `government`, `education`, `informal`. Joining an organisation needs the Employer role today (M3
  Stage 1).
- **Payments (M4):** `payments` record a `purpose`, `amount`, `currency`, `provider`, provider reference,
  status and idempotency key. The `PaymentGateway` interface has `initiate`, `verify`, `refund` and
  `parseWebhook`. A fulfiller per purpose acts once a payment is confirmed (an outbox, retried by a
  sweep). Refunds are recorded in `payment_refunds`. **There is no payout operation.**
- **Credits ledger (M4):** journals of signed entries that add up to zero, between a person's account and
  platform accounts (`credits_sold`, `credits_awarded`, `credits_used`, `adjustments`); balances set by the
  database under row locks; never below zero.
- **Finance (M4, M4.8, M5a):** requests by one person and decisions by another with `finance.approve`;
  "Requests to approve"; reconciliation runs with findings that are never changed, closed once with a note.
- **Entitlements (M5a):** limits per account or organisation with grants.
- **Documents (M2):** private files in MinIO, checked by ClamAV, served by short-lived signed URLs.
- **Moderation (M2, M3.6):** reports, moderation actions and appeals for postings; content restrictions.
- **Notifications (M3.8, M3.10):** in YTP and by email, with preferences and a scheduler. Emails are
  queued; a send that keeps failing ends in `failed_jobs`. **Whether an email was delivered, bounced or
  opened is not tracked.**
- **Not present:** messaging between users; any payout; a holiday calendar for business days; any record
  of age or identity documents (D-035); any marketplace-specific organisation permission.

## 2. Stages (each planned in detail, accepted, built, tested and committed)

| Stage | What | Needs real money? |
|---|---|---|
| M6.1 | **Readiness and legal/payment design** (§4): funds-flow and responsibility model, written legal review, written partner confirmation, funds-flow diagram, responsibility matrix, real-money launch gate; marketplace terms, dispute rules, the cancellation and refund matrix (§3.5) and the chargeback and loss policy (§3.7) as policy documents; the minors decision (G7); tax and deductions with an accountant (F11). Owner-led; the code side is §1 | Decides it |
| M6.2 | **Marketplace capability and provider profiles** (§3.1, §3.2): marketplace capability on the existing account; individual provider profile; business provider profile through an M3 organisation, with marketplace organisation permissions; separate from the talent profile and never making it discoverable; privacy controls; restrictions; explicit currency on every record (§3.13) | No |
| M6.3 | **Service listings and discovery** (§3.11): category, description, fixed-price packages or "ask for a quote", delivery time, deliverables, included revisions, portfolio (Documents), location or remote, availability, cancellation terms; prohibited and restricted services; risk-based moderation; search | No |
| M6.4 | **Quotes, orders and agreements** (§3.3, §3.4): buying a package or accepting a quote creates an order agreement that is never edited; deliverables listed one by one (they become the delivery checklist); milestones for larger orders; versioned change orders both parties accept (with extra funding); order messages | No |
| M6.5 | **Funded orders** (§3.3): payment purpose `marketplace_order`; the fulfiller marks the order or milestone funded only after a verified payment; duplicates and late confirmations settle once; work cannot start until funded; funding journals in the earnings ledger (§3.8); reconciliation | FakeGateway in development |
| M6.6 | **Delivery, review and revisions** (§3.3): delivery checklist against the agreed deliverables with evidence for each item; submission time recorded; notifications with tracked outcome; problems with inaccessible, broken, missing or unrelated items; reports of material non-delivery; release only under the documented conditions | No |
| M6.7 | **Disputes, refunds, cancellations and chargebacks** (§3.5, §3.6, §3.7): Resolution Centre; money outcomes approved by a second person; refunds through the gateway, including failed refunds; the cancellation matrix and the chargeback and loss policy as approved | Refunds through the gateway |
| M6.8 | **Earnings, withdrawals and reconciliation** (§3.8, §3.9): earnings ledger with defined accounts and journals; balances derived from it; clearance; payout destinations and payout security; withdrawals; `PayoutGateway` with a fake payout; reconciliation against partner records; earnings statements | Payouts are fake until §4 is passed |
| M6.9 | **Commission and administration** (§3.10): commission settings (default 10%) changed by two-person request, as prices are (M4.8); the rate fixed on each order; commission only on what the provider is paid; staff reports | No |
| M6.10 | **Trust and exploitation prevention** (§3.11, §3.12): two-sided reviews, reports, new-provider limits through entitlements, monitoring of cancellations, revisions and very low prices, anti-circumvention, sanctions, appeals and reinstatement | No |
| M6.11 | **Full integration and acceptance** (§7): the test scenarios, browser tests, axe and 44 px at 390 px, the full regression | No |

**Ordering conditions.**
- The cancellation and refund matrix (§3.5) must be decided by the product owner before **M6.5, M6.6 and
  M6.7** are accepted.
- The chargeback and loss policy (§3.7) must be decided before **M6.7 and M6.8** are accepted.
- The six remaining issues in §11 must each be settled in the stage plan named there before that stage's
  detailed plan is approved (R1 to R5) or before the real-money gate is passed (R6).
- The ledger accounts and journals (§3.8) must be approved in the M6.5 detailed plan, before any funding
  code is accepted.
- M6.2 to M6.11 can be built and accepted on the FakeGateway while M6.1 runs. Real money starts only after
  the §4 gate.

## 3. Design

### 3.1 Accounts and capabilities (G4 revised)

**One YTP identity, independent capabilities.** One account, one sign-in. On that account a person may
have any of:

| Capability | What it is | Depends on |
|---|---|---|
| Talent Registry profile | Career profile, opportunities, internships (M2, M3) | Youth account type (unchanged) |
| Marketplace customer | Order services and pay for them | Any signed-in account |
| Individual provider profile | Offer services in their own name | Any signed-in account that completes provider onboarding |
| Business provider profile | Offer services as an organisation | An M3 organisation with "offers services" (§3.2) |

- **No job-seeker status needed.** A person can be a provider without a talent profile, an education
  history, an employment status, an internship application or YTP organisation verification. An employed accountant can
  sell bookkeeping without appearing as a job seeker.
- **Independent visibility.** Neither profile changes the other's visibility. A public marketplace profile
  never makes a talent profile discoverable, and marketplace customers never see talent profile data.
- **[Recommended] Marketplace capability, not a new account type.** A marketplace profile (and a
  marketplace workspace shown when the account has one) on the existing account, created from Settings or
  from the marketplace's "Offer a service" page. This avoids a second identity and needs no change to
  sign-up. v1.0 proposed a new self-registrable "Service Provider" account type; it is **not** recommended
  any more. The one technical reason to consider it is that workspaces come from roles today. The
  marketplace workspace can instead be shown when the account holds a marketplace profile; whether that
  needs a role underneath is a technical question for the M6.2 detailed plan (`M6_REVIEW_RESPONSE.md`
  §5). Either way, **existing registration and role behaviour is not changed without a separate approved
  design.**
- **Provider onboarding:** a display name, what they offer, location or remote, acceptance of the provider
  terms, and the age confirmation G7 requires. Payout setup is separate and only needed to withdraw.
- **Who may be paid out:** payout identity checks are done by the payment partner. YTP stores the result,
  the partner's reference and the payout destination's masked details, not NRC numbers or dates of birth
  (D-035 kept; G6).

### 3.2 Business providers and organisation permissions (G5)

**[Recommended]** Reuse M3 organisations; no second organisation system. An organisation turns on
"offers services", which gives it a business provider profile. Today an organisation has only two member
roles (owner, recruiter), and neither should imply marketplace or financial powers. So M6 adds
**marketplace permissions per member**, granted by an owner, separate from the recruitment roles:

| Permission (per organisation) | Allows | Default |
|---|---|---|
| Manage listings | Create, edit, pause listings | Owners |
| Manage quotes and orders | Send quotes, accept orders, agree change orders, order messages | Owners |
| Submit deliveries | Submit deliveries and respond to revisions and disputes | Owners |
| View finances | See the organisation's earnings, statements and payouts | Owners |
| Request withdrawals | Ask for a withdrawal of available earnings | None until granted |
| Approve withdrawals | Approve a withdrawal another member requested (never their own) | None until granted |
| Manage payout destinations | Add or change where payouts go (with §3.9 security) | Owners only, never delegable |

- **Ordinary membership grants no financial access.** A recruiter, or a member with only delivery or
  listing permissions, cannot see finances, request withdrawals or change destinations.
- **[Recommended]** An organisation with two or more members holding financial permissions requires a
  second member to approve each withdrawal; a single-owner organisation withdraws alone, with the §3.9
  protections.
- **Joining for marketplace work:** the proposal is that it does not need the Employer role, reusing the M3
  invitation flow. **This conflicts with accepted M3 behaviour** (M3 Stage 1 requires the Employer role to
  join) and is **not assumed**: it needs an explicit decision before the M6.2 detailed plan is approved
  (§11, R5).
- **Ownership changes:** a new owner can change payout destinations only after the §3.9 cooling-off
  period; pending withdrawals are held for review when ownership changes.
- **Member removal:** removing a member ends their permissions at once; deliveries and messages they made
  stay on the order record under their name.
- **Internal disputes** (owners disagreeing about money or destinations): staff can freeze the
  organisation's withdrawals until the owners resolve it; YTP does not decide who inside an organisation is
  entitled to its money. **[Open]** what evidence staff ask for before lifting a freeze.
- **Payout beneficiary:** the payout destination must be verified by the partner as belonging to the
  organisation (or, for an `informal` organisation, to a named owner; **[Legal/partner]** whether that is
  allowed).
- **Verification:** M3 organisation verification is **not** required to offer services; whether
  unverified organisations face lower limits is part of G14.

### 3.3 Orders, funding, delivery and release

**Order states:** `awaiting_funding` → `funded` → `delivered` → (`revision_requested` → `delivered`)… →
`accepted` or `auto_released` → `completed`; or `disputed` → `resolved`; or `cancelled`. Each milestone has
its own states; the order completes when every milestone is settled. **Payment status, order status and
dispute status are separate fields**, never one combined status.

**Proposed settings ([Recommended], from the owner's brief, not taken from another platform):**

| Event | Proposed rule |
|---|---|
| Funding | 100% of a small fixed-price order before work starts |
| Larger orders | Agreed milestones, each funded before that milestone starts |
| Customer review | 5 business days after a delivery is notified (see below) |
| Revision request | Must name the checklist item that does not meet the agreed scope |
| Included revisions | Set on the listing or quote; default 1 (choice of 1 or 2) |
| Extension | One extension of up to 3 business days, asked for before the deadline |
| Reminders | Day 1, day 3 and the last day of the review window |
| Dispute | The disputed milestone is held until decided; other milestones are unaffected |
| Clearance | 5 business days after release, before earnings can be withdrawn |

**Business days** are Monday to Friday, excluding a public-holiday list that staff keep (new, small).

**Valid delivery (strengthened).** A file or link and a note alone are **not** a valid delivery.
- **Checklist.** The order agreement lists the deliverables one by one. A delivery is a checklist: the
  provider marks each agreed item delivered and attaches evidence for **each** item (a file checked by
  ClamAV, a link, or for in-person work a description and photos). An item can be marked "not delivered
  in this submission" with a reason; a delivery with any item not delivered is a partial delivery and does
  not start release for the milestone.
- **Recorded.** The submission time, the checklist, every file's checksum and every link as submitted are
  recorded and never changed. Files stay in private storage for the order's retention period.
- **Accessible.** Files must pass ClamAV before the delivery counts as submitted. Links are checked once
  when submitted (reachable, not an error page); a link that fails the check is flagged to the provider
  before submission, and can be submitted only with an explanation (for example a login-protected
  system). **The rules for such links are not settled:** inaccessible or unrelated work must not be able to
  qualify for automatic release through this exception (§11, R3).
- **Customer problems.** For any item, the customer can report "can't open", "broken link", "missing" or
  "not what was agreed". Such a report on an item pauses the review clock for that milestone and asks the
  provider to fix it; it is not a revision and does not use up an included revision. If the provider does
  not fix it, the customer can open a dispute.
- **Material non-delivery.** The customer can report that the delivery does not match the agreement at all
  (empty, placeholder, unrelated). This is a dispute: it **stops release** until decided.
- **Payment-protection report.** A credible report of fraud, impersonation or a compromised account (from
  the customer, the provider or staff) places a risk hold that also stops release.

**Notification before the clock starts.** The review window starts only when the customer has been told:
1. The delivery is shown in YTP at once and an email is queued.
2. The window starts when the email has been **sent without error** (the mail service accepted it) or when
   the customer **opens the delivery** in YTP, whichever comes first.
3. If the email cannot be sent (the job fails), the clock does **not** start. The system retries, shows a
   banner on the customer's next sign-in, and alerts staff after 2 business days. Staff can contact the
   customer by other recorded means and start the clock manually with a note (audited).
4. Every reminder's outcome (sent or failed) is recorded on the order. If the final reminder fails, the
   deadline moves by 1 business day and staff are alerted.
5. **[Open]** Whether YTP needs delivery or bounce tracking from a real mail provider before launch
   (today only "sent" or "failed" is known; §1).
6. **Not settled:** "sent without error" does not show that the customer received the email, and a later
   bounce could undermine the protection that automatic release depends on. Steps 2 to 5 are the v1.1
   proposal, to be replaced or confirmed in the M6.6 detailed plan (§11, R2).

**Release.** A milestone is released when the customer accepts it, or when the review window ends with:
a complete checklist, the clock started under the rules above, no open item report, no dispute and no risk
hold. Customer silence therefore cannot block payment indefinitely, and the provider cannot release
payment alone. Release and a dispute or report arriving at the same moment are serialised on the milestone
row: whichever is recorded first wins, and a dispute recorded first stops the release.

**Scope.** A revision must point to an agreed checklist item. New requirements are a change order that both
parties accept, with extra funding before the extra work. A revision request that adds new requirements
can be marked by the provider as "outside scope", which offers the customer a change order instead.

### 3.4 Order messages

A limited, order-specific conversation, not general direct messaging.
- **Who can read:** only the order's customer, the provider (or the business provider's members with
  "manage quotes and orders" or "submit deliveries"), and dispute staff while a dispute or report on that
  order is open, each staff view audited. Nobody else, including other organisation members.
- **When:** from the first quote request or order until the order is completed or cancelled, then read
  only.
- **History:** every message has a server timestamp and an order sequence number. Messages cannot be
  edited; a sender can withdraw a message within 5 minutes, which leaves "message withdrawn" in the history
  for both parties and keeps the text for dispute staff. Contractual and financial events (agreement,
  change orders, funding, deliveries, revisions, release, disputes, refunds) appear as system entries that
  nobody can edit or withdraw.
- **Attachments:** through Documents: private, ClamAV-checked, short-lived signed URLs; the same limits as
  other uploads.
- **Off-platform contact:** a warning when a phone number, email or payment details are typed in an active
  order (G12), and a report button on each message.
- **Moderation:** reported messages go to the moderation queue; staff can hide a message from the other
  party (kept for disputes) and restrict the sender.
- **Retention, deletion and export:** **[Open]** the retention period (with the order's financial records,
  F13, set with an accountant and legal advice). A person's own messages are included in their data
  download. On account deletion, messages stay on the other party's order record with the deleted person's
  name removed (as financial records, F13).

### 3.5 Cancellation and refund decision matrix

These rules are **not decided**. Each must be decided by the product owner (and, where marked, with legal
advice) before **M6.5, M6.6 and M6.7** are accepted. No refund percentages are proposed here.

| # | Scenario | Policy questions to decide | Status |
|---|---|---|---|
| 1 | Customer cancels before work starts | Full refund? Within what time after funding? Who bears payment-provider fees on the refund? | [Open]; fees [Legal/partner] |
| 2 | Provider cancels before work starts | Full refund automatically? Any consequence for the provider (count towards monitoring, limits)? | [Open] |
| 3 | Customer cancels after work starts | Does the provider receive anything for work done? Who assesses how much (agreement, both parties, staff)? Does it differ for milestones already delivered? | [Open]; consumer law [Legal/partner] |
| 4 | Provider abandons the order (no response) | After how long without a response is it abandoned? Full refund of unreleased funds? Sanctions? | [Open] |
| 5 | Provider misses the deadline | Can the customer cancel at once, or after a grace period? Refund of the undelivered milestone only? Can the parties agree a new date instead? | [Open] |
| 6 | Customer changes requirements | Handled as a change order; if the provider declines, may either side cancel, and what is paid for work done? | [Open] |
| 7 | One milestone disputed, others not | Undisputed milestones continue and release normally (recommended in §3.3)? Can the dispute pause later milestones? | [Recommended] for release; pause [Open] |
| 8 | Mutual cancellation | Both agree a split in YTP; does a split need staff review above an amount? | [Open] |
| 9 | Refund fails (full or partial) | Retry rules; when staff take over; how the customer is told; where the money sits meanwhile | [Open]; [Legal/partner] |
| 10 | Payment-provider fees and legal deductions | Is the fee refunded to the customer, absorbed by YTP, or deducted from the provider? Any legally required deduction from earnings? | [Legal/partner]; accountant (F11) |

### 3.6 Resolution Centre

- Either party may open a dispute on a delivered milestone before release, or report fraud, impersonation
  or abuse at any time.
- Both parties see the order agreement, accepted change orders, messages, deliveries with their checklists,
  revision requests, item reports and each other's statements; each adds evidence (Documents, private to
  the two parties and the officer).
- A dispute officer (a new staff permission) assesses against the agreement, not preference, and proposes:
  release in full, release part and refund the rest, refund in full, or a proportionate split. **The money
  outcome needs a second person with `finance.approve`** (F7, G9). The officer must not be the person who
  moderated the listing or provider involved, and neither person may be a party to the order.
- With insufficient evidence, the published dispute rules apply; neither side is favoured by default.
- One appeal, only on new evidence or a procedural error, decided by a different officer, with the same
  two-person rule for any change to money.
- YTP never promises money can be recovered after release, withdrawal or a chargeback.

### 3.7 Chargebacks and loss allocation (G15: not approved)

v1.0 recommended that a provider's balance could go negative after any chargeback. **That is withdrawn.**
It would make every chargeback a debt owed by the provider, and it differs from the credits ledger, where a
reversal never takes a balance below zero and the shortfall goes to staff (D-119). This section defines
what the policy must settle; the policy itself awaits the product owner's approval **and** legal and
payment-partner review.

| Case | Policy questions | Status |
|---|---|---|
| Provider misconduct (fraud, stolen work, non-delivery hidden by false evidence) | What evidence establishes it? May YTP recover from the provider's unreleased and available earnings? From future earnings, and up to what limit? | [Open]; recovery [Legal/partner] |
| Customer fraud (false "not received" claim to the bank after accepting) | What evidence does YTP give the partner to contest it? Who bears the loss if the contest fails? | [Open]; [Legal/partner] |
| Payment fraud (stolen card or account used to pay) | Who bears the loss: partner, YTP or provider? Does it depend on whether the provider had already delivered? | [Legal/partner] |
| Payment-provider error | Recorded as the partner's error; no recovery from provider or customer | [Recommended] |
| Ordinary reversal before release | Funds not yet released: the order returns to `awaiting_funding` or is cancelled; nothing is taken from the provider | [Recommended] |
| Chargeback after successful, accepted delivery | Provider did the agreed work: should the provider keep the earnings, with the loss borne elsewhere? | [Open]; [Legal/partner] |
| Chargeback after the provider withdrew | Money already paid out: recovery only under the misconduct rule? Otherwise loss to whom? | [Open]; [Legal/partner] |

The approved policy must define, for each case: the evidence required; who bears the loss; the provider's
**notification and appeal** before any recovery; recovery **methods and limits** (never more than the
provider received for that order; never from earnings of unrelated orders without a decision); treatment of
**future earnings**; whether a **reserve or longer clearance** is needed for some providers or categories;
and what happens when **recovery is impossible** (recorded as a loss with a reason, two-person approval).
Recording that a chargeback happened is one person's record of what the bank did (D-121); deciding who
bears the loss is a two-person decision.

### 3.8 Earnings ledger and reconciliation

**Boundaries with M4 (no duplication).**
- **Payments** (M4) records money collected and refunded through the gateway: the payment, its events and
  its refunds. M6 adds the purpose `marketplace_order` and reads the confirmed payment; it does not copy it.
- **Credits** (M4) is untouched: credits are not used for marketplace orders (G3).
- **Earnings ledger** (new, `Earnings` module) records what happens to marketplace money **after** a
  payment is confirmed: allocation to milestones, holds, release, commission, clearance, withdrawal, refund
  liabilities and losses. Every journal references its source (payment id, refund id, order, milestone,
  dispute, payout) and is never changed. It follows the credits ledger's pattern: journals of signed
  entries that add up to zero, balances set under row locks, idempotency keys, nothing editable.
- **Where the money actually is** is the partner's and the funds-flow model's question (§4); the ledger
  records YTP's view of each amount's state and is reconciled against the partner's records.

**[Recommended] Accounts** (each per currency; "per provider" means per individual or organisation):

| Account | Kind | Holds |
|---|---|---|
| `customer_funds_received` | platform | Counterpart of confirmed `marketplace_order` payments (mirrors the Payments record by reference; it is not a second payments ledger) |
| `funding_clearing` | platform | Confirmed customer payments not yet allocated |
| `milestone_held` | per milestone | Funded amount for a milestone not yet released or refunded |
| `dispute_hold` | per milestone | Amount held while a dispute or risk hold is open |
| `refund_payable` | per refund | Refund decided and sent to the gateway, not yet confirmed |
| `refunds_paid` | platform | Confirmed refunds |
| `provider_pending_clearance` | per provider | Released earnings in the clearance period |
| `provider_available` | per provider | Cleared earnings that can be withdrawn |
| `provider_withdrawal_processing` | per provider | Withdrawals sent to the payout partner, not yet confirmed |
| `payouts_paid` | platform | Confirmed payouts |
| `commission_earned` | platform | Marketplace commission on released amounts |
| `provider_fees` | platform | Payment or payout fees, posted to whoever bears them under §3.5 #10 |
| `deductions_payable` | platform | Legally required deductions, only if the accountant confirms any (F11) |
| `chargeback_losses` | platform | Losses under the approved §3.7 policy |

**The accounts and journals in this section are illustrative.** They need a formal accounting review
(the meaning and sign convention of each account, and how funds held by the partner are represented)
before the M6.5 detailed plan is approved (§11, R1).

**Sample journals** (K1,000 order, one milestone, 10% commission; amounts in ngwee in the system):

| Event | Entries (each journal adds up to zero) |
|---|---|
| Payment confirmed | `customer_funds_received` −1,000 · `funding_clearing` +1,000 (references the payment id) |
| Allocated to milestone | `funding_clearing` −1,000 · `milestone_held` +1,000 |
| Dispute opened | `milestone_held` −1,000 · `dispute_hold` +1,000 |
| Dispute decided: 600 to provider, 400 refunded | `dispute_hold` −1,000 · `provider_pending_clearance` +540 · `commission_earned` +60 · `refund_payable` +400 |
| Refund confirmed by gateway | `refund_payable` −400 · `refunds_paid` +400 |
| Refund failed | `refund_payable` −400 · `dispute_hold` +400 (back on hold; staff follow §3.5 #9) |
| Release without dispute | `milestone_held` −1,000 · `provider_pending_clearance` +900 · `commission_earned` +100 |
| Clearance ends | `provider_pending_clearance` −900 · `provider_available` +900 |
| Withdrawal requested (500) | `provider_available` −500 · `provider_withdrawal_processing` +500 |
| Payout confirmed | `provider_withdrawal_processing` −500 · `payouts_paid` +500 |
| Payout failed | `provider_withdrawal_processing` −500 · `provider_available` +500 |
| Payout fee borne by provider (if decided) | `provider_available` −fee · `provider_fees` +fee |
| Chargeback (under the approved §3.7 rule) | defined in the M6.7 detailed plan once §3.7 is approved |

Open modelling points, settled in the M6.5 detailed plan with the accountant's view
(`M6_REVIEW_RESPONSE.md` §5): whether `customer_funds_received` should be split by partner settlement
account once the §4 funds-flow model is known; how refunds, payouts and chargebacks map back to
`customer_funds_received` in reconciliation; and whether `provider_fees` and `deductions_payable` are needed
at all once §3.5 #10 and F11 are decided.

**Rules.**
- Append-only journals; no editable balance column anyone writes to; balances derived from entries and
  locked during each journal.
- Idempotency key on every journal (payment id, release of milestone X, payout id); a repeated event posts
  nothing.
- Concurrency: one lock order for milestone, provider and platform accounts; release, dispute and refund on
  one milestone are serialised.
- A provider's `provider_available` never goes below zero (as credits).
- Provider earnings are never Miotech working capital: commission is the only amount YTP earns.
- **Reconciliation** (extends the M4 reconciliation runs): YTP journals against the partner's collection,
  settlement, refund and payout records, daily; each mismatch is a finding that is never changed and is
  closed once with a note (cleared or resolved); a resolution that changes money is a two-person correction
  journal. Withdrawals are paused for any provider with an open finding on their money.

### 3.9 Withdrawals and payout security

- **Destination ownership:** the partner verifies that a bank or mobile-money destination belongs to the
  provider (or the organisation, §3.2). YTP keeps the verification result, the partner's reference and
  masked details only.
- **Strong authentication for changes:** adding or changing a destination needs the current password and a
  one-time code sent to the account's verified email. This is an **interim** safeguard. **[Open]** whether
  two-factor sign-in (not present today, §1) or another stronger method is required before real payouts
  is decided at the real-money gate (§4, §11, R6).
- **Notification:** every destination change is notified in YTP and by email to the account (and, for an
  organisation, to all owners), with a "this wasn't me" link that freezes withdrawals.
- **Cooling-off:** **[Recommended]** no withdrawal to a new or changed destination for 3 business days
  (configurable); also after a password or email change.
- **Limits and monitoring:** **[Recommended]** at most one withdrawal in progress per provider; daily and
  monthly withdrawal limits through the entitlements service; alerts for unusual patterns (first withdrawal
  of a large amount, withdrawal soon after many quick orders, several accounts to one destination).
- **Freeze:** staff (one person) can freeze withdrawals when an account may be compromised; unfreezing
  needs a second person.
- **Duplicates:** one open withdrawal per provider enforced by the database; idempotency key per request;
  a payout result that arrives twice settles once; a payout the partner reports as paid but YTP never
  confirms is resolved by `verify` and reconciliation, never by paying again.
- **Never stored in YTP:** NRC numbers, dates of birth, card details, PINs or partner credentials.
- **Process:** request → checks (available amount, account and organisation not suspended or frozen,
  destination verified and out of cooling-off, limits) → payout through the partner → result recorded →
  failed payout returns to available. Manual requests at first (G17).

### 3.10 Two-person financial control: what needs it

| Operation | How | Who |
|---|---|---|
| Funding on a verified payment; allocation; release on acceptance or at the end of the review window; clearance; withdrawal journals; payout and refund results | **Automatic** under pre-approved rules | System |
| Recording a chargeback or bank reversal | One person records what the bank or provider did (D-121) | `payments.refund` |
| Freezing withdrawals | One person | Dispute or finance staff |
| Dispute money outcome | **Two people**: officer proposes, second person with `finance.approve` decides | Dispute officer + finance |
| Refund outside a dispute | **Two people** (F7) | `payments.refund` + `finance.approve` |
| Manual correction journal; loss write-off; unfreezing withdrawals | **Two people** | Finance + `finance.approve` |
| Commission setting change | **Two people**, as price changes (M4.8) | Finance + `finance.approve` |
| Starting a review clock manually (§3.3) | One person with a note, audited | Dispute staff |
| Organisation withdrawal approval (§3.2) | A second organisation member, where two hold financial permissions | Organisation members |

A super administrator also needs a second person (D-121). Nobody approves their own request.

### 3.11 Prohibited and restricted services; moderation (G10 revised)

**Prohibited (never listed):** illegal services; fraudulent or deceptive offers; counterfeit goods or
services; academic cheating (writing assessed work for someone else, sitting exams) and impersonation;
exploitative or discriminatory services; services involving weapons, drugs, adult content or gambling;
anything unsafe or banned by law. **[Open]** the full list, written with legal advice and published with
the marketplace terms.

**Restricted (allowed with conditions):** services that legally need a professional licence or
qualification (for example legal, medical, electrical, accounting sign-off); services for children; in-home
services. **[Open]** for each category: what must be shown (licence number, verified credential) and
whether staff check it before publication.

**[Recommended] Risk-based moderation:**
- Ordinary listings: automatic checks (prohibited words, contact details in the text, prices outside
  limits, duplicate listings), then published at once and moderated on report or alert.
- Restricted categories and providers under restriction: **reviewed by staff before publication**.
- New providers: their first listing is reviewed after publication within 2 business days.

**Actions:** hide a listing, require changes, restrict a provider (no new listings or orders), suspend.
The provider is told the reason and the rule; open orders continue unless the action is for fraud or
safety. **Appeal** once, decided by a different moderator; **reinstatement** restores the listing or
account with the history kept. This reuses the M3.6 reports, actions and appeals pattern.

### 3.12 Trust, exploitation and circumvention

- **Providers protected by:** funding before work, the documented delivery and release process, revision
  limits, change orders, the cancellation rules once approved, reviews only from real orders, no unpaid
  "samples".
- **Customers protected by:** funds held until release under the §4 arrangement, agreed deliverables as a
  checklist, item reports, revisions, disputes, refunds, self-declared claims labelled differently from
  verified ones.
- **Prices:** providers set their own; listings show what is included, delivery time and revisions; the
  customer sees the full amount before paying; staff are alerted to very low prices and repeated
  complaints. No fixed rates at launch.
- **New-provider limits** through the entitlements service (G14): for example at most 3 active orders and
  K2,000 per order until 5 orders are completed; staff can grant more (M5a).
- **Reviews (G13):** both sides rate after completion; separate scores for quality, communication,
  timeliness and professionalism; both revealed together (or after 14 days); reports and moderation for
  abusive or retaliatory reviews; no review may be made a condition of a refund or discount.
- **Outside YTP:** an arrangement never placed and funded on YTP gets no YTP protection and no commission,
  subject to the law. Moving an active YTP order outside YTP to avoid protection or fees breaks the terms:
  warnings, then restrictions, then suspension. Independent business relationships are not otherwise
  controlled.

### 3.13 Currency and regional readiness (G16)

- **ZMW is the only enabled currency** at launch, as a setting, not hard-coded logic.
- Every financial record (orders, milestones, journals, payouts, commission settings, limits) carries an
  explicit currency; amounts of different currencies are never added together; no conversion.
- Nothing in the design assumes one country, so other countries and currencies can be added later.
- No USD or other currency, and no international payouts, until separately approved. No international
  payment infrastructure is built in M6.

### 3.14 Modules and data (candidates, not approved table names)

- **New `Marketplace` module:** profiles and organisation marketplace permissions, categories, listings,
  packages, quotes, orders, agreements, deliverables, milestones, change orders, order events, messages,
  deliveries and checklist items, item reports, revision requests, disputes, evidence links, decisions,
  reviews, reports, restrictions, the holiday list, commission settings.
- **New `Earnings` module:** the earnings ledger (§3.8), balances, payout destinations, payouts,
  `PayoutGateway` and the fake payout, reconciliation checks. Kept apart from `Marketplace` as Credits is
  from Payments.
- **Reused:** Payments (new purpose, refunds), Documents (portfolio, deliveries, evidence, attachments),
  Organisations (business providers), Entitlements (limits), Finance (two-person requests, reconciliation
  runs), moderation patterns, notifications, audit, the data download and deletion.
- **Technical rules:** idempotency keys and database guards for funding, release, refund and withdrawal;
  no card details, PINs or credentials stored; the agreement as accepted is kept exactly; evidence private;
  no talent profile data shown to marketplace customers.

## 4. Real-money launch gate (M6.1)

Real customer money and real payouts start only when **all** of the following exist, in writing, and the
product owner has approved them. None is assumed. That a payment partner is licensed does not by itself
make the intended marketplace arrangement permitted.

1. **Funds-flow and responsibility model**, answering:
   - who receives customer payments;
   - who legally holds customer funds while an order is open (YTP and Miotech are **not** assumed to be
     able to hold customer money or operate escrow);
   - who authorises release;
   - who processes full and partial refunds;
   - who pays providers;
   - who bears chargeback, fraud, settlement and payment-provider-failure losses;
   - what happens to funds and open orders if the payment or payout partner becomes unavailable;
   - whether the chosen partner is authorised **and** operationally able to support this arrangement.
2. **Written legal review** by a suitably qualified Zambian payments lawyer. The brief refers to Zambia's
   National Payment System Act No. 5 of 2026 and Bank of Zambia requirements (licensing of payment
   services, electronic money, customer funds, merchant aggregation). **Their applicability and
   interpretation are for the lawyer to confirm; this plan does not.**
3. **Written confirmation from the prospective payment partner** that it supports the model in item 1,
   including payouts, partial refunds and the dispute holds.
4. **A funds-flow diagram** showing every movement of money and who holds it at each step.
5. **A responsibility matrix** (YTP/Miotech, partner, provider, customer) for each step and each loss case.
6. The approved **cancellation and refund matrix** (§3.5) and **chargeback and loss policy** (§3.7).
7. Marketplace terms for customers and providers, dispute rules and the prohibited services list, reviewed
   by the lawyer.
8. Tax treatment of commission and any deductions from earnings, with an accountant (F11).
9. Live payment and payout adapters separately approved (D-013), built from official documentation and
   sandbox credentials, and passing the M6.11 scenarios against the sandbox.
10. The F10 switch turned on by a separate decision.
11. **Accounting treatment** of the earnings ledger confirmed by an accountant, including how funds held by
    the partner are represented (§11, R1).
12. A decision on **payout authentication**: whether the interim password-plus-email-code safeguard is
    enough for real payouts, or a stronger method is required first (§3.9, §11, R6).

## 5. Not in M6

Bidding or auctions; hourly work and time tracking; international or multi-currency payouts (G16);
provider subscriptions (M5b); loans or advances on earnings; AI matching; automatic pricing; public
arbitration; a general wallet to store, transfer or spend money like electronic money; accounting or tax
filing; paying with YTP Credits (G3); general direct messaging between users (§3.4).

## 6. Decision register

Numbering and recommended options from v1.0 are kept; recommendations are updated after the review. **None
of G1 to G17 is accepted yet**: "Accept" below is the recommendation to the product owner.

| # | Decision | Recommendation (v1.1) | Status |
|---|---|---|---|
| G1 | Real money | Accept: FakeGateway and fake payout first; real money only after the §4 gate | [Recommended] |
| G2 | How each stage is approved | Accept: detailed plan, approval, implementation and acceptance per stage | [Recommended] |
| G3 | Paying with YTP Credits | Accept: no credits for marketplace orders (F5) | [Recommended] |
| G4 | Provider accounts | **Revised:** marketplace capability and profile on the existing account; no new "Service Provider" account type unless the M6.2 detailed plan shows a role is technically needed, and then without a second identity or a change to registration (§3.1) | [Recommended]; technical question open |
| G5 | Business providers | Accept with the organisation permission design (§3.2); membership without the Employer role is a separate explicit decision (§11, R5) | [Recommended]; R5 [Open] |
| G6 | Payout identity checks | Accept: by the partner, with payout-beneficiary controls (§3.2, §3.9); D-035 kept | [Recommended]; [Legal/partner] |
| G7 | Minors | Provisionally accept: 18 or over for providers and payout holders, pending legal advice and the minors policy (D-035) | [Recommended], provisional; [Legal/partner] |
| G8 | Review window and clearance | Provisionally accept: 5 business days each, one extension of 3, default 1 included revision; the clock starts only on successful notification (§3.3), with what counts as notification and as checkable evidence settled in M6.6 (§11, R2, R3) | [Recommended], provisional |
| G9 | Dispute money outcomes | Accept: officer proposes, second person with `finance.approve` decides | [Recommended] |
| G10 | Listing moderation | **Revised:** risk-based moderation: automatic checks for ordinary listings, staff review before publication for restricted categories (§3.11) | [Recommended] |
| G11 | Commission changes | Accept: through two-person approval; fixed on each order when placed. Per-category rates extend the ARCHITECTURE "versioned platform setting" (§0); whether to have categories at launch is part of this decision | [Recommended] |
| G12 | Off-platform contact | Accept: warnings and a report button (§3.4) | [Recommended] |
| G13 | Reviews | Accept: double-blind | [Recommended] |
| G14 | New-provider limits | Provisionally accept: 3 active orders and K2,000 per order until 5 completed, through entitlements, subject to validation | [Recommended], provisional |
| G15 | Chargebacks and losses | **Do not approve yet.** v1.0's negative-balance recommendation is withdrawn; the policy in §3.7 must be designed | [Open]; [Legal/partner] |
| G16 | Currency | Accept: ZMW only at launch, explicit currency everywhere (§3.13) | [Recommended] |
| G17 | Withdrawals | Provisionally accept: manual requests, minimum K50, one in progress, subject to payout economics and partner fees | [Recommended], provisional; fees [Legal/partner] |

## 7. Scenarios the tests must cover (M6.11)

Kept from v1.0: successful, failed, pending and duplicate payments; provider does not deliver; customer does
not respond; customer falsely claims non-delivery; partial delivery and partial refund; scope change after
work starts; cancellation by either side; dispute opened before release; payout fails; duplicate withdrawal
request; provider suspended with funds pending; concurrent orders and withdrawals; a provider with no talent
profile; a business provider; a talent profile staying hidden when a marketplace profile is public.

Added in v1.1:
- payment succeeds but order-funding processing fails for a while (outbox retry; funded exactly once);
- duplicate and late payment confirmations;
- notification failure before the review clock would start, and a failed final reminder;
- empty, inaccessible, broken or unrelated delivery evidence; an incomplete checklist;
- a revision request that changes scope (marked outside scope; change order offered);
- a dispute opened at the same moment as automatic release;
- refund processing failure and its return to hold;
- payout destination changed just before a withdrawal (cooling-off applies);
- concurrent withdrawal requests;
- payout reported as paid by the partner but the confirmation never reaches YTP (verify and reconciliation,
  no second payout);
- a business member without financial permissions attempting a withdrawal;
- account takeover and an attempt to redirect payouts (code, notification, freeze);
- a customer trying to open another customer's evidence or messages;
- a private talent profile staying private when the marketplace profile is public;
- chargeback after the provider withdrew (under the approved §3.7 policy);
- a staff member trying to approve their own financial request;
- a commission change at the same moment as an order is created (the order keeps one rate);
- payment partner outage and recovery;
- a reconciliation mismatch between YTP and partner records.

API, web unit, browser (axe and 44 px at 390 px), security, financial and full regression tests are all
required.

## 8. Size and order

The owner's brief estimates **18 to 24 weeks** for a part-time team of three, with payment and dispute
design settled before the workflows that depend on them. Order: M6.1 starts first and runs alongside;
M6.2 → M6.3 → M6.4 → M6.5 → M6.6 → M6.7 → M6.8 → M6.9 → M6.10 → M6.11, with the ordering conditions in §2.
If legal review or the payment partner takes longer, the real-money launch moves; the build moves only where
§2 makes a stage wait for an owner decision.

## 9. Acceptance (M6 is accepted only when)

1. A person can join without the Talent Registry, and a marketplace profile never exposes a talent profile.
2. Individuals and businesses can offer services; customers can find them and order.
3. Every order has a recorded agreement with a deliverables checklist; scope changes are accepted by both
   parties.
4. Work cannot start until the order or milestone is funded, confirmed server-side.
5. Providers deliver against the checklist with evidence; customers accept, report a problem, ask for a
   revision or dispute.
6. Customer silence cannot block payment for a properly delivered and notified order; a provider cannot
   release payment alone.
7. Disputes are decided on evidence, with two-person approval of the money outcome.
8. Milestones and partial settlements work.
9. Providers see their earnings; only cleared earnings can be withdrawn; payout changes are protected.
10. Commission is configurable, fixed per order and applied only to what the provider is paid.
11. Every financial movement and staff action is audited; nothing edits a balance; reconciliation runs.
12. Business-provider financial actions need the organisation permissions in §3.2.
13. Trust, moderation, reporting and anti-circumvention controls work.
14. The cancellation matrix (§3.5) and chargeback policy (§3.7) are approved and implemented.
15. API, web, browser, financial and security tests pass.
16. **Before real money only:** the §4 gate is passed.
17. The product owner's acceptance is recorded.

## 10. Gate

Plan → approved → each stage planned, built with tests, accepted → API, web and browser suites green →
committed without trailers → report. Migrations reach `ytp` only after the D-085 gates. No real money until
the §4 gate.

**Three separate approvals** (the second review's recommendation; they keep approving a development plan
apart from authorising a financial service):
1. **The M6 plan** as the planning baseline, subject to the outstanding decisions (§6, §11) being settled
   before the stages that depend on them. This does not accept any of G1 to G17.
2. **Each stage's detailed plan**, approved before that stage is implemented (G2).
3. **The real-money launch**, a separate decision after the §4 gate: legal review, partner confirmation,
   accounting treatment and sandbox testing.

## 11. Remaining issues from the second review

The second review found no reason to discard the plan, but six issues must be settled before the stage that
depends on each. None is resolved in this plan; each needs the decision or review named below.

| # | Priority | Issue | Concern | Settled in | What settling it needs |
|---|---|---|---|---|---|
| R1 | **Critical** | Earnings ledger accounting (§3.8) | The sample journals need a formal accounting review, including the meaning and sign convention of each account and how funds held by the partner are represented | M6.5 detailed plan, before it is approved; confirmed again at the §4 gate | A written review by an accountant of every account (what it represents, whether a positive balance is money held, owed or earned), the sign convention, the representation of partner-held funds (YTP's ledger records claims and obligations, not cash YTP holds), and each sample journal; the reviewed version replaces §3.8's illustrative tables |
| R2 | High | Notification and the review clock (§3.3) | "Sent without error" does not establish that the customer received the email; a later bounce could undermine the automatic-release protection | M6.6 detailed plan, before it is approved | A decision on what starts the clock (for example: the customer opening the delivery in YTP, or a delivery confirmation from the mail provider) and what a later bounce does (for example: pause the clock and block release until the customer is reached by another verified route). Depends on the open bounce-tracking question (§3.3 step 5) and technical question 3 in `M6_REVIEW_RESPONSE.md` §5 |
| R3 | High | Delivery link checking (§3.3) | The exception for login-protected links needs careful rules so that inaccessible or unrelated work cannot qualify for automatic release | M6.6 detailed plan, before it is approved | Rules for checklist items whose evidence cannot be checked automatically. One option for the plan to weigh: such items do not count towards automatic release; they need the customer's acceptance or a dispute decision, and the provider may add supporting evidence (screenshots, access instructions through the order). The chosen rule must keep customer silence from blocking payment for properly delivered, checkable work |
| R4 | High | Refund and cancellation policy (§3.5) | The ten unresolved scenarios are central to the product | Product-owner decisions (with legal advice where §3.5 marks it), before M6.5, M6.6 and M6.7 are accepted | Each of the ten rows decided and recorded as a decision; no stage that depends on a row is accepted while it is open |
| R5 | High | Organisation membership without the Employer role (§3.2, G5) | The proposed marketplace-only membership conflicts with accepted M3 behaviour; it needs an explicit decision, not an assumed change | Product-owner decision before the M6.2 detailed plan is approved | An explicit choice between: (a) allowing marketplace-only membership without the Employer role, as an approved change to M3 behaviour; (b) requiring the Employer role for any membership; or (c) another approved design. Until decided, the M6.2 plan must not assume (a) |
| R6 | Medium | Payout authentication (§3.9) | Password plus email code is a useful interim safeguard, but the real-money gate should decide whether stronger authentication is necessary | The §4 real-money gate (item 12) | A decision, informed by the partner's requirements and the legal review, on whether two-factor sign-in or another stronger method is required before real payouts |
