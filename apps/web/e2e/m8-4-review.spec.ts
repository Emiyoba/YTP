import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.4 acceptance in the browser (M8_4_PLAN §4.5, D-233), group G8: a trainer sends a course for review; a Learning
 * Reviewer asks for changes; the trainer changes it and sends it again; the reviewer approves and publishes; the
 * trainer starts version 2 and the reviewer sees "What changed"; a reviewer can't review their own course. Axe at
 * 1,280 and 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-4");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const COURSES = `${API}/learning/authoring/courses`;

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
    Array.from(main.querySelectorAll<HTMLElement>("button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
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

test.describe.serial("M8.4: review, publishing and versions", () => {
  let trainer: Account;
  let reviewer: Account;
  let courseId = "";
  let versionId = "";
  const stamp = Date.now().toString(36);
  const title = `Market stall bookkeeping ${stamp}`;
  const coursePath = () => `/app/partner/courses/${courseId}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["m84trainer", "m84reviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m84trainer: trainer, m84reviewer: reviewer } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    // The trainer is also a reviewer, to show that nobody reviews their own course (V6).
    for (const [account, roles] of [
      [trainer, ["client", "training_partner", "learning_reviewer"]],
      [reviewer, ["client", "learning_reviewer"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A complete course, written through the API (M8.3 has its own browser test).
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Banda Bookkeeping ${stamp}` });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    courseId = course.id;
    versionId = course.version.id;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Keep simple books for a market stall and see your profit each month.", objectives: ["Record sales and costs"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 2,
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules`, { title: "Getting started" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "Why keep books" })).data.modules[0].lessons[0].id;
    await apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "text", title: "Welcome", body: "Books show where money goes.", required: true });
    await t.context().close();
  });

  test("the trainer sees what is missing, confirms the rights and sends the course", async ({ browser }) => {
    test.setTimeout(150_000);
    const page = await signedIn(browser, trainer, /\/app\//);
    await page.goto(`${coursePath()}?tab=review`);
    await expect(page.getByRole("list", { name: "Still to do" })).toContainText("Confirm the rights declaration for this version.");
    await expect(page.getByRole("button", { name: "Send for review" })).toBeDisabled();
    await page.goto(`${coursePath()}?tab=rights`);
    const rights = page.getByRole("form", { name: "Rights declaration" });
    await rights.getByRole("checkbox", { name: /material is ours/ }).check();
    await rights.getByRole("button", { name: "Save the declaration" }).click();
    await expect(rights.getByText("Rights declaration saved.")).toBeVisible();
    await page.getByRole("navigation", { name: "Parts of this course" }).getByRole("link", { name: "Review", exact: true }).click();
    await page.getByRole("button", { name: "Send for review" }).click();
    await expect(page.getByText("Sent for review.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Take it back from review" })).toBeVisible();
    await expect(page.getByRole("list", { name: "Course history" })).toContainText("Sent for review");
    await expectNoSeriousA11yIssues(page, "Course review tab");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-course-review-tab.png"), fullPage: true });
    await checkPhone(page, "Course review tab");

    // Frozen: the course page can't be changed while YTP has it.
    await page.goto(coursePath());
    await expect(page.getByText("This version is waiting for YTP review, so it can't be changed.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Save course page" })).toHaveCount(0);

    // V6: as a reviewer, the trainer can't review their own course.
    await page.goto(`/app/admin/learning/reviews/${versionId}`);
    await expect(page.getByText("This is your own course. Another reviewer must review it.")).toBeVisible();
    await expect(page.getByRole("button", { name: "Take this course" })).toHaveCount(0);
    await page.context().close();
  });

  test("a reviewer asks for changes; the trainer changes and resends; the reviewer approves and publishes", async ({ browser }) => {
    test.setTimeout(180_000);
    const r = await signedIn(browser, reviewer, /\/app\//);
    await r.goto("/app/admin");
    await r.getByRole("link", { name: "Course reviews" }).first().click();
    await expect(r.getByRole("heading", { level: 1, name: "Course reviews" })).toBeVisible();
    await expectNoSeriousA11yIssues(r, "Review queue");
    await checkPhone(r, "Review queue");
    await r.getByRole("list", { name: "Courses with YTP" }).getByRole("link", { name: title }).click();
    await r.getByRole("button", { name: "Take this course" }).click();
    await expect(r.getByText("You have this course now.")).toBeVisible();
    const decision = r.getByRole("form", { name: "Review decision" });
    await decision.getByRole("radio", { name: "Ask for changes" }).check();
    await decision.getByRole("textbox", { name: "What the provider should know (required)" }).fill("Please add a lesson on keeping receipts safe.");
    await decision.getByRole("button", { name: "Ask for changes" }).click();
    await expect(r.getByText("Changes asked for. The provider has been told.")).toBeVisible();

    const t = await signedIn(browser, trainer, /\/app\//);
    await t.goto(`${coursePath()}?tab=review`);
    await expect(t.getByText("Message from the YTP reviewer")).toBeVisible();
    await expect(t.getByText("Please add a lesson on keeping receipts safe.").first()).toBeVisible();
    await expect(t.getByRole("list", { name: "Course history" })).toContainText("YTP reviewer");
    await t.goto(coursePath());
    const details = t.getByRole("form", { name: "Course page details" });
    await details.getByRole("textbox", { name: "Course title" }).fill(`${title} and receipts`);
    await details.getByRole("button", { name: "Save course page" }).click();
    await expect(details.getByText("Course page saved.")).toBeVisible();
    await t.goto(`${coursePath()}?tab=review`);
    await t.getByRole("button", { name: "Send for review" }).click();
    await expect(t.getByText("Sent for review.")).toBeVisible();

    await r.goto(`/app/admin/learning/reviews/${versionId}`);
    await r.getByRole("button", { name: "Take this course" }).click();
    const approve = r.getByRole("form", { name: "Review decision" });
    await expect(approve.getByRole("checkbox")).toHaveCount(6);
    for (const box of await approve.getByRole("checkbox").all()) await box.check();
    await approve.getByRole("textbox", { name: "Message to the provider (optional)" }).fill("Clear and useful for traders.");
    await expectNoSeriousA11yIssues(r, "Review page");
    await r.screenshot({ path: path.join(EVIDENCE, "1280-review-page.png"), fullPage: true });
    await checkPhone(r, "Review page");
    await approve.getByRole("button", { name: "Approve and publish" }).click();
    await expect(r.getByText("Approved and published. The provider has been told.")).toBeVisible();
    await expect(r.getByRole("heading", { name: "Version 1: Published" })).toBeVisible();

    await t.goto(`${coursePath()}?tab=review`);
    await expect(t.getByText(/Version 1 is published since/)).toBeVisible();
    await t.goto("/app/partner/courses");
    await expect(t.getByRole("list", { name: "Courses" })).toContainText("Published");
    await r.context().close();
    await t.context().close();
  });

  test("changes to the published course make version 2, and the reviewer sees what changed", async ({ browser }) => {
    test.setTimeout(150_000);
    const t = await signedIn(browser, trainer, /\/app\//);
    await t.goto(`${coursePath()}?tab=review`);
    await t.getByRole("button", { name: "Make changes (start version 2)" }).click();
    await expect(t.getByText("A new version is ready to change.", { exact: false })).toBeVisible();
    await t.goto(coursePath());
    const details = t.getByRole("form", { name: "Course page details" });
    await details.getByRole("combobox", { name: "Level" }).selectOption("intermediate");
    await details.getByRole("button", { name: "Save course page" }).click();
    await expect(details.getByText("Course page saved.")).toBeVisible();
    const course = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/rights`, { revision: course.version.revision, confirmed: true });
    await t.goto(`${coursePath()}?tab=review`);
    await t.getByRole("button", { name: "Send for review" }).click();
    await expect(t.getByText("Sent for review.")).toBeVisible();
    const v2 = course.version.id as string;
    await t.context().close();

    const r = await signedIn(browser, reviewer, /\/app\//);
    await r.goto(`/app/admin/learning/reviews/${v2}`);
    const changes = r.getByRole("list", { name: "Changes" });
    await expect(r.getByRole("heading", { name: "What changed since version 1" })).toBeVisible();
    await expect(changes).toContainText("Course page: Level");
    await expectNoSeriousA11yIssues(r, "Review page with changes");
    await r.context().close();
  });
});
