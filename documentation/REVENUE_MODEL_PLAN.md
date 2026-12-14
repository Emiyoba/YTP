# YTP Revenue Model and Pricing Strategy

**Version:** v1.0 (2026-12-14) · **Status:** **Approved** by the product owner with W1 to W19 as recommended (D-209). Nothing
is built because of it.
**Owner:** Miotech IT Solutions (D-083).
**Source:** the product owner's revenue brief of 2026-12-14 (nine income streams, four paying customer groups), checked
against the accepted rules and what YTP has already built.
**What this is not:** a change to the roadmap. M5 to M11 keep their approved scope. This document says who pays for
what, in which order, and which milestone or commercial work each stream depends on. Anything that needs software is
still planned and approved through its own plan.

**Changes from v0.1** (asked for by the product owner, 2026-12-14):
1. **Institutions first**, employers second: institutional programmes fund the growth of the talent pool that later
   makes employer products worth buying.
2. **Results-based institutional pricing:** a base fee plus a payment per verified result, which needs a small
   verified-outcome capability.
3. **Individuals pay as they go with credits** (the old Streams 2 and 4 are merged); a Premium subscription waits for
   proven demand; sponsored credits are the main route.
4. **Employers start with pay-per-use** (featured postings, credit packs), with subscriptions later for frequent
   hirers; organisations need their own credit balance.
5. **Learning hosts partners' content first**; advertising, insights and licensing are formally parked.
6. **A customer-concentration limit** so that no single customer becomes indispensable.

Decisions use the letter **W** (W1 to W19, §8).

## 0. Fixed rules this plan keeps

| Rule | Source |
|---|---|
| **Essential youth services are free:** creating a profile, documents, CVs, applying for opportunities, job alerts and notifications, and **core learning and mentorship** never require payment | PROJECT_CONTEXT; M5 plan §0; founding principles §3.4 |
| **No paid mentorship:** mentees never pay and mentors are never paid through YTP | `M7_PLAN` §0 |
| Monetisation uses **subscriptions and YTP Credits for optional features** | PROJECT_CONTEXT |
| Marketplace commission is configurable, default **10% of completed transactions only** | PROJECT_CONTEXT; `M6_PLAN` |
| Revenue belongs to Miotech; **no automatic revenue sharing**; any revenue-linked arrangement only for named streams, in writing, with caps, a duration and audit rights | Founding principles §3.8, §7 |
| The preferred partner model is **defined benefits plus performance-based payments**, each with a verification method, rate, caps, schedule and duration | Founding principles §7.1, §7.2 |
| **No organisation is indispensable** to YTP | Founding principles §3.3 |
| Partner benefits are **time-limited, reasoned, second-person-approved entitlement grants**, never hidden or unlimited free access; IAZ receives nothing automatically | D-083, D-139 (M5a) |
| Payments only through M4 (gateway interface, payments ledger, separate credits ledger, fulfilment, reconciliation); **no live gateway until a real provider is approved** | D-013, D-115 |
| Prices are set by the product owner, versioned, changed under two-person control, in integer minor units (ZMW) | M4.8 (D-124); M5 plan S8, S13 |
| Employers only discover candidates who **opted in to discovery**; private candidate data is never sold | D-063, D-077; founding principles §3.9 |
| Aggregated reporting follows §6.8: minimum group size (threshold **undecided**), small-cell suppression, review of each new report type | Founding principles §6.8 |
| No tax invoices until VAT and ZRA invoicing are settled with an accountant | `M6_PLAN` F11 |
| Postings must never ask applicants for money | M3 D3 |
| No invented statistics, testimonials or partner logos in public copy | PROJECT_CONTEXT |

## 1. What already exists to build revenue on

