# M5a Plan: Entitlements Service and Partner Grants

**Status:** Accepted (D-139, 2026-12-08) with E1 to E10 as recommended; built (D-140) and accepted by the product owner (D-141); `500100` on `ytp` only after the D-085 gates. Revised before
approval with the five changes and the three additions the product owner asked for (§5). Migrations
reach `ytp` only through the D-085 gates (an approval naming the files).
**Owner:** Miotech IT Solutions (D-083).
**Source:** `M5_PLAN.md` (proposed, not approved, D-133) and the product owner's question of
2026-12-08 whether to skip M5. Recommended answer: split M5. **M5a** (this plan) builds the foundation
that M6 to M9 need now: the entitlements service and time-limited partner grants. **M5b** (later)
sells subscription plans through M4, once there are premium features worth paying for and a real
payment provider is approved.

## 0. What M5a is and is not

- **Is:** one central service every module asks "may this person or organisation use this feature,
  and how much?"; a catalogue of features with a free default for everyone; grants that give an
  account more (sponsored, complimentary or a staff correction), each time-limited, reasoned, approved
  by a second person and audited; partner agreements that one approval can cover a whole programme of
  organisations with; a way for an organisation at its limit to ask for more; a staff report showing
  where limits are reached and what each agreement produced; one real feature moved onto it as the
  pilot.
- **Is not:** plans, prices, checkout, renewals or anything paid (M5b); changes to M4 payments or
  credits; any new limit on core participation (a young person's profile, documents, CVs, applying,
  alerts and notifications stay free and unlimited as today); screens for partners themselves (staff
  send them the report).

## 1. Design (from `M5_PLAN.md` §M5.5 and §M5.8, without the subscription parts)

