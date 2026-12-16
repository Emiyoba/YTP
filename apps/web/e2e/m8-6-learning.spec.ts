import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.6 acceptance in the browser (M8_6_PLAN §4.5, D-243), group G8b: a learner enrols from the catalogue, works
 * through a course on a desktop and a phone, undoes a mark, leaves and comes back where they stopped, and completes
 * it; the provider publishes version 2 and the learner stays on version 1; the provider sees the learner's first name
 * and 100 %. Axe at 1,280 and 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-6");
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
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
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

test.describe.serial("M8.6: enrolment, learning and progress", () => {
  let trainer: Account;
  let reviewer: Account;
  let learner: Account;
  let courseId = "";
  let slug = "";
  const stamp = Date.now().toString(36);
  const title = `Saving with a chilimba ${stamp}`;

  /** Rights, submit, claim and approve the course's open version. */
  async function publish(browser: Browser) {
    const t = await signedIn(browser, trainer, /\/app\//);
    let revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/rights`, { revision, confirmed: true });
    revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    const version = (await apiCall(t, "POST", `${COURSES}/${courseId}/submit`, { revision })).data.version.id;
    await t.context().close();
    const r = await signedIn(browser, reviewer, /\/app\//);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();
  }

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["m86trainer", ["client"]], ["m86reviewer", ["client"]], ["m86learner", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m86trainer: trainer, m86reviewer: reviewer, m86learner: learner } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [reviewer, ["client", "learning_reviewer"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A course with two required readings and an optional link, written and published through the API.
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Mulenga Savings ${stamp}` });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    courseId = course.id;
    slug = course.slug;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Run a savings group with friends and keep its records straight.", objectives: ["Keep a savings record"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 1,
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules`, { title: "Starting a group" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "How a chilimba works" })).data.modules[0].lessons[0].id;
    const item = (kind: string, itemTitle: string, extra: object) => apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind, title: itemTitle, ...extra });
    await item("text", "Agree the rules", { body: "Agree how much each member pays and when.", required: true });
    await item("link", "Further reading", { url: "https://example.org/savings", summary: "More about savings groups.", required: false });
    await item("text", "Keep the record", { body: "Write down every payment the day it is made.", required: true });
    await t.context().close();
    await publish(browser);
  });

  test("a learner enrols, marks items, undoes one and comes back to Continue", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.goto(`/app/learning/${slug}`);
    const take = page.getByRole("region", { name: "Taking this course" });
    await expect(take).toContainText("The provider will see your first name and your progress in this course, nothing else.");
    await take.getByRole("button", { name: "Enrol for free" }).click();
    await expect(page).toHaveURL(/\/app\/learning\/my\/[0-9a-f-]{36}#item-/);
    await expect(page.getByRole("heading", { level: 1, name: title })).toBeVisible();
    await expect(page.getByText("0 of 2 required items done (0%).")).toBeVisible();
    await expect(page.getByText("Agree how much each member pays and when.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Learning view");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-learning-view.png"), fullPage: true });

    // Opening the link never marks it; marking an optional item doesn't move progress (A4, A6).
    await page.getByRole("button", { name: "Mark as done: Further reading" }).click();
    await expect(page.getByText("Marked as done: Further reading.")).toBeVisible();
    await expect(page.getByText("0 of 2 required items done (0%).")).toBeVisible();
    await page.getByRole("button", { name: "Mark as done: Agree the rules" }).click();
    await expect(page.getByText("1 of 2 required items done (50%).")).toBeVisible();
    await page.getByRole("button", { name: "Undo: Agree the rules" }).click();
    await expect(page.getByText("0 of 2 required items done (0%).")).toBeVisible();
    await page.getByRole("button", { name: "Mark as done: Agree the rules" }).click();
    await expect(page.getByText("1 of 2 required items done (50%).")).toBeVisible();
    await checkPhone(page, "Learning view");

    // My learning and the Talent overview offer Continue at the next required item (A7, A13).
    await page.getByRole("complementary").getByRole("link", { name: "My learning" }).click();
    await expect(page).toHaveURL(/\/app\/learning\/my$/);
    const progress = page.getByRole("region", { name: "In progress" });
    await expect(progress).toContainText("1 of 2 required items done (50%)");
    await expectNoSeriousA11yIssues(page, "My learning");
    await checkPhone(page, "My learning");
    await page.goto("/app/talent");
    await expect(page.getByRole("region", { name: "Learning Centre" })).toContainText(title);
    await page.getByRole("region", { name: "Learning Centre" }).getByRole("link", { name: `Continue: ${title}` }).click();
    await expect(page).toHaveURL(/#item-/);
    await expect(page.locator(new URL(page.url()).hash)).toContainText("Keep the record"); // the first required item not done
    await page.context().close();
  });

  test("the learner leaves, comes back where they stopped and completes the course", async ({ browser }) => {
    test.setTimeout(150_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.goto("/app/learning/my");
    await page.getByRole("region", { name: "In progress" }).getByRole("link", { name: `Continue: ${title}` }).click();
    await page.getByRole("button", { name: "Leave the course" }).click();
    await page.getByRole("button", { name: "Yes, leave the course" }).click();
    await expect(page.getByText("You left this course. Your progress is kept if you come back to this version.")).toBeVisible();
    await page.getByRole("link", { name: "Go to the course page to enrol again" }).click();
    await page.getByRole("region", { name: "Taking this course" }).getByRole("button", { name: "Enrol for free" }).click();
    await expect(page.getByText("1 of 2 required items done (50%).")).toBeVisible(); // A8: the same version keeps its marks
    await page.getByRole("button", { name: "Mark as done: Keep the record" }).click();
    await expect(page.getByText("Well done: you completed this course.")).toBeVisible();
    await expect(page.getByRole("button", { name: /Mark as done|Undo/ })).toHaveCount(0);
    await page.goto(`/app/learning/${slug}`);
    await expect(page.getByRole("region", { name: "Taking this course" })).toContainText("You completed this course.");
    await page.context().close();
  });

  test("version 2 is published; the learner stays on version 1 and the provider sees first name and 100%", async ({ browser }) => {
    test.setTimeout(180_000);
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${COURSES}/${courseId}/versions`);
    await t.context().close();
    await publish(browser);

    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.goto("/app/learning/my");
    const done = page.getByRole("region", { name: "Completed" });
    await expect(done).toContainText("A newer version (version 2) of this course is out. You carry on with the version you started.");
    await done.getByRole("link", { name: `Open: ${title}` }).click();
    await expect(page.getByRole("main")).toContainText("version 1");
    await expect(page.getByRole("main")).toContainText("A newer version (version 2)");
    await page.context().close();

    const p = await signedIn(browser, trainer, /\/app\//);
    await p.goto(`/app/partner/courses/${courseId}?tab=learners`);
    const row = p.getByRole("row", { name: /M86learner/ });
    await expect(row).toContainText("Completed");
    await expect(row).toContainText("100%");
    await expect(p.getByRole("table")).not.toContainText("E2E"); // never the surname
    await expectNoSeriousA11yIssues(p, "Learners tab");
    await checkPhone(p, "Learners tab");
    await p.context().close();
  });
});
