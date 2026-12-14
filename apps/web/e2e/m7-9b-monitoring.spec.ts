import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.9b acceptance in the browser (M7_9_PLAN §4.4, D-202, T10 to T16), on the isolated database. A mentorship is
 * started through the API, with a session held yesterday and a start 30 days ago, and the daily round is run. The
 * mentee gives private feedback and answers a check-in; the mentor never sees the answer; YTP staff see the alert on
 * the monitoring screen and record a follow-up. Accessibility: axe and 44 px at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-9b-monitoring");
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


test.describe.serial("M7.9b: feedback, check-ins and monitoring", () => {
  let mentor: Account;
  let mentee: Account;
  let staff: Account;
  let mentorshipId = "";
  let menteeName = "";
  const stamp = Date.now().toString(36);

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m79bmentor", "m79bmentee", "m79bstaff"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m79bmentor: mentor, m79bmentee: mentee, m79bstaff: staff } = made);
    const su = await signedIn(browser, loadState().admin);
    for (const [account, roles] of [
      [mentor, ["client", "mentor"]],
      [staff, ["client", "iaz_staff"]],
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
        headline: `Economist mentoring graduates ${stamp}`,
        bio: "Twelve years in banking in Ndola. I mentor graduates starting careers in finance.",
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
        objectives: "I want help preparing for interviews at banks.",
        frequency: "fortnightly",
        duration_months: 3,
        topics: [topics[0].id],
      }),
      201,
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/requests/${sent.data.id}/accept`), 201);
    mentorshipId = (await ok(await apiCall(y, "GET", `${API}/mentorship/mentorships`))).data[0].id;
    menteeName = (await ok(await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`))).data[0].other;
    await y.context().close();
    await m.context().close();

    // A session held yesterday, and the mentorship started 30 days ago so the daily round sends a check-in.
    const M = "App\\Modules\\Mentorship\\Models";
    artisan([
      "tinker",
      "--execute",
      `$m = ${M}\\Mentorship::findOrFail('${mentorshipId}'); $m->forceFill(['started_at' => now()->subDays(30)])->save();` +
        ` $s = now()->subDay(); ${M}\\MentorshipSession::forceCreate(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $m->mentor_id,` +
        ` 'title' => 'Interview practice ${stamp}', 'starts_at' => $s, 'duration_minutes' => 60, 'ends_at' => $s->copy()->addHour(), 'status' => 'completed']);`,
    ]);
    artisan(["ytp:mentorship-monitoring"]);
  });

  test("M7.9b: the mentee gives private feedback after a session", async ({ browser }) => {
    const page = await signedIn(browser, mentee);
    await page.setViewportSize(MOBILE);
    await page.goto(`/app/mentorship/m/${mentorshipId}`);
    await expect(page.getByRole("complementary", { name: "What YTP monitors" })).toBeVisible();
    await page.getByRole("button", { name: `Give feedback on Interview practice ${stamp}` }).click();
    const form = page.getByRole("form", { name: /Feedback on the session of/ });
    for (const [score, n] of [
      ["Useful", 5],
      ["Respectful", 5],
      ["Relevant to my goals", 4],
      ["Reliable (on time, kept promises)", 4],
    ] as const) {
      await form.getByRole("radio", { name: `${n} for ${score}` }).check();
    }
    await expectNoSeriousA11yIssues(page, "the feedback form");
    expect(await smallTargets(page), "touch targets under 44 px").toEqual([]);
    await form.getByRole("button", { name: "Send feedback" }).click();
    await expect(page.getByText(/Your feedback is private/)).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "1-feedback.png"), fullPage: true });
    await page.context().close();
  });

  test("M7.9b: the mentee answers a check-in, and only staff see it", async ({ browser }) => {
    const page = await signedIn(browser, mentee);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/mentorship");
    const card = page.getByRole("form", { name: /Check-in about your mentorship with/ });
    await card.getByRole("radio", { name: "Not going well" }).check();
    await card.getByRole("textbox", { name: "Anything to add (optional)" }).fill(`We keep missing sessions ${stamp}`);
    await expectNoSeriousA11yIssues(page, "the check-in");
    expect(await smallTargets(page), "touch targets under 44 px").toEqual([]);
    await card.getByRole("button", { name: "Send answer" }).click();
    await expect(page.getByText("Thank you. Only the YTP team reads your answer.")).toBeVisible();
    await page.context().close();

    // The mentor never sees it.
    const m = await signedIn(browser, mentor);
    await m.goto(`/app/mentorship/m/${mentorshipId}`);
    await expect(m.getByText(`We keep missing sessions ${stamp}`)).toHaveCount(0);
    await m.context().close();
  });

  test("M7.9b: staff see the alert on the monitoring screen and record a follow-up", async ({ browser }) => {
    const page = await signedIn(browser, staff);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/admin");
    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Mentorship monitoring/ }).click();
    await expect(page.getByRole("heading", { name: "Mentorship monitoring", level: 1 })).toBeVisible();
    const alert = page.getByRole("article", { name: `Check-in alert from ${menteeName}` });
    await expect(alert.getByText(`We keep missing sessions ${stamp}`)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "mentorship monitoring");
    expect(await smallTargets(page), "touch targets under 44 px").toEqual([]);
    await alert.getByRole("link", { name: `Monitoring detail for ${menteeName}` }).click();
    await expect(page.getByRole("heading", { name: "Mentorship monitoring detail", level: 1 })).toBeVisible();
    await expect(page.getByRole("region", { name: "Check-ins" }).getByText(/Not going well/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "the monitoring detail");
    await page.getByRole("link", { name: "Back to mentorship monitoring" }).click();
    const again = page.getByRole("article", { name: `Check-in alert from ${menteeName}` });
    await again.getByRole("textbox", { name: "What you did" }).fill("Emailed the mentee with the ways to raise a concern.");
    await again.getByRole("button", { name: "Record follow-up" }).click();
    await expect(page.getByText(/Follow-up recorded/)).toBeVisible();
    await expect(page.getByRole("article", { name: `Check-in alert from ${menteeName}` })).toHaveCount(0);
    await page.screenshot({ path: path.join(EVIDENCE, "3-monitoring.png"), fullPage: true });
    await page.context().close();
  });
});
