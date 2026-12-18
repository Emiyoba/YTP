import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.11 phone sweep (M8_11_PLAN E7, D-265), group G8b: the six M8 screens no earlier spec checked at 390 px get the
 * same checks as every other M8 screen: axe (WCAG 2.1 A and AA, no serious or critical issues), 44 px targets and no
 * sideways scrolling. Staff: the Learning moderation list, the Learning dashboard and the certificates list. An
 * organisation owner: the organisation's Courses and Moderation notices. A trainer: the Partner course list.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-11");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };

type Account = { email: string; password: string };

async function xsrf(page: Page): Promise<Record<string, string>> {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  const res = await page.request.fetch(url, { method, headers: await xsrf(page), data });
  expect(res.status(), `${method} ${url}: ${res.status() >= 300 ? await res.text() : ""}`).toBeLessThan(300);
  return res.json();
}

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
    Array.from(main.querySelectorAll<HTMLElement>("button, select, input:not([type=hidden]):not([type=checkbox]):not([type=radio])"))
      .filter((el) => el.offsetParent !== null)
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

/** Opens a screen on a phone and checks it, with a full-page screenshot as evidence. */
async function sweep(page: Page, url: string, heading: string | RegExp, name: string) {
  await page.setViewportSize(MOBILE);
  await page.goto(url);
  await expect(page.getByRole("heading", { level: 1, name: heading })).toBeVisible();
  expect(await smallTargets(page), `Touch targets on ${name}`).toEqual([]);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `No sideways scrolling on ${name}`).toBe(true);
  await expectNoSeriousA11yIssues(page, `${name} (phone)`);
  await page.screenshot({ path: path.join(EVIDENCE, `390-${name.toLowerCase().replace(/\W+/g, "-")}.png`), fullPage: true });
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

test.describe.serial("M8.11: phone sweep of the remaining learning screens", () => {
  let trainer: Account;
  let owner: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["m811trainer", "m811owner"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m811trainer: trainer, m811owner: owner } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[trainer, ["client", "training_partner"]], [owner, ["client", "employer"]]] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A trainer with a draft course, and an organisation of the owner's.
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Solwezi Skills ${stamp}` });
    const courses = `${API}/learning/authoring/courses`;
    await apiCall(t, "POST", courses, { provider_id: (await apiCall(t, "GET", courses)).providers[0].id, title: `Saving with a group ${stamp}` });
    await t.context().close();
    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await apiCall(o, "POST", `${API}/employer/organisations`, { name: `Mongu Learning Trust ${stamp}`, type: "ngo", contact_email: owner.email, town: "Mongu" })).data.id;
    await o.context().close();
  });

  test("staff learning screens on a phone", async ({ browser }) => {
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await sweep(su, "/app/admin/learning/moderation", /Learning moderation/, "Admin learning moderation");
    await sweep(su, "/app/admin/learning/dashboard", /Learning dashboard/, "Admin learning dashboard");
    await sweep(su, "/app/admin/learning/certificates", /Certificates/, "Admin certificates");
    await su.context().close();
  });

  test("organisation learning screens on a phone", async ({ browser }) => {
    const o = await signedIn(browser, owner, /\/app\//);
    await sweep(o, `/app/employer/organisations/${orgId}/learning/courses`, /Courses/, "Organisation courses");
    await sweep(o, `/app/employer/organisations/${orgId}/learning/moderation`, /Moderation notices/, "Organisation moderation notices");
    await o.context().close();
  });

  test("the trainer's course list on a phone", async ({ browser }) => {
    const t = await signedIn(browser, trainer, /\/app\//);
    await sweep(t, "/app/partner/courses", /Courses/, "Partner courses");
    await expect(t.getByText(`Saving with a group ${stamp}`)).toBeVisible();
    await t.context().close();
  });
});
