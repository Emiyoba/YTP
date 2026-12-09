# M6 Plan: Response to the Independent Review (v1.0 → v1.1)

**Date:** 2026-12-09 · **Plan:** `M6_PLAN.md` v1.2 (v1.1 plus the second review's remaining issues, §6
below) · **Status:** documentation only; nothing approved, built, migrated or committed.

The roadmap title and scope (M6 — Skills Marketplace: listings, orders, completion and configurable
commission, default 10%) and the stage numbering M6.1 to M6.11 are unchanged. Section numbers below refer to
v1.1.

## 1. Review issues: what changed and where

| Issue | What changed | Where |
|---|---|---|
| **A. Real-money legal and payment arrangements** | New real-money launch gate: funds-flow and responsibility model (who receives, holds, releases, refunds, pays out, bears each loss, partner unavailability, partner capability); written lawyer review; written partner confirmation; funds-flow diagram; responsibility matrix. States that a licensed partner does not by itself make the arrangement permitted, and that YTP/Miotech holding money or operating escrow is not assumed. The Act and Bank of Zambia requirements are marked for professional confirmation | §4; §0 "Real money is a separate gate"; M6.1 row in §2 |
| **B. Delivery and automatic release** | A file or link plus a note is no longer a valid delivery. Deliverables become a checklist; evidence per item; recorded submission; ClamAV and link checks; item reports for inaccessible, broken, missing or unrelated items (pause the clock); material non-delivery as a dispute; risk holds. The review clock starts only on successful notification; failures retry, alert staff, and never let the clock expire silently; release conditions listed; release and dispute serialised | §3.3; M6.4 and M6.6 rows; acceptance items 3, 5, 6 |
| **C. Chargebacks and losses** | v1.0's negative-balance recommendation withdrawn. Loss-allocation table for provider misconduct, customer fraud, payment fraud, provider error, ordinary reversal, chargeback after accepted delivery, chargeback after withdrawal; required contents of the policy (evidence, liability, notification and appeal, recovery limits and methods, future earnings, reserves, impossible recovery). G15 marked not approved | §3.7; G15 in §6 |
| **D. Cancellation and refunds** | Decision matrix for the ten scenarios, each with its policy questions and status; no percentages invented; must be decided before M6.5, M6.6 and M6.7 are accepted | §3.5; ordering conditions in §2 |
| **E. Earnings ledger and reconciliation** | Boundaries with M4 Payments and Credits stated; account list; sample journals (funding, allocation, dispute, partial settlement, refund confirmed and failed, release, clearance, withdrawal, payout confirmed and failed, fees); idempotency, lock order, no editable balance, never below zero, no working capital; daily reconciliation against partner records with findings and two-person corrections | §3.8 |
| **F. Account and provider model** | G4 revised: marketplace capability and profile on the existing account; the new "Service Provider" account type is no longer recommended; the only reason it might be needed (workspaces come from roles) is a technical question; registration and roles unchanged without a separate approved design | §3.1; G4 |
| **G. Organisation permissions** | Seven per-organisation marketplace permissions, separate from the M3 owner/recruiter roles; ordinary membership grants no financial access; destinations owner-only; second-member approval where two members hold financial permissions; ownership change, member removal, internal disputes and beneficiary verification covered | §3.2 |
| **H. Order messaging** | Order-only conversation; access limited to participants and dispute staff (audited); timestamps and sequence; no editing; short withdrawal window with history kept; system entries for contractual and financial events; Documents and ClamAV for attachments; reporting and moderation; retention, export and deletion behaviour (retention period open) | §3.4 |
| **I. Payout security** | Partner-verified destination ownership; password plus one-time email code for changes; notifications with a freeze link; cooling-off; limits and monitoring; staff freeze (unfreeze needs two); duplicate and concurrent protection; "paid but unconfirmed" handled by verify and reconciliation; nothing sensitive stored | §3.9 |
| **J. Prohibited services and moderation** | Prohibited and restricted categories; G10 revised to risk-based moderation (staff review before publication for restricted categories); actions, notice, appeal and reinstatement | §3.11; G10 |
| **K. Regional readiness** | ZMW the only enabled currency as a setting; explicit currency on every record; no conversion; no USD or international payouts without approval; no international infrastructure | §3.13; G16 |
| **L. Two-person control** | Table of what is automatic, what one person records, and what needs two people; super administrators included; nobody approves their own request | §3.10 |
| **Decision register** | G1 to G17 kept with their numbers; recommendations updated as instructed; a status column; stated that none is accepted yet | §6; status labels at the top of the plan |
| **Testing** | All 19 added scenarios listed alongside the v1.0 scenarios | §7 |

