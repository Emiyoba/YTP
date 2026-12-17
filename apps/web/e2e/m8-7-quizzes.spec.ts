import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.7 acceptance in the browser (M8_7_PLAN §4.5, D-248), group G8b: a trainer builds a quiz in the editor and the
 * reviewer sees its right answers; a learner fails it, comes back, passes on a phone and completes the course; the
 * provider sees the result, never the answers. Axe at 1,280 and 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-7");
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

/** Answer every question on the quiz page: right ones by the text of their right options, the others wrong. */
const ANSWERS: Record<string, { right: string[]; wrong: string[] }> = {
  "How often do members pay?": { right: ["On the agreed day"], wrong: ["Whenever they like"] },
  "Which belong in the record?": { right: ["The date", "The amount"], wrong: ["The date"] },
  "Everyone signs the record.": { right: ["True"], wrong: ["False"] },
};

async function answer(page: Page, right: boolean) {
  const quiz = page.getByRole("form", { name: /^Quiz: / });
  for (const [question, choice] of Object.entries(ANSWERS)) {
    const group = quiz.getByRole("group", { name: new RegExp(`: ${question.replace(/[.?]/g, "\\$&")}$`) });
    for (const option of right ? choice.right : choice.wrong) {
      await group.getByRole(question.startsWith("Which") ? "checkbox" : "radio", { name: option, exact: true }).check();
      await expect(page.getByText(/Answer to question \d+ saved\./)).toBeVisible();
    }
  }
}

