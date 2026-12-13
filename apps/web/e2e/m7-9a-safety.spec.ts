import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.9a acceptance in the browser (M7_9_PLAN §4.4, D-199, T2 to T8), on the isolated database. A mentorship is
 * started through the API. The mentee reports it from the mentorship page; a safeguarding officer opens the report
 * and reads the reported messages (the view is recorded); a moderator suspends the mentorship; the mentor sees the
 * moderation notice and asks for a review; a different moderator reverses it. Accessibility: axe and 44 px at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-9a-safety");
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

async function signedIn(browser: Browser, user: Account): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\//);
  return page;
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

async function ok(response: Awaited<ReturnType<typeof apiCall>>, status = 200) {
  expect(response.status(), await response.text()).toBe(status);
  return response.json();
}

test.describe.serial("M7.9a: mentorship reports, safeguarding, moderation and appeals", () => {
  let mentor: Account;
  let mentee: Account;
  let officer: Account;
  let secondModerator: Account;
  let mentorshipId = "";
  let mentorName = "";
  let reportId = "";
  const stamp = Date.now().toString(36);
  const secretMessage = `Meet me at the bus station ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m79amentor", "m79amentee", "m79aofficer", "m79amoderator"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m79amentor: mentor, m79amentee: mentee, m79aofficer: officer, m79amoderator: secondModerator } = made);
    // Staff roles are assigned by the super administrator (T5).
    const su = await signedIn(browser, loadState().admin);
    for (const [account, roles] of [
      [mentor, ["client", "mentor"]],
      [officer, ["client", "mentorship_safeguarding_officer"]],
      [secondModerator, ["client", "iaz_admin"]],
    ] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      await ok(await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles }));
    }
    await su.context().close();

    const m = await signedIn(browser, mentor);
    const topics = (await ok(await apiCall(m, "GET", `${API}/mentorship/topics`))).data;
    const languages = (await ok(await apiCall(m, "GET", `${API}/reference/languages`))).data;
    await ok(await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));
    await ok(
      await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
        headline: `Accountant mentoring graduates ${stamp}`,
        bio: "Ten years in audit in Lusaka. I mentor graduates preparing for professional exams.",
        topics: [topics[0].id],
        languages: [languages[0].id],
        discoverable: true,
      }),
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`));
    const profileId = (await ok(await apiCall(m, "GET", `${API}/mentorship/mentor-profile`))).data.profile.id;
    const y = await signedIn(browser, mentee);
    await ok(await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));
    const sent = await ok(
      await apiCall(y, "POST", `${API}/mentorship/requests`, {
        mentor_profile_id: profileId,
        objectives: "I want help preparing for my first accountancy exams.",
        frequency: "fortnightly",
        duration_months: 3,
        topics: [topics[0].id],
      }),
      201,
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/requests/${sent.data.id}/accept`), 201);
    const mine = (await ok(await apiCall(y, "GET", `${API}/mentorship/mentorships`))).data[0];
    mentorshipId = mine.id;
    mentorName = mine.other;
    await ok(await apiCall(m, "POST", `${API}/mentorship/mentorships/${mentorshipId}/messages`, { body: secretMessage }), 201);
    await y.context().close();
    await m.context().close();
  });

  test("M7.9a: the mentee reports the mentorship from its page", async ({ browser }) => {
    const page = await signedIn(browser, mentee);
    await page.setViewportSize(MOBILE);
    await page.goto(`/app/mentorship/m/${mentorshipId}`);
    await page.getByRole("button", { name: "Report this mentorship" }).click();
    const form = page.getByRole("form", { name: "Send a report about this mentorship" });
    await form.getByRole("combobox", { name: "Reason" }).selectOption("in_person");
    await form.getByRole("textbox", { name: "What happened (optional)" }).fill("My mentor asked to meet at the bus station.");
    await expect(form.getByRole("checkbox", { name: `Also block ${mentorName}` })).not.toBeChecked();
    await expectNoSeriousA11yIssues(page, "the report form");
    expect(await smallTargets(page), "touch targets under 44 px").toEqual([]);
    await form.getByRole("button", { name: "Send report" }).click();
    await expect(page.getByText("Thank you. The YTP safeguarding team will look at your report.")).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "1-reported.png"), fullPage: true });
    const R = "App\\Modules\\Mentorship\\Models\\MentorshipReport";
    reportId = artisan(["tinker", "--execute", `echo ${R}::where('mentorship_id', '${mentorshipId}')->latest()->value('id');`]).trim();
    expect(reportId).toMatch(/^[0-9a-f-]{36}$/);
    await page.context().close();
  });

  test("M7.9a: a safeguarding officer reads the reported messages, and the view is recorded", async ({ browser }) => {
    const page = await signedIn(browser, officer);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/admin/mentorship/safeguarding");
    await expectNoSeriousA11yIssues(page, "the safeguarding queue");
    await expect(page.getByRole("article").filter({ hasText: `About ${mentorName}` }).first()).toBeVisible();
    await page.goto(`/app/admin/mentorship/safeguarding/${reportId}`);
    await expect(page.getByRole("heading", { name: "Mentorship report", level: 1 })).toBeVisible();
    await expect(page.getByText("Asked to meet in person or move off YTP", { exact: true })).toBeVisible();
    await page.getByRole("button", { name: "Open messages" }).click();
    await expect(page.getByText("Messages opened. This view has been recorded.")).toBeVisible();
    await expect(page.getByRole("list", { name: "Messages" }).getByText(secretMessage)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "the report page");
    expect(await smallTargets(page), "touch targets under 44 px").toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "2-officer.png"), fullPage: true });
    await page.context().close();
  });

  test("M7.9a: a moderator suspends the mentorship, the mentor asks for a review, and another moderator reverses it", async ({ browser }) => {
    const su = await signedIn(browser, loadState().admin);
    await su.setViewportSize(MOBILE);
    await su.goto("/app/admin/mentorship/safeguarding");
    await su.goto(`/app/admin/mentorship/safeguarding/${reportId}`);
    // The super administrator moderates but holds no safeguarding: no sections.
    await expect(su.getByRole("button", { name: "Open messages" })).toHaveCount(0);
    const decide = su.getByRole("form", { name: "Take a moderation action" });
    await decide.getByRole("combobox", { name: "Action" }).selectOption({ label: "Suspend the mentorship" });
    await decide.getByRole("textbox", { name: "Reason the person will see" }).fill("Asking to meet in person is against the online-only rule.");
    await decide.getByRole("button", { name: "Take this action" }).click();
    await expect(su.getByText("Done. The person concerned has been told, with your reason.")).toBeVisible();
    await su.context().close();

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${mentorshipId}`);
    await expect(m.getByText("YTP has suspended this mentorship while a concern is reviewed.")).toBeVisible();
    await m.goto("/app/mentorship/moderation");
    await expect(m.getByText("Reason: Asking to meet in person is against the online-only rule.")).toBeVisible();
    await m.getByRole("button", { name: "Ask for a review" }).click();
    await m.getByRole("textbox", { name: "Why should it be reviewed?" }).fill(`I suggested a video call, not a meeting. Please read the messages again (${stamp}).`);
    await expectNoSeriousA11yIssues(m, "moderation notices");
    expect(await smallTargets(m), "touch targets under 44 px").toEqual([]);
    await m.getByRole("button", { name: "Send request for review" }).click();
    await expect(m.getByText("Your request for review has been sent.")).toBeVisible();
    await m.screenshot({ path: path.join(EVIDENCE, "3-appeal.png"), fullPage: true });

    const other = await signedIn(browser, secondModerator);
    await other.setViewportSize(MOBILE);
    await other.goto("/app/admin/mentorship/moderation");
    const appeal = other.getByRole("article").filter({ hasText: stamp }).getByRole("form", { name: `Decide the request from ${mentorName}` });
    await appeal.getByRole("radio", { name: "Reverse the action" }).check();
    await appeal.getByRole("textbox", { name: "Reason for your decision" }).fill("The messages show a video call was meant.");
    await expectNoSeriousA11yIssues(other, "mentorship moderation");
    await appeal.getByRole("button", { name: "Send decision" }).click();
    await expect(other.getByText("Decided. The person has been told.")).toBeVisible();
    await other.context().close();

    await m.goto(`/app/mentorship/m/${mentorshipId}`);
    await expect(m.getByText("YTP has suspended this mentorship while a concern is reviewed.")).toHaveCount(0);
    await m.context().close();
  });
});
