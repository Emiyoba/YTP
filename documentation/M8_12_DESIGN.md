# M8.12 Design: Commercial Integration of the Learning Centre

**Version:** v1.0 (2026-12-18) · **Status:** **Q1 to Q14 approved by the product owner (D-270).** A design document only (X30), first recorded under the owner's standing
approval for the rest of M8 (D-260) as the M8.12 deliverable. **Nothing in it is approved to be built.** Each build
in §6 needs its own plan and the product owner's own approval; D-260 ends with M8.12 and does not cover them.
**Baseline:** `M8_PLAN.md` v1.0 (D-210: §2, §4.8, X12, X26, X27, X30), `REVENUE_MODEL_PLAN.md` v1.0 (D-209: Stream D,
W8 to W10, W13, W17 to W19), M4 (payments and credits, D-126), M4.8 (prices, D-125), M5a (entitlements and partner
agreements, D-141), `M5_PLAN.md` (M5b subscriptions, proposed, not approved), M8 as accepted (D-268).
**Owner:** Miotech IT Solutions (D-083).

Decisions use the letter **Q** (Q1 to Q14, §7).

## 1. Goal

Say how the Learning Centre earns money for Miotech without charging for what must stay free, using the payment,
credit, entitlement and agreement systems YTP already has. It sets the order of the streams, where each connects to
existing code, what each would need built, and what must be settled first (legal, tax, a real payment provider).

**What this is not:** a build, a price list or a change to milestone scope. It proposes **no amounts** (W17).

## 2. Fixed rules this design keeps

| Rule | Source |
|---|---|
| Core learning never requires payment | PROJECT_CONTEXT; founding principles §3.4; W8 |
| Learning hosts partners' content first, then sponsored learning and certificates; Miotech's own paid courses only on demand | W9 |
| Trainer revenue sharing only later, under founding principles §7.3; payouts need the real-money gate | W10; `M6_PLAN` |
| Paying never changes how employers treat a candidate ("no pay to be seen") | W13 |
| Payments only through M4; no live gateway until a real provider is approved | D-013, D-115 |
| Credits are not cash, non-refundable, and spent only through the M4 ledger's `use` | M4 F1, F5 |
| Prices set by the owner, versioned, two-person changes, integer minor units (ZMW, USD) | M4.8 (D-124); W17 |
| Partner benefits are time-limited, second-person-approved grants under partner agreements; nothing automatic for IAZ | D-139 (M5a) |
| Free defaults change only by migration, through the D-085 gates | M5a E6 |
| Sponsors and funders see counts only, with small numbers suppressed | X22; M8.9 S12, S13 |
| Money and invoices stay outside YTP until VAT and ZRA invoicing are settled | W18; `M6_PLAN` F11 |
| Certificates are never presented as an accreditation | X16 |

## 3. What M8 already gives (inspected 2026-12-18, read-only)

| Built | Commercial use | Gap |
|---|---|---|
| Providers: organisations (learning keys) and Training Partner trainers; Miotech is an ordinary provider (M8.2) | The customers for hosting | No limit on what a provider may publish; nothing records a hosting contract |
| Public catalogue and open enrolment (M8.5, M8.6); every course is free (X12) | Core learning is free today | No way to mark a course "core"; no course that only a cohort can see |
| Enrolment `source` (`open`, `invitation`, `cohort`, `sponsored`) with `partner_agreement_id`, checked by the database (M8.6, M8.9) | Every enrolment says how it came about | No `paid` source; nothing spends credits |
| Sponsored cohorts linked to an approved M5a agreement; verified completions and certificates counted per agreement, CSV for finance staff (M8.9, X27) | Sponsored learning and results payments (W2, W3) already work end to end, except the money | The agreement does not limit sponsored places; results are invoiced outside YTP |
| Certificates with public verification (M8.8) | Value for hosted and sponsored courses | — |
| M4 payments (FakeGateway), credits ledger (persons only), packages and prices | A payment and spending path exists | No organisation credit balance; no shared spend path (revenue plan §6) |
| M5a entitlements: `can`, `limit`, `remaining`; grants under agreements; requests for more; usage report | Limits and partner allowances for providers | No learning entitlement is defined yet |

## 4. The free line (Q1, Q2)

Always free, for everyone, whatever any provider pays:

- Browsing the catalogue, course pages, enrolling in any free course, learning, progress and quizzes.
- **Core learning (W8):** employability, CV, interview and work-readiness basics. These courses are free to learners
  **and to the provider that hosts them**: a core course never counts against a hosting limit, so a partner is never
  charged for giving young people the basics.
