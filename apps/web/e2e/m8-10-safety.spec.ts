import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.10 acceptance in the browser (M8_10_PLAN, D-262), group G8b: a learner turns off progress emails and reports an
 * item for copyright from the learning view on a phone; a YTP moderator hides the item with a reason; the learner sees
 * the item withheld and can still finish; the trainer reads the decision and asks once for a review; the same
 * moderator can't decide it, a second moderator reverses it, and the item opens again. The dashboard shows counts.
 * Axe at 1,280 and 390 px.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-10");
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
  expect(res.status(), `${method} ${url}: ${res.status() >= 300 ? await res.text() : ""}`).toBeLessThan(300);
  return res.json();
}

test.describe.serial("M8.10: notices, reports and moderation", () => {
  let trainer: Account;
  let learner: Account;
  let moderator: Account;
  let secondModerator: Account;
  let enrolmentId = "";
  const stamp = Date.now().toString(36);
  const providerName = `Chipata Bookkeeping ${stamp}`;
  const title = `Bookkeeping for a market stall ${stamp}`;
  const reason = "The guide is copied from another trainer's published booklet.";

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [
      ["m810trainer", ["client"]],
      ["m810reviewer", ["client"]],
      ["m810learner", ["youth"]],
      ["m810mod", ["client"]],
      ["m810mod2", ["client"]],
    ] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m810trainer: trainer, m810learner: learner, m810mod: moderator, m810mod2: secondModerator } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [made.m810reviewer, ["client", "learning_reviewer"]],
      [moderator, ["client", "iaz_admin"]],
      [secondModerator, ["client", "iaz_admin"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A published course with two required readings, written through the API.
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: providerName });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    await apiCall(t, "PUT", `${COURSES}/${course.id}/draft`, {
      revision: 1, summary: "Keep a daily cash book for a stall.", objectives: ["Keep a cash book"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 1,
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${course.id}/modules`, { title: "The cash book" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${course.id}/modules/${moduleId}/lessons`, { title: "Every day" })).data.modules[0].lessons[0].id;
    const item = (kind: string, itemTitle: string, body: string) => apiCall(t, "POST", `${COURSES}/${course.id}/lessons/${lessonId}/items`, { kind, title: itemTitle, body, required: true });
    await item("text", "The cash book guide", "Write money in and money out on separate lines, every day.");
    await item("text", "Counting the float", "Count the float before you open and after you close.");
    let revision = (await apiCall(t, "GET", `${COURSES}/${course.id}`)).data.version.revision;
    await apiCall(t, "PUT", `${COURSES}/${course.id}/rights`, { revision, confirmed: true });
    revision = (await apiCall(t, "GET", `${COURSES}/${course.id}`)).data.version.revision;
    const version = (await apiCall(t, "POST", `${COURSES}/${course.id}/submit`, { revision })).data.version.id;
    await t.context().close();
    const r = await signedIn(browser, made.m810reviewer, /\/app\//);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();

    const l = await signedIn(browser, learner, /\/app\//);
    enrolmentId = (await apiCall(l, "POST", `${API}/learning/courses/${course.slug}/enrol`)).data.id;
    await l.context().close();
  });

  test("a learner chooses learning emails and reports an item from the learning view", async ({ browser }) => {
    const page = await signedIn(browser, learner, /\/app\//);

    // N1, N2: the enrolment notice is in the learning list; progress emails turned off.
    await page.goto("/app/learning/notifications");
    await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
    await expect(page.getByText(title).first()).toBeVisible();
    await page.getByRole("checkbox", { name: "Progress: completions, certificates and quiz results" }).uncheck();
    await page.getByRole("button", { name: "Save email choices" }).click();
    await expect(page.getByText("Your email choices are saved.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "learning notifications");
    await checkPhone(page, "learning notifications");
    await page.reload();
    await expect(page.getByRole("checkbox", { name: "Progress: completions, certificates and quiz results" })).not.toBeChecked();

    // N6, N7: a copyright report about one item, on a phone.
    await page.setViewportSize(MOBILE);
    await page.goto(`/app/learning/my/${enrolmentId}`);
    await page.getByRole("button", { name: "Report something in this course" }).click();
    const form = page.getByRole("form", { name: "Send a report to YTP" });
    await form.getByLabel("What is it about").selectOption({ label: "Item: The cash book guide" });
    await form.getByLabel("Reason").selectOption("copyright");
    await expect(form.getByText("Tell us which work is yours or who owns it, and where it appears in the course.")).toBeVisible();
    await form.getByLabel("What is wrong").fill("This is copied from the booklet I published in 2024, page 3.");
    await checkPhone(page, "learning view report");
    await form.getByRole("button", { name: "Send report" }).click();
    await expect(page.getByText("Thank you. YTP will look at your report. The provider is not told who reported.")).toBeVisible();
    await page.context().close();
  });

  test("a moderator hides the item with a reason; the learner can't open it but can finish", async ({ browser }) => {
    const page = await signedIn(browser, moderator, /\/app\//);
    await page.goto("/app/admin/learning/moderation");
    await expect(page.getByRole("heading", { name: "Learning moderation", level: 1 })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "learning moderation");
    await page.getByRole("link", { name: new RegExp(`Item: ${title}`) }).click();
    await expect(page.getByRole("heading", { name: "Learning report", level: 1 })).toBeVisible();
    await expect(page.getByText("This is copied from the booklet I published in 2024, page 3.")).toBeVisible();
    await expect(page.getByText(/Item: The cash book guide/)).toBeVisible();

    const act = page.getByRole("form", { name: "Take a moderation action" });
    await act.getByLabel("Action").selectOption("hide_item");
    await expect(act.getByText("Learners see that YTP hid it and can still mark it done.")).toBeVisible();
    await act.getByLabel("Reason the provider will see").fill(reason);
    await expectNoSeriousA11yIssues(page, "learning report");
    await checkPhone(page, "learning report");
    await act.getByRole("button", { name: "Confirm action" }).click();
    await expect(page.getByText("Hide the item: done. The provider has been told, with your reason.")).toBeVisible();
    await expect(page.getByText("Status: Acted on")).toBeVisible();
    await page.context().close();

    const l = await signedIn(browser, learner, /\/app\//);
    await l.goto(`/app/learning/my/${enrolmentId}`);
    const hidden = l.getByRole("article", { name: "Text: The cash book guide" });
    await expect(hidden.getByText("YTP has hidden this item while it is checked. You can still mark it as done.")).toBeVisible();
    await expect(hidden.getByText("Write money in and money out")).toHaveCount(0);
    await hidden.getByRole("button", { name: "Mark as done: The cash book guide" }).click();
    await expect(hidden.getByRole("button", { name: "Undo: The cash book guide" })).toBeVisible();
    await l.context().close();
  });

  test("the trainer asks for a review; only a second moderator can reverse it", async ({ browser }) => {
    const t = await signedIn(browser, trainer, /\/app\//);
    await t.goto("/app/partner/moderation");
    await expect(t.getByRole("heading", { name: "Moderation notices", level: 1 })).toBeVisible();
    await expect(t.getByText(`Reason: ${reason}`)).toBeVisible();
    await expectNoSeriousA11yIssues(t, "partner moderation notices");
    await t.getByRole("button", { name: "Ask for a review" }).click();
    await t.getByLabel("Why should it be reviewed?").fill("The booklet quotes my own earlier course notes; I can show the drafts.");
    await checkPhone(t, "partner moderation notices");
    await t.getByRole("button", { name: "Send request for review" }).click();
    await expect(t.getByText(/A different moderator will decide/)).toBeVisible();
    await expect(t.getByRole("button", { name: "Ask for a review" })).toHaveCount(0);

    // N11: the moderator who acted can't decide.
    const m = await signedIn(browser, moderator, /\/app\//);
    await m.goto("/app/admin/learning/moderation");
    await expect(m.getByText(/Another moderator must decide this/)).toBeVisible();
    await m.context().close();

    const m2 = await signedIn(browser, secondModerator, /\/app\//);
    await m2.goto("/app/admin/learning/moderation");
    const decide = m2.getByRole("form", { name: "Decide the request for review: Hide the item" });
    await decide.getByLabel("Reverse the action").check();
    await decide.getByLabel("Reason the provider will see").fill("The drafts show the notes are the trainer's own.");
    await decide.getByRole("button", { name: "Send decision" }).click();
    await expect(m2.getByText("The action is reversed and the provider has been told.")).toBeVisible();

    // N13: the dashboard, in counts.
    await m2.goto("/app/admin/learning/dashboard");
    await expect(m2.getByRole("heading", { name: "Learning dashboard", level: 1 })).toBeVisible();
    await expect(m2.getByRole("heading", { name: "Reports and appeals" })).toBeVisible();
    await expectNoSeriousA11yIssues(m2, "learning dashboard");
    await checkPhone(m2, "learning dashboard");
    await m2.context().close();

    await t.reload();
    await expect(t.getByText(/the decision was reversed/)).toBeVisible();
    await t.context().close();

    const l = await signedIn(browser, learner, /\/app\//);
    await l.goto(`/app/learning/my/${enrolmentId}`);
    await expect(l.getByRole("article", { name: "Text: The cash book guide" }).getByText("Write money in and money out")).toBeVisible();
    await l.context().close();
  });
});
