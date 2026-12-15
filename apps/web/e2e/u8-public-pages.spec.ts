import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * U8 (D-220 V4) in the browser: the public header with site links (a Menu drawer on phones), the
 * home page with a job search and the latest real opportunities, the Filters panel on phones, and
 * the brand panel beside login and registration on desktop. One internship is published through
 * the API first, so the home page shows a real opportunity. Screenshots at 1,280 and 390 px.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "u8");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const DESKTOP = { width: 1280, height: 800 };
const MOBILE = { width: 390, height: 844 };
const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);
const lusakaDate = (days: number) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka" }).format(new Date(Date.now() + days * 86_400_000));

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
    Array.from(main.querySelectorAll<HTMLElement>("a, button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
      .filter((el) => el.offsetParent !== null && !el.closest("li a[href^='/opportunities/']"))
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

const noSideScroll = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function shot(page: Page, name: string) {
  const width = page.viewportSize()?.width ?? 0;
  await page.screenshot({ path: path.join(EVIDENCE, `${width}-u8-${name}.png`), fullPage: true });
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

async function xsrf(page: Page): Promise<Record<string, string>> {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  return page.request.fetch(url, { method, headers: await xsrf(page), data });
}

test.describe.serial("U8: public pages", () => {
  const stamp = Date.now().toString(36);
  const orgName = `Kabwe Solar Works ${stamp}`;
  const title = `Solar installation intern ${stamp}`;
  const word = `kafue${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["u8owner", "u8reviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    const { u8owner: owner, u8reviewer: reviewer } = made;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    const created = await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email, town: "Kabwe" });
    const orgId = (await created.json()).data.id;
    for (const kind of ["pacra_certificate", "zra_tpin"]) {
      const res = await o.request.fetch(`${API}/employer/organisations/${orgId}/verification/evidence`, {
        method: "POST", headers: await xsrf(o), multipart: { kind, file: { name: `${kind}.pdf`, mimeType: "application/pdf", buffer: pdf(kind) } },
      });
      expect(res.status()).toBe(201);
    }
    await expect(async () => {
      const data = (await (await apiCall(o, "GET", `${API}/employer/organisations/${orgId}/verification`)).json()).data;
      expect(data.evidence.map((e: { status: string }) => e.status)).toEqual(["clean", "clean"]);
    }).toPass({ timeout: 150_000, intervals: [3_000] });
    const submitted = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "U8 Owner", representative_position: "Director", declaration: true,
    });
    const requestId = (await submitted.json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const provinces = (await (await apiCall(o, "GET", `${API}/opportunities`)).json()).filters.provinces as { id: string; name: string }[];
    const posting = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "internship", title, description: `Help install solar systems on farms along the ${word} river.`,
      responsibilities: "Carry panels. Record installations.", requirements: "Studying electrical engineering.",
      experience_level: "entry", work_arrangement: "on_site", employment_type: "full_time", openings: 2,
      province_id: provinces.find((p) => p.name === "Central")?.id, town: "Kabwe",
      closing_date: lusakaDate(20), duration_weeks: 12, is_paid: false, supervisor_role: "Site engineer",
      learning_objectives: "Learn safe solar installation.", counts_as_attachment: true, skills: [{ custom_name: "Solar installation" }],
    });
    expect(posting.status()).toBe(201);
    const postingId = (await posting.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();
  });

  test("home page on desktop: header links, the latest real opportunity and a job search", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext({ viewport: DESKTOP })).newPage();
    await page.goto("/");
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Your Talent. Your Opportunities. Your Future.");
    const site = page.getByRole("banner").getByRole("navigation", { name: "Site" });
    for (const name of ["Opportunities", "Mentorship", "About"]) await expect(site.getByRole("link", { name, exact: true })).toBeVisible();
    await expect(site.getByRole("link", { name: /Learning/ })).toContainText("Coming soon");
    await expect(page.getByRole("button", { name: "Menu" })).toBeHidden();

    const latest = page.getByRole("list", { name: "Latest opportunities" });
    await expect(latest.getByRole("link", { name: new RegExp(title) })).toBeVisible();
    await expect(page.getByText(/^\d+ open opportunit(y|ies) right now$/)).toBeVisible();
    for (const name of ["Find work", "Find a mentor", "For employers"]) await expect(page.getByRole("heading", { level: 3, name })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Home (desktop)");
    await shot(page, "home");

    const search = page.getByRole("search", { name: "Find opportunities" });
    await search.getByRole("searchbox", { name: "Job title, skill or keyword" }).fill(word);
    await search.getByRole("button", { name: "Search" }).click();
    await expect(page).toHaveURL(new RegExp(`/opportunities\\?q=${word}$`));
    await expect(page.getByRole("heading", { name: "1 opportunity" })).toBeVisible();
    await expect(site.getByRole("link", { name: "Opportunities" })).toHaveAttribute("aria-current", "page");
    // Desktop keeps the filter sidebar; the Filters button is only for phones.
    await expect(page.getByRole("button", { name: /^Filters/ })).toBeHidden();
    await expect(page.getByLabel("Type")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Opportunities (desktop)");
    await shot(page, "opportunities");

    await site.getByRole("link", { name: "Mentorship" }).click();
    await expect(page.getByRole("heading", { level: 1, name: "Learn from people who have done it" })).toBeVisible();
    await expect(page.getByText("Coming soon")).toHaveCount(1); // only the Learning link in the header
    await expectNoSeriousA11yIssues(page, "Mentorship (public)");
    await shot(page, "mentorship");
    await page.context().close();
  });

  test("home page on a phone: Menu drawer, no sideways scrolling, large targets", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext({ viewport: MOBILE })).newPage();
    await page.goto("/");
    await expect(page.getByRole("list", { name: "Latest opportunities" }).getByRole("link", { name: new RegExp(title) })).toBeVisible();
    await expect(page.getByRole("banner").getByRole("navigation", { name: "Site" })).toBeHidden();
    await expect(page.getByRole("banner").getByRole("navigation", { name: "Account" }).getByRole("link", { name: "Log in" })).toBeVisible();
    expect(await noSideScroll(page)).toBe(true);
    expect(await smallTargets(page), "Touch targets on the home page").toEqual([]);
    await expectNoSeriousA11yIssues(page, "Home (phone)");
    await shot(page, "home");

    await page.getByRole("button", { name: "Menu" }).click();
    const drawer = page.getByRole("dialog", { name: "Youth Talent Portal" });
    await expect(drawer.getByRole("link", { name: "Home" })).toHaveAttribute("aria-current", "page");
    await expect(drawer.getByRole("link", { name: /Learning/ })).toContainText("Coming soon");
    await expectNoSeriousA11yIssues(page, "Home menu (phone)");
    await page.screenshot({ path: path.join(EVIDENCE, "390-u8-menu.png") });
    await drawer.getByRole("link", { name: "About" }).click();
    await expect(page).toHaveURL(/\/about$/);
    await expect(drawer).toBeHidden();
    await page.context().close();
  });

  test("opportunities on a phone: results first, filters behind a Filters button", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext({ viewport: MOBILE })).newPage();
    await page.goto(`/opportunities?q=${word}&type=internship`);
    await expect(page.getByRole("link", { name: new RegExp(title) })).toBeVisible();
    const toggle = page.getByRole("button", { name: /^Filters/ });
    await expect(toggle).toHaveAttribute("aria-expanded", "false");
    await expect(toggle).toContainText("2 on");
    await expect(page.getByLabel("Type")).toBeHidden();
    expect(await noSideScroll(page)).toBe(true);
    await expectNoSeriousA11yIssues(page, "Opportunities (phone, filters closed)");
    await shot(page, "opportunities");

    await toggle.click();
    await expect(toggle).toHaveAttribute("aria-expanded", "true");
    await expect(page.getByLabel("Type")).toHaveValue("internship");
    await page.getByLabel("Type").selectOption("job");
    await page.getByRole("button", { name: "Search", exact: true }).click();
    await expect(page.getByText("No opportunities found")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Opportunities (phone, no results)");
    await page.context().close();
  });

  test("login and registration: brand panel on desktop only", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext({ viewport: DESKTOP })).newPage();
    for (const [url, heading, name] of [["/login", "Log in", "login"], ["/register", "Create your account", "register"]] as const) {
      await page.setViewportSize(DESKTOP);
      await page.goto(url);
      await expect(page.getByRole("heading", { level: 1, name: heading })).toBeVisible();
      await expect(page.getByText("YTP never asks applicants for money.")).toBeVisible();
      await expectNoSeriousA11yIssues(page, `${heading} (desktop)`);
      await shot(page, name);
      await page.setViewportSize(MOBILE);
      await expect(page.getByText("YTP never asks applicants for money.")).toBeHidden();
      expect(await noSideScroll(page)).toBe(true);
      await expectNoSeriousA11yIssues(page, `${heading} (phone)`);
      await shot(page, name);
    }
    await page.context().close();
  });
});