| Built | What it gives revenue | Status |
|---|---|---|
| **M7 mentorship programmes** | Organisations run programmes with places, applications, matching, resources, sessions, announcements, supporters and a counts-only dashboard | Accepted (D-208); free to organisations today |
| **M5a entitlements and partner agreements** | "May this account use this, and how much?"; time-limited sponsored and complimentary grants under signed partner agreements; organisations asking for more; a report of where limits are hit | Accepted (D-141). One feature uses it: employer invitations (20 per organisation per 24 hours) |
| **M4 payments and credits** | Payments (FakeGateway only), a payments ledger, a separate credits ledger, packages and prices with two-person price changes, refunds, reconciliation | Accepted (D-126, D-125). **Credits can be bought but nothing spends them yet; credit accounts belong to people only** |
| **M3 jobs and internships** | Organisations, verification, postings (up to 50 open), applications, consent-based talent discovery, invitations to apply, alerts, reposting and extending, interviews | Accepted (D-114, D-130, D-136). **All free to employers today.** An application ends at `selected`; nobody confirms that the person started |
| **M5b subscriptions** | Selling plans through M4 (S1 to S14) | **Proposed, not approved** (`M5_PLAN.md`, D-133) |

**What is missing for real income:** a real payment provider; a verified-outcome record; a first feature that spends
credits; organisation credit balances; featured postings.

## 2. Who pays, in order of importance

| # | Customer group | What they pay for | Why this order |
|---|---|---|---|
| 1 | **Institutions** (government, NGOs, universities, training providers, CSR programmes, development partners) | Programme delivery on YTP, results, learning, licences | They already fund youth employability and mentorship programmes; YTP has built most of what they need; each contract brings young people onto YTP |
| 2 | **Employers** | Visibility for their opportunities, more reach into consenting talent, recruitment services | Employers pay once there is a talent pool worth reaching; institutions build that pool |
| 3 | **Individuals** | Optional career tools and AI, pay as they go, often sponsored | Voluntary only; YTP's finances must work even if few young people ever pay |
| 4 | **Marketplace customers** | Commission on completed transactions | M6 is deferred (D-144) |

**Recommendation (W1):** institutions first, employers second, individuals voluntary.

## 3. Active streams

Each stream lists who pays, what they get, **what stays free**, the pricing unit, what it builds on, what must happen
first, and the risks.

### Stream A — Institutional programmes (priority 1)

- **Who pays:** ministries and agencies, NGOs, universities, CSR programmes, development partners.
- **What they get:** a defined service under contract: programme set-up on YTP (mentorship programmes now; learning
  programmes with M8; graduate internship and placement programmes with M3), participant onboarding, sponsored
  entitlements and credits for participants, counts-and-results reporting, support.
- **Pricing (W2): a base fee plus a payment per verified result.** The base fee (set-up and a per-participant or
  per-period platform fee) covers running costs; the results payment rewards outcomes such as a participant placed in
  an internship or job, a course completed or a mentorship completed. Each contract states the result definitions,
  how they are verified, the rate, a cap, the schedule and the duration (§7.2 of the founding principles). Invoiced
  outside YTP until tax invoicing is settled; benefits inside YTP are M5a sponsored grants under a partner agreement.
- **Verified results (W3):** a result is billable only if YTP can verify it:
  - **Placement:** the employer marks the application `selected` **and the participant confirms they started**.
    Neither side alone counts. This needs a small new build (§6).
  - **Completion:** from records YTP already keeps: an M7 mentorship completed; an M8 course completed (with M8).
  - Funders see **counts only**, under §6.8 (small cells suppressed); never names or individual histories unless the
    participant's programme link and the §6 controls allow it.
- **Can start soonest:** a first contract using M7 programmes and M5a grants needs **no new software**; results
  payments need the verified-outcome build.
- **Rules:** partners never get platform-wide data; participant data only within §6 (scopes, permissions,
  assignments, an impact assessment before partner access goes live); paying never buys more access; conflicts of
  interest (§7.4) apply, notably to any IAZ contract.
- **Risks:** long sales cycles; dependence on a few large contracts (see §5); results definitions that invite gaming
  (hence two-sided confirmation and caps).

### Stream B — Employer pay-per-use, then subscriptions (priority 2)

- **Who pays:** organisations.
- **What stays free (W4):** a **free employer tier**: verify, post a basic number of opportunities, receive and manage
  applications. Verification itself is never charged for, because it is a safety step. Exact free limits are for the
  owner.
- **Pay-per-use first (W5):**
  - **Featured postings:** a posting shown first in listings and alerts for a period, always labelled "Featured",
    bought per posting.
  - **Credit packs** for reach beyond the free limits: extra invitations to apply and talent-profile openings (consent
    rules unchanged).
