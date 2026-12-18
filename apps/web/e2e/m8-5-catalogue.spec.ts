import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, openNavGroups, registerVerifiedUser } from "./support";

/**
 * M8.5 acceptance in the browser (M8_5_PLAN §4.5, D-238), group G8: a published course appears in the public Learning
 * Centre; a visitor searches, filters and opens its page without signing in; a signed-in learner reaches the same
 * catalogue from the Talent workspace; an unpublished course's old link says it isn't available. Axe at 1,280 and
 * 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-5");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const COURSES = `${API}/learning/authoring/courses`;
const CHECKLIST = { accurate: true, safe: true, no_collection: true, fits: true, summaries: true, rights: true };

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
    Array.from(main.querySelectorAll<HTMLElement>("button, select, input:not([type=hidden]):not([type=checkbox]):not([type=radio])"))
      .filter((el) => el.offsetParent !== null)
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

async function checkPhone(page: Page, name: string) {
  await page.setViewportSize(MOBILE);
  expect(await smallTargets(page), `Touch targets on ${name}`).toEqual([]);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `No sideways scrolling on ${name}`).toBe(true);
  await expectNoSeriousA11yIssues(page, `${name} (phone)`);
  await page.screenshot({ path: path.join(EVIDENCE, `390-${name.toLowerCase().replace(/\W+/g, "-")}.png`), fullPage: true });
  await page.setViewportSize({ width: 1280, height: 800 });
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
  const res = await page.request.fetch(url, { method, headers: await xsrf(page), data });
  expect(res.status(), `${method} ${url}`).toBeLessThan(300);
  return res.json();
}

test.describe.serial("M8.5: Learning Centre and catalogue", () => {
  let trainer: Account;
  let learner: Account;
  let courseId = "";
  let slug = "";
  const stamp = Date.now().toString(36);
  const title = `Market stall bookkeeping ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["m85trainer", ["client"]], ["m85reviewer", ["client"]], ["m85learner", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m85trainer: trainer, m85learner: learner } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [made.m85reviewer, ["client", "learning_reviewer"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A complete course, written and published through the API (M8.3 and M8.4 have their own browser tests).
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Banda Bookkeeping ${stamp}`, about: "Bookkeeping for market traders." });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    courseId = course.id;
    slug = course.slug;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Keep simple books for a market stall and see your profit each month.", objectives: ["Record sales and costs"],
      category_id: options.categories[0].id, level: "intermediate", estimated_hours: 3,
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules`, { title: "Getting started" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "Why keep books" })).data.modules[0].lessons[0].id;
    await apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "text", title: "Welcome", body: "Books show where money goes.", required: true });
    let revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/rights`, { revision, confirmed: true });
    revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    const version = (await apiCall(t, "POST", `${COURSES}/${courseId}/submit`, { revision })).data.version.id;
    await t.context().close();
    const r = await signedIn(browser, made.m85reviewer, /\/app\//);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();
  });

  test("a visitor searches, filters and opens a course page without signing in", async ({ browser }) => {
    test.setTimeout(150_000);
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
    await page.goto("/");
    const site = page.getByRole("banner").getByRole("navigation", { name: "Site" });
    await site.getByRole("link", { name: "Learning", exact: true }).click();
    await expect(page.getByRole("heading", { level: 1, name: "Build job-ready skills" })).toBeVisible();
    await expect(page.getByText("Coming soon")).toHaveCount(0);
    await expectNoSeriousA11yIssues(page, "Learning Centre");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-learning-centre.png"), fullPage: true });

    const form = page.getByRole("search", { name: "Find a course" });
    await form.getByRole("searchbox", { name: "Search" }).fill(stamp);
    await form.getByRole("combobox", { name: "Level" }).selectOption("intermediate");
    await form.getByRole("button", { name: "Show courses" }).click();
    // A plain GET form (works without JavaScript) also sends the empty choices; the address can still be shared.
    await expect(page).toHaveURL(new RegExp(`/learning\\?q=${stamp}&.*level=intermediate`));
    await expect(page.getByRole("heading", { name: "1 course" })).toBeVisible();
    await form.getByRole("combobox", { name: "Level" }).selectOption("advanced");
    await form.getByRole("button", { name: "Show courses" }).click();
    await expect(page.getByText("No courses found")).toBeVisible();
    await page.goto(`/learning?q=${stamp}`);
    await page.getByRole("list", { name: "Courses" }).getByRole("link", { name: title }).click();

    await expect(page).toHaveURL(new RegExp(`/learning/${slug}$`));
    await expect(page.getByRole("heading", { level: 1, name: title })).toBeVisible();
    await expect(page).toHaveTitle(new RegExp(title));
    // M8.6: signed-out visitors are asked to sign in to enrol.
    await expect(page.getByRole("link", { name: "Sign in to enrol" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Create a free account" })).toBeVisible();
    await expect(page.getByRole("list", { name: "Modules" })).toContainText("Why keep books · 1 reading");
    await expect(page.getByText("Books show where money goes.")).toHaveCount(0); // no item content (B6)
    await expectNoSeriousA11yIssues(page, "Course page");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-course-page.png"), fullPage: true });
    await checkPhone(page, "Course page");
    await page.goto(`/learning?q=${stamp}`);
    await checkPhone(page, "Learning Centre results");
    await page.context().close();
  });

  test("a signed-in learner reaches the catalogue from the Talent workspace", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    const nav = page.getByRole("complementary").getByRole("navigation", { name: "Talent workspace" });
    await openNavGroups(nav);
    await nav.getByRole("link", { name: /Learning Centre/ }).click();
    await expect(page).toHaveURL(/\/app\/learning$/);
    await expect(page.getByRole("heading", { level: 1, name: "Learning Centre" })).toBeVisible();
    await page.goto(`/app/learning?q=${stamp}`);
    await page.getByRole("list", { name: "Courses" }).getByRole("link", { name: title }).click();
    await expect(page).toHaveURL(new RegExp(`/app/learning/${slug}$`));
    await expect(page.getByRole("button", { name: "Enrol for free" })).toBeVisible(); // M8.6
    await expect(page.getByRole("link", { name: "Create a free account" })).toHaveCount(0);
    await expectNoSeriousA11yIssues(page, "Course page (signed in)");
    await page.goto("/app/talent/learning");
    await expect(page).toHaveURL(/\/app\/learning$/);
    await page.context().close();
  });

  test("an unpublished course's old link says it isn't available", async ({ browser }) => {
    test.setTimeout(120_000);
    const t = await signedIn(browser, trainer, /\/app\//);
    await t.goto(`/app/partner/courses/${courseId}?tab=review`);
    await expect(t.getByRole("link", { name: "View in the catalogue" })).toHaveAttribute("href", `/learning/${slug}`);
    await apiCall(t, "POST", `${COURSES}/${courseId}/unpublish`);
    await t.context().close();

    const page = await (await browser.newContext()).newPage();
    // The API answers 404; the streamed page shows the message and tells search engines not to index it (B11).
    await page.goto(`/learning/${slug}`);
    await expect(page.getByRole("heading", { name: "This course isn't available on YTP at the moment." })).toBeVisible();
    await expect(page.locator('meta[name="robots"]').first()).toHaveAttribute("content", /noindex/);
    await page.goto(`/learning?q=${stamp}`);
    await expect(page.getByText("No courses found")).toBeVisible();
    await page.context().close();
  });
});
