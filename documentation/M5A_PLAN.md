# M5a Plan: Entitlements Service and Partner Grants

**Status:** Proposed (2026-12-08), revised the same day with the five changes the product owner asked
for (§5), for the product owner's approval. Nothing is built until it is
approved; migrations reach `ytp` only through the D-085 gates (an approval naming the files).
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
  by a second person and audited; one real feature moved onto it as the pilot.
- **Is not:** plans, prices, checkout, renewals or anything paid (M5b); changes to M4 payments or
  credits; any new limit on core participation (a young person's profile, documents, CVs, applying,
  alerts and notifications stay free and unlimited as today).

## 1. Design (from `M5_PLAN.md` §M5.5 and §M5.8, without the subscription parts)

| Table | Purpose | Key rules |
|---|---|---|
| `entitlement_definitions` | feature catalogue: code, name, kind (`boolean` or `limit`), applies to person or organisation, free default, period for limits (`rolling_24h`, `day` or `month`) | code unique; set by migration (changing a free default is a migration, so it passes the D-085 gates) |
| `entitlement_grants` | what an account holds beyond the free default and why: source (`sponsored`, `complimentary`, `staff_correction`), value, starts and ends (at most 12 months), reason, partner agreement reference, requested by, approved by (a different person), revoked at, by and why | never edited; a change is a revocation plus a new grant; grants go with the account |

**The service** (`Entitlements`): `can`, `limit`, `remaining` and `explain` (which grant decides and
until when). Each feature counts its own use from its own records (the pilot counts invitations); a
shared usage table and a `consume` step come with the first feature that has no record of its own
(§5 change 2). The value is the best of the
free default and every current grant (approved, started, not ended, not revoked). Organisation grants
apply only to that organisation, and not while it is suspended; a person's grants never reach an
organisation and the reverse. Decisions are read from the database on each request (no cache in M5a).
A test fails if any module reads grants directly instead of asking the service.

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

**Staff screens** (Administration → Finance → Entitlements): the feature catalogue with free defaults
(read only); grants listed separately by source, searchable by organisation or person; request a grant
(recipient, feature, value, start and end, reason, agreement reference, type); approve or reject by a
second person with `finance.approve`; revoke with a reason. New permissions: `entitlements.view`
(finance officer, YTP administrator), `entitlements.grants.manage` (finance officer); super
administrator both.

**Organisations** see what they hold and until when, read only, on the organisation page; the
invitation screen keeps showing how many are left. **A young person** sees an entitlements section in
Settings only while they hold a grant (nothing on the personal side is limited yet, so an empty section
would only be clutter). Never another account's.

## 2. Stages (one report at the end)

| Stage | What |
|---|---|
| M5a.1 | Tables, guards, the service and its tests (free defaults, grants, the three periods, expiry, revocation, boundaries, suspension) |
| M5a.2 | The invitation-limit pilot through the service, behaving as today (rolling 24 hours, tested across midnight); the refusal naming an ended grant; the "no direct reads" test |
| M5a.3 | Grant requests, two-person approval, revocation, audit; staff screens |
| M5a.4 | Read-only views (organisations always, a person only while holding a grant); the 14-day and end-day notices; data download; documentation |
| M5a.5 | Browser test (a partner grant raises an organisation's limit, then expires), axe and 44 px at 390 px, the full regression |

## 3. Decisions (recommended option first)

| # | Decision | Recommended | Alternatives |
|---|---|---|---|
| E1 | Scope | M5a now (entitlements and grants); M5b (plans, checkout, renewals) when there is something to sell and a real provider | All of M5 now; skip M5 |
| E2 | Pilot feature | Employer invitations per day | None (infrastructure only); another limit |
| E3 | Longest grant | 12 months, renewable by a new approved grant | 6 months; no limit |
| E4 | Who approves grants | A second person with `finance.approve` | One person |
| E5 | IAZ and other partners | Nothing automatic; only documented, approved, time-limited grants | Standing partner access |
| E6 | Changing a free default | A migration (D-085 gates) | A two-person screen |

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