- **Subscriptions later (W5):** for frequent hirers and recruitment agencies, once pay-per-use shows who they are; this
  is what M5b becomes (Employer Premium, S1 to S14).
- **Organisation credits (W6):** organisations get their own credit balance, bought by an owner and spent by members
  with permission, so a recruiter's personal credits never mix with the organisation's. Needs an M4 credits extension.
- **Builds on:** M3, M4, M5a. **Needs:** featured postings; organisation credits; the first credit-spending feature; a
  real payment provider.
- **Risks:** charging before there is an audience; candidate reach must never exceed what consent allows.

### Stream C — Recruitment services (priority 2, alongside Stream B)

- **Who pays:** employers (and institutions running internship or placement schemes).
- **What they get:** staff-run services: shortlisting support, screening coordination, recruitment campaigns,
  employer-specific talent searches, internship programme administration.
- **Pricing (W7):** per campaign first; placement fees later and only with care. Candidates are never charged (M3 D3).
- **Rules:** staff work only with applications made to that employer and candidates who consented to discovery; no
  private data is passed on; staff access follows §6.5 and is audited.
- **Needs:** mostly commercial; staff tools only through a later plan.

### Stream D — Learning Centre (priority 3)

- **What stays free (W8):** a **core learning** catalogue (employability, CV, interview and work-readiness basics), as
  the founding rules require.
- **Model, in order (W9):**
  1. **Hosting partners' content:** training providers and institutions pay to deliver their programmes and courses on
     YTP (a hosting or licence fee). Miotech does not need to produce content to earn from learning.
  2. **Sponsored learning:** an organisation pays so named learners take a course free (through grants or sponsored
     credits).
  3. **Certificates** only for courses with a meaningful assessment, with a way to verify them.
  4. **Corporate training packages** for organisations' own staff.
  5. **Miotech's own paid courses** only once demand is shown.
- **Trainer revenue sharing (W10):** later, under §7.3 (written terms, caps, duration, audit rights). Paying trainers
  is a payout and needs the same real-money gate as M6. Start with hosting fees, which need no payouts.
- **Needs:** the M8 plan settles the free and paid split, hosting, certificates and their verification, and the
  entitlement hooks. This is why this plan comes before M8.

### Stream E — Individual credits for career and AI tools (priority 4)

The old "Individual Premium" and "AI Career Assistant" streams are merged.

- **Who pays:** individuals, voluntarily, in **small one-off purchases** (mobile money suits small amounts); more often a
  sponsor pays for them.
- **What they get:** pay-per-use tools, for example a CV review, CV tailoring to a job, a cover letter, an interview
  practice session, a skills-gap analysis (most come with M9; some non-AI tools could come earlier).
- **Pricing (W11):** **YTP Credits per action**, with a small free monthly allowance set through the entitlements
  service. No unlimited AI under a flat fee; each action's credit price covers its provider cost with a margin; a
  monthly platform spending ceiling and usage reports.
- **Sponsored credits (W12):** the main route: institutions buy credits or grants for their participants (Stream A).
- **Subscription later (W11):** an Individual Premium subscription only if users ask for one; it stays defined and
  unpublished in M5b (S1).
- **Never sold (W13): no "pay to be seen":** no paid boosting in employer searches, no paid priority in applications,
  no paid badges employers see. Paying never changes how employers treat a candidate.
- **Needs:** the first credit-spending feature; M9 and AI provider approval (D-013); a privacy review of sending CV
  content to a provider.

### Mentorship (no stream)

Mentorship stays free for mentees and unpaid through YTP (W14). Organisations pay only for **programme delivery** under
Stream A, which is a service to the organisation, not paid mentorship.

## 4. Parked streams

Formally parked (W15): **no planning or building effort** until their conditions are met. Their rules are kept so a
later plan starts from them.