## 2. Issues not fully resolved from existing decisions

1. **Joining an organisation without the Employer role (G5).** M3 Stage 1 requires the Employer role to join
   an organisation. The plan proposes not requiring it for marketplace-only members. This changes an
   accepted M3 behaviour and needs the owner's explicit approval; it is not assumed.
2. **Commission by category (G11).** ARCHITECTURE describes one versioned platform setting snapshotted per
   order. Per-category rates extend it; the plan keeps the snapshot rule and makes categories part of G11.
3. **Chargeback policy (G15).** v1.0 differed from the credits ledger's never-below-zero rule (D-119); v1.1
   withdraws it. The replacement policy cannot be written from existing decisions: it needs the owner,
   the lawyer and the partner.
4. **Notification outcome.** YTP knows only whether an email was sent or failed, not whether it was
   delivered. The plan starts the review clock on "sent without error" or the customer opening the
   delivery; whether bounce tracking is required before launch is open.
5. **Strong authentication.** There is no two-factor sign-in today. The plan uses the current password plus
   a one-time email code for payout changes; whether two-factor sign-in is required for providers is open.
6. **Minors (G7).** D-035 leaves the age policy open; 18+ is provisional only.
7. **Retention.** Retention of financial records, messages and evidence is not set (F13 defers it to an
   accountant and legal advice).

## 3. Decisions awaiting the product owner's approval

- **G1 to G17**, all of them (none is accepted); G15 has no recommendation yet.
- The ten rows of the **cancellation and refund matrix** (§3.5).
- The **chargeback and loss policy** (§3.7), after legal and partner review.
- The **prohibited services list** and the conditions for each **restricted category** (§3.11).
- **Organisation rules:** two-member withdrawal approval; evidence needed to lift an internal-dispute
  freeze; joining without the Employer role (§3.2, §2 item 1 above).
- **Payout security settings:** cooling-off length (3 business days proposed); withdrawal limits; whether
  two-factor sign-in is required (§3.9).
- **Notifications:** whether delivery or bounce tracking is required before launch (§3.3).
- **Messages:** retention period; the 5-minute withdrawal window (§3.4).
- **Commission:** whether category rates exist at launch (G11).
- Approval of the real-money launch gate itself once its documents exist (§4).

## 4. Matters for a Zambian payments lawyer or the payment partner

1. Whether, and how, customer funds may be collected, held during an order, released and refunded under
   Zambian law, including the National Payment System Act No. 5 of 2026 and Bank of Zambia requirements
   (licensing, electronic money, customer funds, merchant aggregation); whether any of these apply to YTP
   or Miotech.
2. Who may legally hold funds during an order; confirmation that the model does not make YTP/Miotech an
   unlicensed escrow, e-money or payment service provider.
3. The partner's authorisation and operational ability for: collection, holding, partial refunds, dispute
   holds, payouts to bank and mobile money, and settlement reporting for reconciliation.
4. What happens to funds and open orders if the partner fails or stops service.
5. Loss allocation for chargebacks, payment fraud and customer fraud; what recovery from providers is lawful.
6. Payout identity checks by the partner (keeping D-035), and whether payouts to a named owner of an
   `informal` organisation are allowed.
7. Minors: whether under-18s may offer services or receive payouts, and on what conditions.
8. Consumer-protection rules affecting cancellations, refunds and the review window.
9. Who bears payment and payout fees, and how they must be disclosed.
10. Marketplace terms, dispute rules and the prohibited and restricted services list (including licensed
    professions).
11. Retention periods for financial records, messages and evidence.
12. With an accountant: VAT on commission, any withholding or other deductions from earnings, receipts and
    invoices (F11).

