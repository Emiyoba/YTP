import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, openNavGroups, registerVerifiedUser } from "./support";

/**
 * M4.6 acceptance in the browser (M4_PLAN §M4.6, D-122), on the isolated database with the payment
 * features on and the test payment gateway. A young person buys credits in kwacha (US dollars are
 * offered for another country), sees "Successful" only after the API confirms it, and the credits
 * arrive. Two finance officers refund the payment (one requests, the other approves) and award credits
 * the same way; reconciliation runs. Accessibility: axe on every screen and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m4-payments");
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

/** Reloads the wallet until the balance shows (delivery runs on the queue a moment after success). */
async function expectBalance(page: Page, credits: number) {
  await expect(async () => {
    await page.goto("/app/talent/wallet");
    await expect(page.getByText(`${credits} ${credits === 1 ? "credit" : "credits"}`, { exact: true })).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout: 60_000 });
}

test.describe.serial("M4: credits and payments", () => {
  let youth: Account;
  let officerA: Account;
  let officerB: Account;
  let paymentPath = "";

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const [label, types] of [["payyouth", ["youth"]], ["finone", ["client"]], ["fintwo", ["client"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...types]);
      await page.context().close();
    }
    ({ payyouth: youth, finone: officerA, fintwo: officerB } = made);

    // The YTP Finance Officer is a staff role, assigned only by a super administrator.
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const account of [officerA, officerB]) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "finance_officer"] })).status()).toBe(200);
    }
    await su.context().close();
  });

  test("a young person buys credits in kwacha and sees success only after it is confirmed", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await openNavGroups(page.getByRole("complementary"));
    await page.getByRole("complementary").getByRole("link", { name: /Credits and payments/ }).click();
    await expect(page.getByRole("heading", { name: "Credits and payments", level: 1 })).toBeVisible();
    await expect(page.getByText("0 credits", { exact: true })).toBeVisible();
    await expect(page.getByText(/They are not money/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "the wallet");

    await page.getByRole("link", { name: "Buy credits" }).click();
    const form = page.getByRole("form", { name: "Buy a credit package" });
    await expect(form.getByText("Choose your country to see prices.")).toBeVisible();

    // Another country is offered US dollars; Zambia is offered kwacha. Fixed prices, no conversion.
    await form.getByLabel("Country you are paying from").selectOption("KE");
    await expect(form.getByText("US$3.00")).toBeVisible();
    await form.getByLabel("Country you are paying from").selectOption("ZM");
    await expect(form.getByText("K50.00")).toBeVisible();
    await expect(form.getByText("K100.00")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "buying credits");

    await form.getByRole("radio", { name: /Test pack: 50 credits/ }).check();
    await form.getByRole("button", { name: "Continue to payment" }).click();
    await expect(form.getByText("Confirm that you understand credits are non-refundable.")).toBeVisible();
    await form.getByRole("checkbox", { name: /I understand that credits are not money/ }).check();
    await form.getByRole("button", { name: "Continue to payment" }).click();

    await expect(page).toHaveURL(/\/app\/talent\/wallet\/payments\/[0-9a-f-]{36}$/);
    paymentPath = new URL(page.url()).pathname;
    const status = page.getByRole("region", { name: "Status" });
    await expect(status.getByText("K50.00")).toBeVisible();
    // "Successful" appears only once the API has confirmed the payment with the provider.
    if (await status.getByText("Being verified", { exact: true }).isVisible()) {
      await expect(page.getByText("Successful", { exact: true })).toHaveCount(0);
      await page.getByRole("button", { name: "Check again" }).click();
    }
    await expect(status.getByText("Successful", { exact: true })).toBeVisible({ timeout: 30_000 });
    await expect(status.getByText("The payment was successful.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "the payment status");
    await page.screenshot({ path: path.join(EVIDENCE, "1-payment-successful.png"), fullPage: true });

    await expectBalance(page, 50);
    await expect(page.getByRole("cell", { name: "Purchase", exact: true })).toBeVisible();
    await expect(page.getByRole("cell", { name: "+50", exact: true })).toBeVisible();
    await expect(page.getByRole("link", { name: /Test pack: 50 credits/ })).toBeVisible();

    await page.setViewportSize(MOBILE);
    for (const target of ["/app/talent/wallet", "/app/talent/wallet/buy", paymentPath]) {
      await page.goto(target);
      await expect(page.locator("main h1")).toBeVisible();
      expect(await smallTargets(page), `small targets on ${target}`).toEqual([]);
    }
    await page.screenshot({ path: path.join(EVIDENCE, "2-wallet-mobile.png"), fullPage: true });
    await page.context().close();
  });

  test("a refund needs a second finance officer and takes the credits back", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin");
    await a.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Finance/ }).click();
    await expect(a.getByRole("heading", { name: "Finance", level: 1 })).toBeVisible();
    await a.getByLabel("Reference, email or name").fill(youth.email);
    await a.getByRole("button", { name: "Search" }).click();
    await expect(a.getByRole("cell", { name: "K50.00" })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "finance search");
    await a.getByRole("table").getByRole("link").first().click();
    await expect(a.getByText("Credits delivered")).toBeVisible();
    await expectNoSeriousA11yIssues(a, "the finance payment detail");

    const request = a.getByRole("form", { name: "Request a refund" });
    await request.getByLabel("Reason").selectOption("double_charge");
    await request.getByLabel("Note").fill("Charged twice for the same order (e2e).");
    await request.getByRole("button", { name: "Request refund" }).click();
    await expect(request.getByText("Refund requested. Another finance staff member must approve it.")).toBeVisible();

    await a.goto("/app/admin/finance/requests");
    await expect(a.getByText("You made this request, so someone else must decide it.")).toBeVisible();
    await expect(a.getByRole("form", { name: "Approve" })).toHaveCount(0);
    await a.context().close();

    const b = await signedIn(browser, officerB, /\/app\//);
    await b.goto("/app/admin/finance/requests");
    await expectNoSeriousA11yIssues(b, "requests to approve");
    const approve = b.getByRole("form", { name: "Approve" }).first();
    await approve.getByLabel("Note").fill("Two charges on the provider statement.");
    await approve.getByRole("button", { name: "Approve and refund" }).click();
    await expect(approve.getByText("Approved and sent to the provider.")).toBeVisible();
    await b.screenshot({ path: path.join(EVIDENCE, "3-refund-approved.png"), fullPage: true });
    await b.context().close();

    const youthPage = await signedIn(browser, youth, /\/app\/talent$/);
    await expectBalance(youthPage, 0);
    await expect(youthPage.getByRole("cell", { name: "Reversal", exact: true })).toBeVisible();
    await expect(youthPage.getByRole("cell", { name: "−50" })).toBeVisible();
    await youthPage.context().close();
  });

  test("an award needs a second officer, and reconciliation runs clean", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin/finance");
    await a.getByLabel("Reference, email or name").fill(youth.email);
    await a.getByRole("button", { name: "Search" }).click();
    await a.getByRole("table").getByRole("link").first().click();
    await a.getByRole("link", { name: /Payyouth/ }).click();
    await expect(a.getByRole("heading", { name: /Credits: Payyouth/ })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "a person's credits");
    const form = a.getByRole("form", { name: "Request credits" });
    await form.getByLabel("Kind").selectOption("award");
    await form.getByLabel("Credits").fill("10");
    await form.getByLabel("Reason").fill("Graduate programme welcome award (e2e).");
    await form.getByRole("button", { name: "Request for approval" }).click();
    await expect(form.getByText("Request saved. Another finance staff member must approve it.")).toBeVisible();
    await a.context().close();

    const b = await signedIn(browser, officerB, /\/app\//);
    await b.goto("/app/admin/finance/requests");
    const approve = b.getByRole("form", { name: "Approve" }).first();
    await approve.getByLabel("Note").fill("Matches the programme list.");
    await approve.getByRole("button", { name: "Approve" }).click();
    await expect(approve.getByText("Approved. The credits have changed.")).toBeVisible();

    await b.goto("/app/admin/finance/reconciliation");
    await b.getByRole("button", { name: "Run reconciliation now" }).click();
    await expect(b.getByText("Reconciliation finished.")).toBeVisible();
    await expect(b.getByText(/Last run .* \(run by staff\)/)).toBeVisible();
    await expectNoSeriousA11yIssues(b, "reconciliation");
    await b.setViewportSize(MOBILE);
    for (const target of ["/app/admin/finance", "/app/admin/finance/requests", "/app/admin/finance/reconciliation"]) {
      await b.goto(target);
      await expect(b.locator("main h1")).toBeVisible();
      expect(await smallTargets(b), `small targets on ${target}`).toEqual([]);
    }
    await b.context().close();

    const youthPage = await signedIn(browser, youth, /\/app\/talent$/);
    await expectBalance(youthPage, 10);
    await expect(youthPage.getByRole("cell", { name: "Award", exact: true })).toBeVisible();
    await youthPage.context().close();
  });
});