| Stream | Condition to unpark | Rules already set |
|---|---|---|
| **Skills Marketplace commission** | Stakeholder engagement (D-144); the real-money gate (holding customer money, payouts) | `M6_PLAN` v1.2: 10% of completed transactions |
| **Sponsored content and advertising** | A substantial active audience; a content policy and legal review | Relevant career and learning content only; always labelled "Sponsored"; no third-party ad networks or tracking; no targeting on personal data without a lawful basis; an exclusion list (for example gambling, high-cost lending, alcohol) |
| **Labour-market insights** | The §6.8 minimum group size decided; an impact assessment; enough data for safe reports | Aggregated and anonymised only; differencing protection; each report type reviewed; never identifiable profiles or application histories; declined or withdrawn choices never revealed |
| **Institutional software licensing** | The IP chain-of-title review (founding principles §8); a business decision on multi-tenancy or separate deployments | A separate business, not roadmap scope |

## 5. Customer concentration limit

**Recommendation (W16):** a target that **no single customer provides more than a set share of YTP's revenue** (the
owner sets it; one third is suggested), measured over a rolling twelve months and reviewed each quarter. When a
customer approaches the limit, the response is to win more customers, not to refuse work. This puts founding principle
§3.3 ("no organisation should become indispensable") into financial terms, since early institutional contracts may be
large. Contracts must also never make a customer's withdrawal harm participants (§3.15).

## 6. Small builds this plan implies

Each needs its own approved plan; none changes milestone scope. Recommended to plan **with or just before M8** (W19):

| Build | Why | Where |
|---|---|---|
| **Verified outcomes** | Results payments (W3): the participant confirms they started after the employer marks `selected`; completions from M7 (and M8) records; counts-only results report for a partner agreement under §6.8 | M3 applications, M5a partner agreements |
| **Organisation credit balances** | Employer credit packs (W6) | M4 credits ledger |
| **First credit-spending feature** | Nothing spends credits yet; a shared, audited "spend" path for any feature | M4 credits, M5a entitlements |
| **Featured postings** | Employer pay-per-use (W5) | M3 |

M5b (subscriptions) is **narrowed** to subscriptions for frequent hirers and the unpublished individual plan, and is
built only once a real payment provider is chosen.

## 7. Pricing principles

1. **Who carries the cost:** institutions carry programme costs, employers carry recruitment costs, individuals pay
   only for optional extras, often through a sponsor.
2. **Pay for value delivered:** results payments for institutions, pay-per-use for employers and individuals;
   subscriptions only where use is regular.
3. **Records:** ZMW, integer minor units, versioned prices, two-person price changes, 30 days' notice before a new price
   applies to an existing subscriber (M5 S8).
4. **Free tiers first:** every paid product has a useful free tier; free defaults live in the entitlements catalogue
   and change only by migration (D-139), so they pass the D-085 gates.
5. **Discounts and sponsorship** are recorded grants or sponsored credits (M5a), never ad-hoc free accounts.
6. **Usage costs** (AI, bulk messaging) are always priced per use in credits.
7. **Prices are set by the product owner** from market research and conversations with likely customers; development
   uses clearly marked test prices only. **This plan proposes no amounts** (W17).
8. **Transparency:** inclusions, prices, renewal and cancellation terms shown before payment; featured and sponsored
   items labelled.

## 8. Phasing

| Phase | What | Software | Main preconditions |
|---|---|---|---|
| **0. Groundwork (now)** | Market and price research with likely customers; payment provider choice; legal and tax set-up; **first institutional contracts** (base fee) using M7 programmes and M5a grants; recruitment-service contracts | None | Terms of service and refund policy; VAT and ZRA advice; a contract template with result definitions; impact assessment for partner access; conflicts register (§7.4) |
| **1. Results and pay-per-use** | Results payments; featured postings; employer credit packs | The four small builds (§6) | Real-money launch gate for employer purchases; prices set |
| **2. Learning** | Free core learning; hosted partner content; sponsored learning; certificates | M8 | Content licences; certificate policy |
| **3. Individual credits and AI** | Pay-per-use career and AI tools, mostly sponsored | M9 | AI provider approval; privacy review |
| **4. Subscriptions** | Employer subscriptions for frequent hirers; Individual Premium only if asked for | M5b (narrowed) | Real provider; evidence from pay-per-use |
| **Parked** | Marketplace, advertising, insights, licensing | Separate plans later | §4 conditions |

## 9. How this connects to the roadmap (unchanged)