## 5. Technical questions needing repository inspection before implementation

1. Workspaces come from roles: can a marketplace workspace be shown from a marketplace profile alone, or is
   a role needed underneath (G4)? How does that interact with `active_workspace` and the workspace switcher?
2. Organisation marketplace permissions: a new per-member permission table beside `organisation_members`
   (roles `owner`, `recruiter`), or a wider role model? Which M3 policies and middleware assume membership
   implies the Employer role?
3. Can the M3.8/M3.10 notification code record a per-message "sent" or "failed" outcome on an order, and
   detect the customer opening a delivery?
4. Does the existing `PaymentGateway::refund` and `RefundRequest` support several partial refunds of one
   payment, as disputes and milestones need?
5. Can the payment fulfilment outbox carry a `marketplace_order` purpose that funds a milestone, with the
   same once-only guarantee?
6. Earnings ledger: reuse the credits ledger's database triggers (balance set by the database, zero-sum
   journals) through a shared pattern, or a separate implementation? Lock order across milestone, provider
   and platform accounts.
7. Modelling of `customer_funds_received` per partner settlement account, and how reconciliation maps
   refunds, payouts and chargebacks back to it (§3.8).
8. Reconciliation: can the M4.5 reconciliation runs and findings take new check types for partner
   settlement and payout reports?
9. Documents: are documents tied to talent profiles today? Can they belong to an order (deliveries,
   evidence, message attachments) with access limited to its participants? Size limits for deliveries.
10. Link checking from the API: safe outbound requests (no internal addresses), timeouts, and where it
    runs (queue).
11. Contact and payment detail detection in messages (Zambian phone formats, emails, mobile-money
    references) without blocking ordinary text.
12. One-time email codes: no such mechanism exists; can the email verification code be reused safely for
    payout changes?
13. Entitlements: money limits (K2,000 per order) need a currency; do entitlement definitions support a
    currency or only a unit?
14. Moderation: M3.6 reports, actions and appeals are posting-specific; generalise them or add marketplace
    tables?
15. Business days: a holiday list table and a business-day calculator in Africa/Lusaka time for the review,
    extension and clearance clocks.
16. The F10 switch: one payments switch today; does the marketplace need its own switch?
17. Data download and account or organisation deletion with open orders, holds or available earnings.
18. Listing search: reuse the opportunity search approach (PostgreSQL) or something else within D-090.

## 6. Second review: remaining issues added in v1.2

The second review found no reason to discard the plan and listed six issues to settle in the stage plans.
v1.2 adds them as a register; it resolves none of them.

| Issue | Priority | What changed in v1.2 | Where |
|---|---|---|---|
| R1 Earnings ledger accounting | Critical | §3.8 accounts and journals marked illustrative; formal accounting review required before the M6.5 detailed plan is approved; accounting treatment added to the real-money gate | §3.8, §4 item 11, §11 |
| R2 Notification and review clock | High | "Sent without error" marked as not proving receipt; what starts the clock and what a later bounce does to be settled in the M6.6 detailed plan | §3.3 step 6, G8, §11 |
| R3 Delivery link checking | High | The login-protected exception marked unsettled; rules for evidence that cannot be checked automatically to be settled in M6.6 | §3.3 "Accessible", G8, §11 |
| R4 Refund and cancellation policy | High | Restated as a hard condition: each of the ten rows decided before M6.5, M6.6 and M6.7 are accepted | §3.5 (unchanged), §11 |
| R5 Organisation membership | High | Membership without the Employer role marked as a conflict with accepted M3 behaviour needing an explicit decision before the M6.2 detailed plan; the options are listed | §3.2, G5, §11 |
| R6 Payout authentication | Medium | Password plus email code marked interim; whether stronger authentication is needed decided at the real-money gate | §3.9, §4 item 12, §11 |

Also added: the **three separate approvals** the second review recommends (the plan as a baseline; each
stage's detailed plan; the real-money launch), in §10. Approving the baseline does not accept G1 to G17.
Added to the owner's decisions (§3 above): R2, R3, R5 and R6. Added to the matters for professionals (§4
above): the accountant's review of the ledger (R1).