| Table | Purpose | Key rules |
|---|---|---|
| `entitlement_definitions` | feature catalogue: code, name, kind (`boolean` or `limit`), applies to person or organisation, free default, period for limits (`rolling_24h`, `day` or `month`) | code unique; set by migration (changing a free default is a migration, so it passes the D-085 gates) |
| `partner_agreements` | a signed agreement with a partner (IAZ, a sponsor, a programme): partner name, reference, starts and ends, what it covers (features and the value for each), the most organisations it may cover, a staff-only contact, notes, created by, approved by (a different person), cancelled at, by and why | reference unique; ends after it starts; approved before any grant uses it; never edited after approval (a change is a new agreement); cancelling revokes all its grants |
| `entitlement_grants` | what an account holds beyond the free default and why: source (`sponsored`, `complimentary`, `staff_correction`), value, starts and ends (at most 12 months, and never after its agreement ends), reason, partner agreement (required for `sponsored`), the request it answers (if any), requested by, approved by (a different person, or the agreement's approval, §1.2), revoked at, by and why | never edited; a change is a revocation plus a new grant; grants go with the account |
| `entitlement_requests` | an organisation asking for more (§1.1): organisation, feature, asked by, reason, value asked (optional), status (`open`, `granted`, `declined`, `withdrawn`), decided by, message to the organisation, resulting grant | at most one open request per organisation and feature; at most 3 per organisation and feature in 30 days; never deleted except with the organisation |
| `entitlement_refusals` | each time a limit refuses an account (for the report, §1.3): account, feature, limit at the time, when | append-only; at most one row per account and feature per hour; no young person's details |

**The service** (`Entitlements`): `can`, `limit`, `remaining` and `explain` (which grant decides and
until when). Each feature counts its own use from its own records (the pilot counts invitations); a
shared usage table and a `consume` step come with the first feature that has no record of its own
(§5 change 2). The service also records refusals (`refused`). The value is the best of the free
default and every current grant (approved, started, not ended, not revoked, and its agreement not
cancelled). Organisation grants apply only to that organisation, and not while it is suspended; a
person's grants never reach an organisation and the reverse. Decisions are read from the database on
each request (no cache in M5a). A test fails if any module reads grants directly instead of asking
the service.

**Pilot (S3 of `M5_PLAN.md`, without the paid plan):** employer invitations to apply (20 per
organisation in any rolling 24 hours today) read their limit from the service, with the period
`rolling_24h`, so the behaviour is exactly as today (no reset at midnight); a partner grant can raise
it for an agreed programme. Nothing else changes for anyone.

**When a grant ends or is revoked:** nothing already done is undone (invitations already sent stay
sent and valid); only new use above the lower limit is refused. If the limit is reached and a grant
ended in the last 30 days, the refusal says so ("Your partner allowance ended on …; your organisation
is back to 20 invitations in 24 hours").

**Before a grant ends:** the organisation's owners (or the person) get a YTP notice and an email 14 days
before and on the day it ends, naming the feature, the value they go back to and the date. A grant
followed by a new approved grant that starts by the end date sends no notice.

### 1.1 Asking for more

- **Where:** when an organisation member reaches a limit, the message offers "Ask YTP for a higher
  limit" (the invitation screen for the pilot); the organisation's entitlements section offers it too.
- **Who may ask:** any member who uses the feature (for the pilot, anyone who may invite); the owners
  get a YTP notice that a request was made and by whom.
- **What they give:** why they need more (required, up to 500 characters) and, if they wish, how many.
- **Staff:** open requests are listed on the Entitlements screen with a count on its link. A finance
  officer either **grants** (a grant request filled in from the request, which still needs a second
  person's approval, or a place in an existing partner agreement) or **declines** with a message.
- **The organisation is told** the outcome in YTP and by email: the new limit and until when, or the
  staff message. The member who asked may withdraw an open request.
- **Limits:** one open request per organisation and feature; at most 3 in 30 days.

### 1.2 Partner agreements and programme grants

- **One record per agreement:** partner, reference, dates, what it covers (for the pilot, for example,
  50 invitations in 24 hours), the most organisations it may cover, a staff-only contact. Created by a
  finance officer and **approved by a second person** with `finance.approve`.
- **One approval for the programme:** the approved agreement is the approval for its grants. Staff add
  organisations to it (one at a time or several at once); each gets a `sponsored` grant with the
  agreement's value, ending when the agreement ends (and never more than 12 months after it starts;
  a longer agreement needs its grants renewed). Adding stays within the agreement's limits: its
  features, its value, its number of organisations and its dates; anything beyond needs a new
  agreement. Each addition and removal is done by a finance officer with a reason and audited.
- **Removing** an organisation revokes its grant (with a reason; the 14-day notice does not apply, the
  organisation is told at once). **Cancelling** an agreement (by a second person) revokes all its
  grants and tells each organisation.
- `sponsored` grants always belong to an agreement; `complimentary` and `staff_correction` grants are
  individual and need their own second-person approval.

### 1.3 Usage report (staff)

Administration → Finance → Entitlements → Report, for `entitlements.view`; a chosen period (default
the last 30 days) and a CSV download:
- **Limits reached:** per feature, the organisations refused, how many times, and at what limit.
- **Requests:** made, granted, declined and withdrawn, with time to decide.
- **Per agreement:** organisations covered, and for the pilot the invitations they sent during the
  agreement, how many went beyond the free limit, and how many led to an application to the invited
  opportunity.
- **Organisations only:** the report names organisations and counts; never a young person.

### 1.4 Screens and permissions

**Staff screens** (Administration → Finance → Entitlements): the feature catalogue with free defaults
(read only); partner agreements (create, approve, add or remove organisations, cancel); individual
grants listed by source, searchable by organisation or person (request, approve or reject by a second
person, revoke with a reason); requests from organisations; the report. New permissions:
`entitlements.view` (finance officer, YTP administrator), `entitlements.grants.manage` (finance
officer); approving needs `finance.approve` and a different person; super administrator all.

**Organisations** see what they hold, from which agreement and until when, and their requests and
outcomes, read only, on the organisation page; the invitation screen keeps showing how many are left.
**A young person** sees an entitlements section in Settings only while they hold a grant (nothing on
the personal side is limited yet, so an empty section would only be clutter). Never another account's.

## 2. Stages (one report at the end)

| Stage | What |
|---|---|
| M5a.1 | Tables, guards, the service and its tests (free defaults, grants, the three periods, expiry, revocation, cancelled agreements, boundaries, suspension); refusals recorded |
| M5a.2 | The invitation-limit pilot through the service, behaving as today (rolling 24 hours, tested across midnight); the refusal naming an ended grant; the "no direct reads" test |
| M5a.3 | Partner agreements and programme grants, individual grants, two-person approval, revocation and cancellation, audit; staff screens |
| M5a.4 | Asking for more: the request from the limit message, staff decisions, notices to owners and the organisation, withdrawal, the request limits |
| M5a.5 | Read-only views (organisations always, a person only while holding a grant); the 14-day and end-day notices; the usage report and CSV; data download; documentation |
| M5a.6 | Browser tests (an organisation at its limit asks for more and is granted; an organisation added to a partner agreement gets the higher limit, then it ends), axe and 44 px at 390 px, the full regression |

## 3. Decisions (recommended option first)

| # | Decision | Recommended | Alternatives |
|---|---|---|---|
| E1 | Scope | M5a now (entitlements and grants); M5b (plans, checkout, renewals) when there is something to sell and a real provider | All of M5 now; skip M5 |
| E2 | Pilot feature | Employer invitations per day | None (infrastructure only); another limit |
| E3 | Longest grant | 12 months, renewable by a new approved grant | 6 months; no limit |
| E4 | Who approves grants | A second person with `finance.approve` | One person |
| E5 | IAZ and other partners | Nothing automatic; only documented, approved, time-limited agreements and grants | Standing partner access |
| E6 | Changing a free default | A migration (D-085 gates) | A two-person screen |
| E7 | Who may ask for more | Any member who uses the feature; owners told | Owners only |
| E8 | Adding an organisation to an approved agreement | One finance officer, within the agreement's limits, audited (the agreement had two-person approval) | A second approval for each organisation |
| E9 | Requests per organisation and feature | One open at a time, at most 3 in 30 days | No limit; 1 in 30 days |
| E10 | What the report shows | Organisations and counts, never a young person | Include invited people |

## 4. Gate

Plan → approved → built with tests → API, web and browser suites green → committed without trailers →
one report. Migrations reach `ytp` only after the D-085 gates.

## 5. Changes from the first proposal (product owner, 2026-12-08)

1. **Rolling 24 hours kept:** the pilot limit had no matching period (only day or month), so moving it
   would have reset at midnight and allowed 40 invitations within minutes. `rolling_24h` added.
2. **No shared usage table yet:** `entitlement_usage` and `consume` removed from M5a; the pilot counts
   its own rows. They are added with the first feature that needs them, designed against a real case.
3. **Notices before a grant ends:** 14 days before and on the day; the limit message names an ended grant.
4. **Personal section only when relevant:** shown to a young person only while they hold a grant.
5. **Ending and revoking spelt out:** nothing done is undone; only new use above the lower limit is
   refused.
6. **Asking for more (§1.1):** the limit message is no longer a dead end; requests show staff who needs
   more and why, which is the evidence for what M5b sells.
7. **Partner agreements and programme grants (§1.2):** one approved agreement covers a programme of
   organisations instead of one approval per grant; every sponsored grant traces to an agreement.
8. **Usage report (§1.3):** where limits are reached and what each agreement produced, so free defaults
   are changed on evidence and partners can be shown results. M5a grows from five stages to six.
