# M4.8 Plan: Packages and Prices Screen

**Status:** Accepted with the recommended choices P1 to P6 (D-124, 2026-12-07); built and tested (D-125). No standing approval:
work stops before `400500` is applied to `ytp`. D-116 covered only M4.1 to M4.7, so this stage needs its own approval, and the
migration on `ytp` follows the D-085 staged gates (inspection, backup approval, file-named approval).
**Owner:** Miotech IT Solutions (D-083).
**Why now:** the M4 report (D-123) listed "prices are set by a developer; there is no price screen" as a
known limit. On 2026-12-07 the product owner asked for this screen to be planned first, **before M3.9**
(which had been due straight after M4.7). That change of order will be recorded as the owner's decision.

## 0. Fixed rules (kept, not reopened)

| Rule | Source |
|---|---|
| One fixed price per package and currency (ZMW for Zambia, USD elsewhere); never converted | F2, D-120 |
| A price is never edited or deleted: a new price ends the old one; each payment keeps the price id it was charged | D-120, database guard |
| A payment already started keeps its price, whatever changes later | D-120 |
| Money in integer minor units; currency only ZMW or USD | D-012 |
| Two-person control for anything that changes money or credits | F7, D-121 |
| Packages are shown to buyers only when the payments switch is on (off on `ytp`) | F10 |
| `ytp:credit-packages-test` stays local/testing only | D-120 |

## 1. Readiness inspection (done 2026-12-07, read-only)

- `credit_packages` (code, name, credits > 0, active) and `credit_package_prices` (currency, amount > 0,
  valid_from, valid_until, set_by) exist since `400300`. The guard already refuses edits and deletes of
  prices, except ending a current one; at most one current price per package and currency.
- `CreditPrices::set()` ends the current price and creates the new one under a package lock. The new
  screen reuses it; no second way of setting prices is added.
- The buyer list (`GET credits/packages`) shows active packages that have a price in the chosen
  currency. Nothing about it changes.
- The finance area already has the request → approve pattern (`credit_requests`, `CreditRequests`,
  "Requests to approve" page). Price changes follow the same pattern.

## 2. What the stage delivers

**A. API**

| Route (under `admin/finance`) | Permission | What it does |
|---|---|---|
| `GET packages` | `credits.prices.manage` or `credits.view_all` | All packages, on sale or not, with current ZMW and USD prices, price per credit, and full price history (who set each price and when) |
| `POST price-requests` | `credits.prices.manage` | Proposes one change (below), with a note of at least 10 characters |
| `POST price-requests/{id}/cancel` | `credits.prices.manage` | The requester cancels their own open request |
| `POST price-requests/{id}/{approve\|reject}` | `finance.approve` | Someone other than the requester decides; approval applies the change at once |
| `POST packages/{id}/withdraw` | `credits.prices.manage` | Takes a package off sale at once, one person, with a note (see C4) |

Kinds of request:
1. **New package:** code, name, number of credits, kwacha price and dollar price (both required, so a
   new package is sellable in both currencies). It starts **off sale** unless the request says
   "put on sale when approved".
2. **Change:** a new name, a new kwacha price, a new dollar price (any of them, at least one), or putting
   a withdrawn package back on sale.

The number of credits in a package never changes once the package exists: to sell a different number,
create a new package and withdraw the old one. This keeps "Test pack: 50 credits" meaning 50 in every
payment ever made.

**B. Data (migration `400500`, one new table, RBAC sync)**

`credit_price_requests`: kind (`new_package`, `change`), package (empty for a new package until
approved), proposed code, name, credits, ZMW amount, USD amount, put on sale (yes/no), note, status
(`requested`, `approved`, `rejected`, `cancelled`), requested by, decided by, decided at, decision
note, the current price ids the request was based on, and the price ids created on approval.
Database guards, as in `credit_requests`: two different people (except cancelling), amounts > 0 and
below a fixed ceiling (10,000,000 minor units), only ZMW/USD, a decided request never changes, never deleted. The
everyday limits (section 5, P4) are checked by the API from config.

