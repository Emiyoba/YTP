import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M4.8 acceptance in the browser (M4_8_PLAN §2E, D-124), on the isolated database with the payment
 * features on. Officer A proposes a new package (on sale when approved) and officer B approves it; the
 * buyer sees it. Officer A proposes a new kwacha price (the form shows old → new and warns about a big
 * change), B approves, and the buyer sees the new price at once. A takes the package off sale and the
 * buyer no longer sees it. The test packages (test-50, test-120) are never touched, so the M4 spec keeps
 * its prices. Accessibility: axe on every new screen and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m4-8-prices");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };

type Account = { email: string; password: string };

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

async function smallTargets(page: Page): Promise<string[]> {
  return page.locator("main").evaluate((main) =>
    Array.from(main.querySelectorAll<HTMLElement>("a, button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio])"))
      .filter((el) => el.offsetParent !== null && !el.closest("table, p, dd, li > span"))
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

async function apiCall(page: Page, method: "GET" | "PUT", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

/** Officer B approves the open price request that mentions `text`. */
async function approveAs(browser: Browser, officer: Account, text: string) {
  const b = await signedIn(browser, officer, /\/app\//);
  await b.goto("/app/admin/finance/requests");
  await expect(b.getByRole("heading", { name: /Packages and prices/, level: 2 })).toBeVisible();
  const item = b.getByRole("listitem").filter({ hasText: text }).filter({ has: b.getByRole("form", { name: "Approve" }) });
  const approve = item.getByRole("form", { name: "Approve" });
  await approve.getByRole("textbox", { name: "Note" }).fill("Checked against the owner's price list (e2e).");
  await approve.getByRole("button", { name: "Approve", exact: true }).click();
  await expect(approve.getByText("Approved. The change applies now.")).toBeVisible();
  return b;
}

/** What the buyer is offered in kwacha. */
async function buyerOffer(browser: Browser, buyer: Account) {
  const page = await signedIn(browser, buyer, /\/app\/talent$/);
  await page.goto("/app/talent/wallet/buy");
  const form = page.getByRole("form", { name: "Buy a credit package" });
  await form.getByLabel("Country you are paying from").selectOption("ZM");
  await expect(form.getByRole("radio").first()).toBeVisible();
  return { page, form };
}

test.describe.serial("M4.8: packages and prices", () => {
  let code = "";
  let name = "";
  let buyer: Account;
  let officerA: Account;
  let officerB: Account;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const { runId } = loadState();
    code = `e2e-${runId}`.toLowerCase().slice(0, 40);
    name = `E2E pack ${runId}`;
    const made: Record<string, Account> = {};
    for (const [label, types] of [["pricebuyer", ["youth"]], ["priceone", ["client"]], ["pricetwo", ["client"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...types]);
      await page.context().close();
    }
    ({ pricebuyer: buyer, priceone: officerA, pricetwo: officerB } = made);

    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const account of [officerA, officerB]) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "finance_officer"] })).status()).toBe(200);
    }
    await su.context().close();
  });

  test("a new package needs a second officer and then buyers see it", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin/finance");
    await a.getByRole("navigation", { name: "Finance" }).getByRole("link", { name: "Packages and prices" }).click();
    await expect(a.getByRole("heading", { name: "Packages and prices", level: 1 })).toBeVisible();
    await expect(a.getByRole("cell", { name: /Test pack: 50 credits/ })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "packages and prices");

    const form = a.getByRole("form", { name: "Create a package for approval" });
    await form.getByRole("textbox", { name: "Code" }).fill(code);
    await form.getByRole("textbox", { name: "Name shown to buyers" }).fill(name);
    await form.getByRole("textbox", { name: "Number of credits" }).fill("25");
    await form.getByRole("textbox", { name: "Kwacha price, K" }).fill("30");
    await form.getByRole("textbox", { name: "Dollar price, US$" }).fill("2");
    await form.getByRole("checkbox", { name: /Put on sale when approved/ }).check();
    await form.getByRole("textbox", { name: "Reason for the request" }).fill("New starter package from the owner (e2e).");
    await form.getByRole("button", { name: "Send for approval" }).click();
    await expect(form.getByText("Request saved. Another finance staff member must approve it before the package exists.")).toBeVisible();

    // The requester cannot approve their own request.
    await a.goto("/app/admin/finance/requests");
    const mine = a.getByRole("listitem").filter({ hasText: code }).filter({ has: a.getByRole("button", { name: "Cancel my request" }) });
    await expect(mine).toBeVisible();
    await expect(mine.getByRole("form", { name: "Approve" })).toHaveCount(0);
    await a.context().close();

    const b = await approveAs(browser, officerB, code);
    await b.screenshot({ path: path.join(EVIDENCE, "1-new-package-approved.png"), fullPage: true });
    await b.context().close();

    const { page, form: buy } = await buyerOffer(browser, buyer);
    await expect(buy.getByRole("radio", { name: new RegExp(name) })).toBeVisible();
    await expect(buy.getByRole("radio", { name: new RegExp(`${name}.*K30\.00`) })).toBeVisible();
    await page.context().close();
  });

  test("a new price shows old → new, applies once approved, and taking off sale hides the package", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin/finance/packages");
    await a.getByRole("link", { name }).click();
    await expect(a.getByRole("heading", { name, level: 1 })).toBeVisible();
    await expect(a.getByRole("heading", { name: "Price history" })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "a package");

    const change = a.getByRole("form", { name: `Propose a change to ${name}` });
    await change.getByRole("textbox", { name: "New kwacha price, K (optional)" }).fill("55");
    await expect(change.getByText("K30.00 → K55.00")).toBeVisible();
    await expect(change.getByText(/more than half again the current price \(83% higher\)/)).toBeVisible();
    await change.getByRole("textbox", { name: "Reason for the request" }).fill("Owner's new kwacha price (e2e).");
    await change.getByRole("button", { name: "Send for approval" }).click();
    await expect(change.getByText(/Request saved/)).toBeVisible();
    await a.context().close();

    const b = await approveAs(browser, officerB, code);
    await b.context().close();

    const offer = await buyerOffer(browser, buyer);
    await expect(offer.form.getByRole("radio", { name: new RegExp(name) })).toBeVisible();
    await expect(offer.form.getByRole("radio", { name: new RegExp(`${name}.*K55\.00`) })).toBeVisible();
    await expect(offer.form.getByRole("radio", { name: new RegExp(`${name}.*K30\.00`) })).toHaveCount(0);
    await offer.page.context().close();

    // Emergency stop: one person, at once.
    const a2 = await signedIn(browser, officerA, /\/app\//);
    await a2.goto("/app/admin/finance/packages");
    await a2.getByRole("link", { name }).click();
    await expect(a2.getByRole("heading", { name, level: 1 })).toBeVisible();
    await expect(a2.getByRole("table", { name: /Every price this package has had/ }).getByRole("cell", { name: "K55.00", exact: true })).toBeVisible();
    const stop = a2.getByRole("form", { name: "Take off sale now" });
    await stop.getByRole("textbox", { name: "Why it is taken off sale" }).fill("Stopping sales of the test package (e2e).");
    await stop.getByRole("button", { name: "Take off sale" }).click();
    await expect(stop.getByText("Tick the box to confirm.")).toBeVisible();
    await stop.getByRole("checkbox", { name: /buyers stop seeing this package at once/ }).check();
    await stop.getByRole("button", { name: "Take off sale" }).click();
    await expect(a2.getByText("No, buyers cannot see it")).toBeVisible();
    await a2.screenshot({ path: path.join(EVIDENCE, "2-taken-off-sale.png"), fullPage: true });

    await a2.setViewportSize(MOBILE);
    for (const target of ["/app/admin/finance/packages", new URL(a2.url()).pathname, "/app/admin/finance/requests"]) {
      await a2.goto(target);
      await expect(a2.locator("main h1")).toBeVisible();
      expect(await smallTargets(a2), `small targets on ${target}`).toEqual([]);
    }
    await a2.context().close();

    const after = await buyerOffer(browser, buyer);
    await expect(after.form.getByRole("radio", { name: new RegExp(name) })).toHaveCount(0);
    await after.page.context().close();
  });
});