- **Certificates and records of completion** for any course a learner completed, the PDF, adding it to the talent
  profile, and **public verification** of any reference. A learner is never charged to receive or prove a result
  they earned (Q2).
- Withdrawing, data download and deletion.

A course is marked **core** only by Miotech staff (a reviewer flag, audited), never by its author, so the free line
cannot be used to dodge a limit or to label a course misleadingly.

## 5. The streams, in order (W9)

### 5.1 Hosting partners' content (first; Q3, Q4)

- **Who pays:** organisation providers and trainers, for delivering their courses and programmes on YTP.
- **How it is recorded in YTP:** an M5a entitlement, `learning.published_courses` (a `limit` for organisation
  providers and for trainers), with a **free default** set by the owner by migration. Core courses do not count.
  A hosting contract is an M5a **partner agreement**; adding the provider to it gives a `sponsored` grant with a
  higher limit until the contract ends.
- **What happens at the limit:** submitting another course for review is refused with the M5a message and "Ask YTP
  for a higher limit". Nothing published is ever unpublished because a grant ended (the M5a rule: nothing done is
  undone); only new submissions are refused.
- **Money:** invoiced outside YTP under the contract (W18). Later, once organisation credits or M5b exist, a
  provider could buy the allowance itself (§5.6).
- **Why first:** it needs no payouts, no learner payment and no consumer-protection terms for young people.

### 5.2 Sponsored learning (already built; Q5, Q6)

- **Who pays:** an organisation or funder, so named learners take courses free. M8.9 records it: a sponsored cohort,
  its agreement, verified completions and certificates, counts only.
- **What is missing commercially:** the agreement does not cap **sponsored places**. Proposed: an entitlement
  `learning.sponsored_places` (organisation, `limit`, free default 0), granted under the agreement; the cohort's
  places, summed over the organisation's open sponsored cohorts under that agreement, may not exceed it.
- **Results payments (W2, W3):** the M8.9 agreement report already gives verified completions and valid
  certificates. The contract states the result definition and rate; the invoice stays outside YTP (W18).
- **Sponsored credits (W12)** are not needed for learning: courses cost the learner nothing, so the sponsor pays the
  organisation's contract, never a learner's balance.

### 5.3 Certificates (Q2, Q7)

- No certificate fee to learners (§4). Certificates add value to hosted and sponsored courses, which is what
  providers and sponsors pay for.
- A **certificate of completion** still needs a passed final quiz (X16). A provider cannot buy certificates for a
  course without one.

### 5.4 Corporate training packages (Q8)

- **Who pays:** an organisation, to train its own staff on YTP.
- **Needs:** a **cohort-only course**: published, reviewed as usual, but not in the public catalogue, reachable only
  through the organisation's cohorts. It counts against hosting like any course (§5.1). Staff join by invitation or
  cohort link (M8.9). Counts-only reporting is unchanged.
- **Rules:** a cohort-only course is still reviewed by YTP, still reportable, still moderated; its certificates
  verify publicly like any other.

### 5.5 Miotech's own paid courses and paid enrolment (parked; Q9, Q10)

- Only **once demand is shown** (W9), a real payment provider is approved, and the legal points in §8 are settled.
- **Shape when unparked:** a learner pays for an enrolment with **credits** through the first shared credit-spending
  path (revenue plan §6). The enrolment gets source `paid` (a migration widens the CHECK) and refers to the credit
  journal. Price per course in credits, versioned under M4.8's two-person rule; never a cash price on a course.
- **Protections the plan must carry:** a preview of every paid course before buying; no paid core course ever; a paid
  course withdrawn by its provider or by moderation keeps the X26 90-day access, and credits for a course a learner
  could not start are returned by a reversal journal (an M4 error refund, not a user refund); minors follow the open
  age policy (D-035).
- **Paid courses are never labelled differently** to employers, and a certificate never shows whether the course was
  paid, sponsored or free (W13).

### 5.6 Paying through YTP instead of by invoice (later; Q11)

Once **organisation credit balances** (revenue plan §6, W6) exist, an organisation provider could buy a hosting
allowance or sponsored places with credits; once **M5b** exists, a provider plan could include a hosting limit.
Either replaces the invoice for small customers only; institutional contracts stay invoiced (W18) until tax
invoicing is settled.

### 5.7 Trainer revenue sharing (parked; Q12)

Paying trainers is a payout: it needs the M6 real-money gate (holding customer money, payouts) and §7.3 written terms
with caps, duration and audit rights. Not before paid courses (§5.5) exist and the gate is passed.

## 6. What would be built (each its own plan and the owner's approval)