New permission `credits.prices.manage`, given to `finance_officer` and `super_admin` by the role sync.

**C. Behaviour**

1. **No lost updates:** a request records the current prices it was made against. If someone else's
   change was approved in between, approval is refused with "The prices have changed since this request
   was made; make a new request".
2. **Approval** runs in one transaction: lock the package, check (C1), create the package or call
   `CreditPrices::set()` for each changed currency (`set_by` = the approver), update name or on-sale, mark
   the request approved with the new price ids.
3. **Audit:** `finance.price_change_requested`, `…_approved`, `…_rejected`, `…_cancelled`,
   `finance.package_withdrawn`, with old and new amounts.
4. **Withdrawing is an emergency stop:** one person, immediate, with a note, because stopping sales of a
   wrong price must not wait for a second person. Putting a package back on sale needs two people.
5. **Payments already started** at an old price keep it and deliver the credits of their own snapshot.

**D. Web (YTP Administration → Finance)**

- **Packages and prices** page (new item in the finance navigation): table of packages (name, credits,
  kwacha, dollars, price per credit in each currency, on sale or not); each package opens its price
  history.
- **Propose a change** and **New package** forms. Before sending, the form shows old → new for each
  amount, and a clear warning if a price goes up or down by more than half.
- **Withdraw from sale** button with a note and a confirmation.
- **Requests to approve** gains price requests; decision buttons only on someone else's request (the API
  says `you_requested`), and the requester can cancel their own.
- Accessibility as before: axe on every new screen, 44 px targets at 390 px.

**E. Tests**

- API: permissions (the M4 route-table security suite covers the new routes automatically); two people;
  own request refused; stale request refused (C1); credits never change; withdrawal and putting back on
  sale; buyer list shows the new price straight after approval and a started payment keeps the old one;
  limits; database guards when the API is bypassed; audit entries.
- One concurrency test (as in M4.7): two approvals of different requests for the same package at the
  same moment; exactly one wins and the other is refused as stale.
- Web unit tests for the forms and labels. Browser test: officer A proposes a new kwacha price, officer B
  approves, the buyer sees it; withdraw hides the package from buyers.
- Full regression (`check-stack.ps1 -E2E`) at the end.

**F. Documentation:** `FINANCE_OPERATIONS.md` (new section "Packages and prices", known limit removed),
D-124 (owner's order decision and plan acceptance), D-125 (implementation record), roadmap line.

## 3. Not in this stage

- Prices that start at a future date (approval applies at once).
- Discounts, promotion codes, taxes on the price, currencies other than ZMW and USD.
- Choosing which YTP services cost credits (a separate decision, listed in the M4 report).
- Showing prices to visitors who are not signed in (F3: no public prices).

## 4. Size and order

About one working session: migration and API, then web, then tests and regression. `400500` reaches
`ytp_e2e` with the browser-test run (after a backup) and `ytp` only through the D-085 gates. One report at
the end if you give a standing approval for M4.8 (as D-116), otherwise a stop after the plan acceptance
and before the `ytp` migration. After M4.8: the M3.9 plan.

## 5. Choices for the owner (recommended option first)

| # | Choice | Recommended | Alternatives |
|---|---|---|---|
| P1 | Who approves a price change | Any second person with `finance.approve` (Finance Officer or Super Administrator), never the requester | Only a Super Administrator approves prices |
| P2 | Taking a package off sale | One person, immediately, with a note (emergency stop); back on sale needs two | Two people for both |
| P3 | Number of credits in a package | Fixed once created; new package for a new number | Editable with two people (history keeps old credits in payment snapshots, but package names would mislead) |
| P4 | Price limits (API and form) | K1.00 to K100,000.00; US$0.50 to US$5,000.00, checked by the API and changeable in config by a developer | No limits beyond "more than zero" |
| P5 | New packages start | Off sale, unless the request asks to put it on sale when approved | Always on sale when approved |
| P6 | Approval | Takes effect at once | Choose a start date (adds scheduling; not recommended now) |