test.describe.serial("M8.7: quizzes", () => {
  let trainer: Account;
  let reviewer: Account;
  let learner: Account;
  let courseId = "";
  let slug = "";
  const stamp = Date.now().toString(36);
  const title = `Running a chilimba ${stamp}`;
  const quizTitle = "Check the rules";

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["m87trainer", ["client"]], ["m87reviewer", ["client"]], ["m87learner", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m87trainer: trainer, m87reviewer: reviewer, m87learner: learner } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [reviewer, ["client", "learning_reviewer"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A draft with one required reading; the quiz is added in the editor (first test).
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Chilimba Trainers ${stamp}` });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    courseId = course.id;
    slug = course.slug;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Agree the rules of a savings group and keep its record.", objectives: ["Agree the rules"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 1,
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules`, { title: "The rules" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "Agreeing the rules" })).data.modules[0].lessons[0].id;
    await apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "text", title: "Pay on the day", body: "Members pay the agreed amount on the agreed day.", required: true });
    await t.context().close();
  });

  test("a trainer builds a quiz in the editor and the reviewer sees its right answers", async ({ browser }) => {
    test.setTimeout(240_000);
    const page = await signedIn(browser, trainer, /\/app\//);
    await page.goto(`/app/partner/courses/${courseId}?tab=structure`);
    await page.getByLabel("Add an item to Agreeing the rules").selectOption("quiz");
    const form = page.getByRole("form", { name: "New quiz in Agreeing the rules" });
    await form.getByLabel("Item title").fill(quizTitle);
    await form.getByLabel("Pass mark (%)").fill("70");
    await form.getByLabel("Attempts allowed").selectOption("2");
    await form.getByLabel(/This is the final quiz/).check();
    await form.getByRole("button", { name: "Add item" }).click();
    const questions = page.getByRole("region", { name: `Questions of ${quizTitle}` });
    await expect(questions).toContainText("No questions yet.");

    // One question of each type, written in the editor.
    const add = async (kind: string, text: string, options: { text: string; right: boolean }[] | "true" | "false") => {
      await questions.getByRole("button", { name: `Add a question to ${quizTitle}` }).click();
      const q = page.getByRole("form", { name: `New question in ${quizTitle}` });
      await q.getByLabel("Type of question").selectOption(kind);
      await q.getByLabel("Question", { exact: true }).fill(text);
      if (typeof options === "string") {
        await q.getByRole("radio", { name: options === "true" ? "True" : "False" }).check();
      } else {
        for (const [i, o] of options.entries()) {
          if (i >= 2) await q.getByRole("button", { name: "Add an option" }).click();
          await q.getByLabel(`Option ${i + 1}`, { exact: true }).fill(o.text);
          if (o.right) await q.getByRole(kind === "one" ? "radio" : "checkbox", { name: `Right answer: option ${i + 1}` }).check();
        }
      }
      await q.getByRole("button", { name: "Add question" }).click();
      await expect(q).toHaveCount(0);
    };
    await add("one", "How often do members pay?", [
      { text: "On the agreed day", right: true },
      { text: "Whenever they like", right: false },
    ]);
    await add("several", "Which belong in the record?", [
      { text: "The date", right: true },
      { text: "The amount", right: true },
      { text: "A member's phone password", right: false },
    ]);
    await add("true_false", "Everyone signs the record.", "true");
    await expect(questions.getByText("(right answer)")).toHaveCount(4);
    await expect(page.getByText("Pass mark 70% · 2 attempts · Final quiz")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Quiz editor");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-quiz-editor.png"), fullPage: true });
    await checkPhone(page, "Quiz editor");

    // Sent for review; the reviewer sees the right answers (K14) and approves.
    let revision = (await apiCall(page, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    await apiCall(page, "PUT", `${COURSES}/${courseId}/rights`, { revision, confirmed: true });
    revision = (await apiCall(page, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    const version = (await apiCall(page, "POST", `${COURSES}/${courseId}/submit`, { revision })).data.version.id;
    await page.context().close();
    const r = await signedIn(browser, reviewer, /\/app\//);
    await r.goto(`/app/admin/learning/reviews/${version}`);
    const quiz = r.getByRole("list", { name: `Questions of ${quizTitle}` });
    await expect(quiz).toContainText("How often do members pay?");
    await expect(quiz.getByText("(right answer)")).toHaveCount(4);
    await expectNoSeriousA11yIssues(r, "Review with a quiz");
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();
  });

  test("a learner fails the quiz, passes on a phone and completes the course", async ({ browser }) => {
    test.setTimeout(240_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.goto(`/app/learning/${slug}`);
    await page.getByRole("region", { name: "Taking this course" }).getByRole("button", { name: "Enrol for free" }).click();
    await expect(page).toHaveURL(/\/app\/learning\/my\/[0-9a-f-]{36}#item-/);
    await page.getByRole("button", { name: "Mark as done: Pay on the day" }).click();
    await expect(page.getByText("1 of 2 required items done (50%).")).toBeVisible();
    await expect(page.getByRole("button", { name: `Mark as done: ${quizTitle}` })).toHaveCount(0);
    await expect(page.getByText("Pass mark 70% · 2 attempts · Final quiz · 3 questions")).toBeVisible();

    // Attempt 1, all wrong: not passed, and no right-or-wrong yet (K9).
    await page.getByRole("button", { name: `Start the quiz: ${quizTitle}` }).click();
    await expect(page).toHaveURL(/\/quiz\/[0-9a-f-]{36}$/);
    await expect(page.getByRole("heading", { level: 1, name: quizTitle })).toBeVisible();
    await expect(page.getByText("(right answer)")).toHaveCount(0);
    await answer(page, false);
    await expectNoSeriousA11yIssues(page, "Quiz");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-quiz.png"), fullPage: true });
    await page.getByRole("button", { name: "Submit answers" }).click();
    await expect(page.getByText("Every question is answered. You can't change your answers afterwards.")).toBeVisible();
    await page.getByRole("button", { name: "Yes, submit" }).click();
    await expect(page.getByRole("heading", { name: "Not passed this time" })).toBeVisible();
    await expect(page.getByText("Your score: 0%. The pass mark is 70%.")).toBeVisible();
    await expect(page.getByText("You have 1 of 2 attempts left.")).toBeVisible();
    await expect(page.getByText("You got this wrong.")).toHaveCount(0);
    await expectNoSeriousA11yIssues(page, "Quiz result");

    // Attempt 2 on a phone, all right: passed, the quiz is done and the course complete (K6).
    await page.setViewportSize(MOBILE);
    await page.getByRole("button", { name: "Try again" }).click();
    await expect(page.getByText(/^Attempt 2 of 2/)).toBeVisible();
    await answer(page, true);
    await checkPhone(page, "Quiz");
    await page.setViewportSize(MOBILE);
    await page.getByRole("button", { name: "Submit answers" }).click();
    await page.getByRole("button", { name: "Yes, submit" }).click();
    await expect(page.getByRole("heading", { name: "You passed" })).toBeVisible();
    await expect(page.getByText("Your score: 100%. The pass mark is 70%.")).toBeVisible();
    await expect(page.getByText("You got this right.")).toHaveCount(3);
    await checkPhone(page, "Quiz result");
    await page.getByRole("region", { name: "You passed" }).getByRole("link", { name: "Back to the course" }).click();
    await expect(page.getByText("2 of 2 required items done (100%). You completed this course.")).toBeVisible();
    await expect(page.getByText("Passed. Best score 100%.")).toBeVisible();
    await page.context().close();
  });

  test("the provider sees the learner's result, never the answers", async ({ browser }) => {
    test.setTimeout(120_000);
    const p = await signedIn(browser, trainer, /\/app\//);
    await p.goto(`/app/partner/courses/${courseId}?tab=learners`);
    const row = p.getByRole("row", { name: /M87learner/ });
    await expect(row).toContainText("Completed");
    await expect(row).toContainText(`${quizTitle}: Passed, 100% (2 attempts)`);
    await expect(p.getByRole("table")).not.toContainText("On the agreed day");
    await expectNoSeriousA11yIssues(p, "Learners tab with quizzes");
    await checkPhone(p, "Learners tab with quizzes");
    await p.context().close();
  });
});