| # | Build | Depends on | Migration | Order |
|---|---|---|---|---|
| **B1** | **Core flag and hosting limit:** a staff-only `core` flag on courses (audited); entitlement `learning.published_courses` with an owner-set free default; refusing a submission over the limit; the M5a request flow and report naming providers | M5a, M8.4 | Yes (flag, entitlement row) | First, with the first hosting contract |
| **B2** | **Sponsored places:** entitlement `learning.sponsored_places`; checked when a sponsored cohort opens or gains places | M5a, M8.9 | Yes (entitlement row; guard) | With the first sponsored-learning contract |
| **B3** | **Cohort-only courses:** a visibility setting chosen at review; hidden from the catalogue and search; reachable only through the organisation's cohorts | M8.4, M8.5, M8.9 | Yes (column, guard) | With the first corporate training contract |
| **B4** | **Paid enrolment:** source `paid`, credit price per course, the spend path, reversal on provider withdrawal | Revenue plan §6 spend path; real provider; §8 | Yes | Parked (§5.5) |
| **B5** | **Trainer payouts** | M6 real-money gate; §7.3 terms | Yes | Parked (§5.7) |

B1 to B3 need no payment provider: the money is a contract invoiced outside YTP. Each is small (estimated one stage
each, like M8.9 in scale or less) and reuses existing services; none adds a role, a library or infrastructure.

## 7. Decisions (recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **Q1** | Core learning | Free to learners and to its host; marked core only by Miotech staff | Authors mark their own courses core |
| **Q2** | Certificates for learners | Never charged: issuing, PDF, profile and verification are free | A certificate fee for paid courses |
| **Q3** | First learning income | Hosting fees from providers, under a contract, recorded as an M5a agreement and grant | Paid enrolment first |
| **Q4** | What hosting limits | Published courses (core excluded); nothing already published is undone when a grant ends | Limit enrolments or learners |
| **Q5** | Sponsored places | Capped by an entitlement granted under the agreement | Uncapped; counted only in reports |
| **Q6** | Results payments for learning | Verified completions and valid certificates from the M8.9 report; rate in the contract; invoiced outside YTP | Invoices inside YTP now |
| **Q7** | Certificates without assessment | Still a record of completion only, whatever is paid (X16) | Certificates sold for any course |
| **Q8** | Corporate training | Cohort-only courses, reviewed and moderated like all courses | Private courses without review |
| **Q9** | Paid courses | Parked until demand, a real provider and legal advice | Plan them now |
| **Q10** | How learners would pay | Credits through the shared spend path; never a cash price on a course | Direct card or mobile-money checkout per course |
| **Q11** | Paying in YTP instead of by invoice | Only after organisation credits or M5b exist, for small customers | Build a learning checkout now |
| **Q12** | Trainer revenue sharing | Parked behind the M6 real-money gate and §7.3 terms | Start with paid courses |
| **Q13** | What sponsors and providers see | Unchanged: counts only, small numbers suppressed; no learner data for sale | Named lists for paying sponsors |
| **Q14** | Order of builds | B1 with the first hosting contract, B2 with the first sponsored contract, B3 with the first corporate contract; B4 and B5 parked | Build B1 to B3 now, before any contract |

## 8. Before any learning income (legal, tax and commercial)

- A hosting and content-licence contract template: rights to content, withdrawal, takedown, X26 access after a
  provider leaves (open legal question, `M8_PLAN.md` §11).
- Certificate wording and the "not an accreditation" statement checked by a lawyer (§11).
- The lawful basis for counts to sponsors and first names and progress to providers (§11).
- VAT and ZRA treatment of hosting fees and results payments; invoices outside YTP until settled (W18, F11).
- For paid courses only: terms of service, refund policy, consumer-protection duties, the minors policy (D-035), a
  real payment provider (D-013).
- Prices: set by the owner after talking to likely providers and sponsors (W17).

## 9. Not in M8.12

- Any code, migration, price or screen.
- Advertising, labour-market insights and licensing (parked, W15).
- Subscriptions (M5b) and organisation credit balances (revenue plan §6), which have their own plans.

## 10. Next steps

1. The product owner reads this design and confirms or changes Q1 to Q14. Under D-260 it is recorded as the M8.12
   document; **the owner's view of it is asked for, not assumed.**
2. Phase 0 commercial work (revenue plan §8): find the first hosting, sponsored or corporate customer and settle §8.
3. With a real contract in view, B1, B2 or B3 is planned and brought to the owner for approval. D-260 has ended by
   then, so each needs fresh approval, and any migration follows the D-085 gates.