| Stream | Milestone | Effect on its plan |
|---|---|---|
| A Institutional programmes | M7 (built), M3, M8, M5a | Commercial now; verified outcomes as a small build |
| B Employer pay-per-use and subscriptions | M3, M4, M5b | Featured postings and organisation credits as small builds; M5b narrowed |
| C Recruitment services | M3 | Commercial; staff tools only through a later plan |
| D Learning | **M8** | The M8 plan includes free core learning, hosting, sponsored learning, certificates and entitlement hooks |
| E Individual credits | M4, M9 | The M9 plan uses credits per action with a free allowance |
| Parked streams | M6, M10 and separate plans | Unchanged until unparked |

## 10. Decisions for the product owner (recommended option first)

| # | Question | Recommended | Alternative |
|---|---|---|---|
| **W1** | Order of paying customers | Institutions, then employers; individuals voluntary | Employers first |
| **W2** | Institutional pricing | Base fee plus a payment per verified result, with definitions, caps and duration in each contract | Flat platform fee only |
| **W3** | What counts as a verified placement | Employer marks `selected` **and** the participant confirms they started; funders see counts only | Employer's word alone |
| **W4** | Free employer tier | Yes: verify, post a basic number of opportunities, manage applications; verification never charged | Paid posting for everyone |
| **W5** | Employer products | Pay-per-use first (featured postings, credit packs); subscriptions later for frequent hirers | Subscriptions first |
| **W6** | Organisation credits | Yes: an organisation balance, bought by an owner, spent by permitted members | Personal credits only |
| **W7** | Recruitment service pricing | Per campaign first; placement fees later with care | Placement fees first |
| **W8** | Free core learning in M8 | Yes: employability and work-readiness basics | All learning paid |
| **W9** | Learning model | Host partners' content first, then sponsored learning and certificates; own paid courses only on demand | Produce paid courses first |
| **W10** | Trainer revenue sharing | Later, under §7.3; start with hosting fees | From the start |
| **W11** | Individuals | Credits per action with a small free allowance and a spending ceiling; Premium subscription only if asked for | Premium subscription first |
| **W12** | Sponsored credits | Yes, the main route for individuals | Not offered |
| **W13** | "Pay to be seen" | Never | Allow paid profile boosting |
| **W14** | Mentorship | No paid mentorship; organisations pay only for programme delivery | Paid mentorship |
| **W15** | Marketplace, advertising, insights, licensing | Formally parked until their conditions are met | Plan them now |
| **W16** | Customer concentration | No single customer above a share set by the owner (one third suggested), rolling twelve months, reviewed quarterly | No limit |
| **W17** | Prices | Set by the owner after research; no amounts in this plan | Developers propose prices |
| **W18** | Where results and revenue are reported | Inside YTP for counts (staff report per partner agreement); money and invoices outside YTP until tax invoicing is settled | Invoices in YTP now |
| **W19** | Order of work | Phase 0 now; the four small builds planned with or just before M8; M5b once a real provider is chosen | M5b first |

## 11. Questions for legal, tax and accounting advice

- Terms of service for paid products, the refund policy (M5 S11) and consumer-protection duties in Zambia.
- VAT registration, tax invoices and ZRA requirements (F11); tax treatment of institutional contracts, results payments
  and any payments to partners (founding principles §7.5).
- Payment provider and mobile-money licensing; whether Miotech may hold customer money (M6, trainer payouts).
- The lawful basis for each paid processing activity: results reporting to funders, AI processing of CVs, any future
  labour-market reports (Data Protection Act, 2021; founding principles §9).
- Whether results payments tied to placements raise any employment-agency or recruitment licensing duty.
- Advertising to audiences that may include minors (the age policy is still open, D-035).
- Conflicts of interest for any contract with IAZ (founding principles §7.4).

## 12. Next steps

1. The product owner reviews this draft and decides W1 to W19 (or changes them).
2. Once approved, it is recorded in `DECISIONS_LOG.md`; the M8 plan is drafted using W8 to W10, and the four small
   builds (§6) are planned for approval.
3. Phase 0 groundwork (research, provider, legal and tax, first contracts) is commercial work outside the codebase.
