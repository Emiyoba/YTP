import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M5a acceptance in the browser (M5A_PLAN §2, D-139), on the isolated database. An organisation member
 * asks YTP for more invitations; finance officer A answers with a grant and officer B approves it; the
 * organisation sees 40 with the reason and until when; A revokes it and the organisation is back to the
 * free 20 with the end named. Then A records a partner agreement, B approves it, A adds the
 * organisation and it sees 60 through the partner programme; A asks to cancel, B confirms, and the
 * organisation is back to 20. Accessibility: axe on every new screen and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m5a-allowances");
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
  return page.getByRole("main").evaluate((main) =>
    Array.from(main.querySelectorAll<HTMLElement>("button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
      .filter((el) => el.offsetParent !== null)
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

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

test.describe.serial("M5a: allowances", () => {
  let owner: Account;
  let officerA: Account;
  let officerB: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Ndola Nets ${stamp}`;
  const reference = `E2E-${stamp}`.toUpperCase();
  const allowances = () => `/app/employer/organisations/${orgId}/allowances`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["allowowner", "allowone", "allowtwo"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ allowowner: owner, allowone: officerA, allowtwo: officerB } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [officerA, ["client", "finance_officer"]], [officerB, ["client", "finance_officer"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email })).json()).data.id;
    await o.context().close();
  });

  test("an organisation asks, officer A grants, B approves, and A revokes", async ({ browser }) => {
    test.setTimeout(180_000);
    const o = await signedIn(browser, owner, /\/app\//);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}`);
    await o.getByRole("navigation", { name: /organisation/i }).getByRole("link", { name: "Allowances" }).click();
    await expect(o).toHaveURL(allowances());
    await expect(o.getByText("20 invitations in any 24 hours")).toBeVisible();
    await expect(o.getByText("The free limit for every organisation.")).toBeVisible();
    await expectNoSeriousA11yIssues(o, "organisation allowances");
    expect(await smallTargets(o)).toEqual([]);

    const ask = o.getByRole("form", { name: "Ask YTP for more invitations" });
    await ask.getByRole("textbox", { name: "Why does your organisation need more?" }).fill("Recruiting 40 net makers for the fishing season (e2e).");
    await ask.getByRole("textbox", { name: /How many invitations would you need/ }).fill("40");
    await ask.getByRole("button", { name: "Send the request" }).click();
    await expect(o.getByText(/A request is waiting for YTP/)).toBeVisible();
    await o.screenshot({ path: path.join(EVIDENCE, "1-asked-390.png"), fullPage: true });

    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin/finance");
    await a.getByRole("navigation", { name: "Finance" }).getByRole("link", { name: "Allowances" }).click();
    await expect(a.getByRole("heading", { name: "Allowances", level: 1 })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "staff allowances overview");
    const answer = a.getByRole("form", { name: `Grant the request from ${orgName}` });
    await expect(answer.getByRole("textbox", { name: "New limit (invitations)" })).toHaveValue("40");
    await answer.getByRole("textbox", { name: "Reason" }).fill("Season recruitment confirmed by phone (e2e).");
    await answer.getByRole("button", { name: "Request the grant" }).click();
    await expect(a.getByText(/Another finance staff member must approve it/)).toBeVisible();

    const b = await signedIn(browser, officerB, /\/app\//);
    await b.goto("/app/admin/finance/entitlements");
    const waiting = b.getByRole("article").filter({ hasText: orgName }).filter({ has: b.getByRole("form", { name: "Approve" }) });
    const approve = waiting.getByRole("form", { name: "Approve" });
    await approve.getByRole("textbox", { name: "Note" }).fill("Checked the request (e2e).");
    await approve.getByRole("button", { name: "Approve", exact: true }).click();
    await expect(approve.getByText(/Approved\. It applies now/)).toBeVisible();

    await o.reload();
    await expect(o.getByText("40 invitations in any 24 hours").first()).toBeVisible();
    await expect(o.getByText(/Raised from the free 20 given by YTP/)).toBeVisible();
    await expect(o.getByRole("listitem").filter({ hasText: "Granted" })).toBeVisible();
    await o.screenshot({ path: path.join(EVIDENCE, "2-granted-390.png"), fullPage: true });

    await a.goto(`/app/admin/finance/entitlements/grants?q=${encodeURIComponent(orgName)}`);
    await expectNoSeriousA11yIssues(a, "staff grants");
    const item = a.getByRole("listitem").filter({ hasText: orgName }).first();
    await item.getByText("Revoke…").click();
    const revoke = item.getByRole("form", { name: "Revoke this grant" });
    await revoke.getByRole("textbox", { name: "Reason" }).fill("The season ended early (e2e).");
    await revoke.getByRole("button", { name: "Revoke now" }).click();
    await expect(revoke.getByText("Revoked. The holder has been told.")).toBeVisible();

    await o.reload();
    await expect(o.getByText("20 invitations in any 24 hours")).toBeVisible();
    await expect(o.getByText(/The free limit\. A higher limit ended on/)).toBeVisible();
    for (const p of [o, a, b]) await p.context().close();
  });

  test("a partner agreement covers the organisation until it is cancelled", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, officerA, /\/app\//);
    await a.goto("/app/admin/finance/entitlements/agreements");
    await expectNoSeriousA11yIssues(a, "staff agreements");
    const form = a.getByRole("form", { name: "Request a partner agreement" });
    await form.getByRole("textbox", { name: "Reference" }).fill(reference);
    await form.getByRole("textbox", { name: "Partner", exact: true }).fill("Interns Association of Zambia");
    await form.getByRole("textbox", { name: /Invitations to apply \(free: 20/ }).fill("60");
    await form.getByRole("textbox", { name: "What was agreed" }).fill("Sponsored invitations for the e2e programme.");
    await form.getByRole("button", { name: "Request approval" }).click();
    await expect(a.getByText(/Agreement requested/)).toBeVisible();
    await a.getByRole("link", { name: new RegExp(reference) }).click();
    await expect(a.getByRole("button", { name: "Withdraw my request" })).toBeVisible();
    const agreementUrl = a.url();

    const b = await signedIn(browser, officerB, /\/app\//);
    await b.goto(agreementUrl);
    const approve = b.getByRole("form", { name: "Approve the agreement" });
    await approve.getByRole("textbox", { name: "Note" }).fill("Signed copy checked (e2e).");
    await approve.getByRole("button", { name: "Approve", exact: true }).click();
    await expect(approve.getByText(/Approved\. Organisations can now be added/)).toBeVisible();
    await expectNoSeriousA11yIssues(b, "agreement detail");

    await a.reload();
    const add = a.getByRole("form", { name: "Add organisations to this agreement" });
    await add.getByRole("textbox", { name: "Search by name" }).fill(orgName);
    await add.getByRole("button", { name: "Search" }).click();
    await add.getByRole("checkbox", { name: new RegExp(orgName) }).check();
    await add.getByRole("textbox", { name: "Reason" }).fill("Part of the e2e programme intake.");
    await add.getByRole("button", { name: "Add" }).click();
    await expect(add.getByText(/Added\. 1 grant made/)).toBeVisible();

    const o = await signedIn(browser, owner, /\/app\//);
    await o.setViewportSize(MOBILE);
    await o.goto(allowances());
    await expect(o.getByText("60 invitations in any 24 hours").first()).toBeVisible();
    await expect(o.getByText(/through the partner programme of Interns Association of Zambia/)).toBeVisible();
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "3-partner-390.png"), fullPage: true });

    await a.reload();
    await a.getByText("Ask to cancel this agreement…").click();
    const cancel = a.getByRole("form", { name: "Ask to cancel the agreement" });
    await cancel.getByRole("textbox", { name: "Reason" }).fill("The partner ended the programme (e2e).");
    await cancel.getByRole("button", { name: "Ask to cancel" }).click();
    await expect(cancel.getByText(/Another finance staff member must confirm/)).toBeVisible();

    await b.reload();
    await b.getByRole("button", { name: "Confirm the cancellation" }).click();
    await expect(b.getByText("Cancelled.")).toBeVisible();

    await o.reload();
    await expect(o.getByText("20 invitations in any 24 hours")).toBeVisible();
    await expect(o.getByText(/A higher limit ended on/)).toBeVisible();

    await a.goto("/app/admin/finance/entitlements/report");
    await expect(a.getByRole("heading", { name: "Usage report", level: 1 })).toBeVisible();
    await expect(a.getByRole("cell", { name: new RegExp(reference) })).toBeVisible();
    await expectNoSeriousA11yIssues(a, "usage report");
    for (const p of [o, a, b]) await p.context().close();
  });
});
