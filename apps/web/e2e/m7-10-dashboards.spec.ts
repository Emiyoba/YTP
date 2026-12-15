import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.10 acceptance in the browser (M7_PLAN §4.16, §4.17, D-205), on the isolated database. A mentorship is started
 * through the API; its goal, a milestone the mentor marked done, an overdue action item and sessions are added
 * directly. The mentee confirms the milestone from the dashboard; the mentor sees the progress. Then every
 * mentorship screen a mentee, a mentor and YTP staff use is checked with axe and for 44 px targets at 390 px.
 * (The organisation and supporting-organisation screens are checked the same way in the M7.3, M7.7a and M7.7b specs.)
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-10-dashboards");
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

/** A page is usable at 390 px: no serious axe issue, no target under 44 px, nothing wider than the screen. */
async function checkScreen(page: Page, url: string, ready: RegExp | string) {
  await page.goto(url);
  await expect(page.getByRole("heading", { level: 1 }).first()).toBeVisible();
  await expect(page.getByRole("main").getByText(ready).filter({ visible: true }).first()).toBeVisible(); // the desktop sidebar (U2) is hidden at 390 px
  await expectNoSeriousA11yIssues(page, url);
  expect(await smallTargets(page), `touch targets under 44 px on ${url}`).toEqual([]);
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow, `horizontal scrolling on ${url}`).toBeLessThanOrEqual(1);
}

async function signedIn(browser: Browser, user: Account, viewport = MOBILE): Promise<Page> {
  const page = await (await browser.newContext({ viewport })).newPage();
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

test.describe.serial("M7.10: mentor and mentee dashboards, and accessibility", () => {
  let mentor: Account;
  let mentee: Account;
  let mentorshipId = "";
  let profileId = "";
  let sessionId = "";
  let menteeName = "";
  let mentorName = "";
  const stamp = Date.now().toString(36);
  const milestone = `Mock interview ${stamp}`;
  const action = `Send the CV ${stamp}`;
  const sessionTitle = `Interview preparation ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m710mentor", "m710mentee"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m710mentor: mentor, m710mentee: mentee } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    await ok(await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] }));
    await su.context().close();

    const m = await signedIn(browser, mentor);
    const topics = (await ok(await apiCall(m, "GET", `${API}/mentorship/topics`))).data;
    const languages = (await ok(await apiCall(m, "GET", `${API}/reference/languages`))).data;
    await ok(await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));
    await ok(
      await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
        headline: `Banker mentoring graduates ${stamp}`,
        bio: "Ten years in banking in Kitwe. I mentor graduates preparing for their first interviews.",
        topics: [topics[0].id],
        languages: [languages[0].id],
        discoverable: true,
      }),
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`));
    profileId = (await ok(await apiCall(m, "GET", `${API}/mentorship/mentor-profile`))).data.profile.id;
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
    const mine = (await ok(await apiCall(y, "GET", `${API}/mentorship/mentorships`))).data[0];
    mentorshipId = mine.id;
    mentorName = mine.other;
    menteeName = (await ok(await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`))).data[0].other;
    await y.context().close();
    await m.context().close();

    // The shared work: a goal with a milestone the mentor marked done, an overdue action item for the mentee,
    // a session held five days ago and one in three days.
    const M = "App\\Modules\\Mentorship\\Models";
    sessionId = artisan([
      "tinker",
      "--execute",
      `$m = ${M}\\Mentorship::findOrFail('${mentorshipId}');` +
        ` $a = ${M}\\MentorshipAgreement::forceCreate(['mentorship_id' => $m->id, 'version' => 1, 'status' => 'proposed', 'frequency' => 'fortnightly', 'expected_months' => 3,` +
        ` 'ground_rules' => 'We meet online only and keep to time.', 'goals' => [['title' => 'Get a job at a bank']]]);` +
        ` $g = ${M}\\MentorshipGoal::forceCreate(['mentorship_id' => $m->id, 'agreement_id' => $a->id, 'title' => 'Get a job at a bank ${stamp}']);` +
        ` ${M}\\MentorshipMilestone::forceCreate(['mentorship_id' => $m->id, 'goal_id' => $g->id, 'title' => '${milestone}', 'status' => 'marked_done',` +
        ` 'created_by' => $m->mentor_id, 'marked_done_by' => $m->mentor_id, 'marked_done_at' => now()]);` +
        ` ${M}\\MentorshipActionItem::forceCreate(['mentorship_id' => $m->id, 'owner' => 'mentee', 'title' => '${action}', 'due_on' => now('Africa/Lusaka')->subDays(2)->toDateString(), 'created_by' => $m->mentor_id]);` +
        ` $h = now()->subDays(5); ${M}\\MentorshipSession::forceCreate(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $m->mentor_id,` +
        ` 'title' => 'First conversation ${stamp}', 'starts_at' => $h, 'duration_minutes' => 60, 'ends_at' => $h->copy()->addHour(), 'status' => 'completed']);` +
        ` $n = now()->addDays(3)->startOfHour(); $s = ${M}\\MentorshipSession::forceCreate(['mentorship_id' => $m->id, 'kind' => 'one_to_one', 'organiser_id' => $m->mentor_id,` +
        ` 'title' => '${sessionTitle}', 'starts_at' => $n, 'duration_minutes' => 60, 'ends_at' => $n->copy()->addHour(), 'status' => 'scheduled']);` +
        // As Sessions::create does: both people are participants, which is what lets them open the session page.
        ` foreach ([$m->mentor_id => 'organiser', $m->mentee_id => 'participant'] as $u => $r) { ${M}\\MentorshipSessionParticipant::forceCreate(['session_id' => $s->id, 'user_id' => $u, 'role' => $r, 'response' => 'accepted']); }` +
        ` echo $s->id;`,
    ]).trim();
    expect(sessionId).toMatch(/^[0-9a-f-]{36}$/);
  });

  test("M7.10: the mentee sees what waits and confirms the milestone from the dashboard (390 px)", async ({ browser }) => {
    const y = await signedIn(browser, mentee);
    await y.goto("/app/mentorship");
    const glance = y.getByRole("region", { name: "At a glance" });
    await expect(glance.getByText(new RegExp(`${mentorName} marked ${milestone} as done`))).toBeVisible();
    await expect(glance.getByRole("link", { name: `Open the session ${sessionTitle}` })).toBeVisible();
    await expect(glance.getByText(/Add your questions so your mentor can prepare/)).toBeVisible();
    await expect(glance.getByRole("listitem").filter({ hasText: action }).getByText("Overdue")).toBeVisible();
    await expect(glance.getByText(/1 session held · 0 of 1 milestones achieved · 1 open action item/)).toBeVisible();
    await expectNoSeriousA11yIssues(y, "the mentee dashboard");
    expect(await smallTargets(y), "touch targets under 44 px").toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "1-mentee-dashboard.png"), fullPage: true });

    await glance.getByRole("link", { name: `Confirm or return ${milestone}` }).click();
    await expect(y).toHaveURL(new RegExp(`/app/mentorship/m/${mentorshipId}#goals-heading$`));
    await y.getByRole("button", { name: `Confirm achieved: ${milestone}` }).click();
    await expect(y.getByText("1 of 1 milestones achieved").first()).toBeVisible();

    await y.goto("/app/mentorship");
    const after = y.getByRole("region", { name: "At a glance" });
    await expect(after.getByText("Nothing waits for you.")).toBeVisible();
    await expect(after.getByRole("progressbar", { name: `Get a job at a bank ${stamp}, with ${mentorName}: 1 of 1 milestones achieved` })).toBeVisible();
    await y.context().close();
  });

  test("M7.10: the mentor sees each mentee's progress and the next session (390 px)", async ({ browser }) => {
    const m = await signedIn(browser, mentor);
    await m.goto("/app/mentor");
    const glance = m.getByRole("region", { name: "At a glance" });
    const row = glance.getByRole("listitem").filter({ has: m.getByRole("link", { name: `Open the mentorship with ${menteeName}` }) });
    await expect(row.getByRole("progressbar", { name: `Get a job at a bank ${stamp}, with ${menteeName}: 1 of 1 milestones achieved` })).toBeVisible();
    await expect(row.getByText(/1 session held · 1 of 1 milestones achieved · 1 open action item/)).toBeVisible();
    await expect(glance.getByRole("link", { name: `Open the session ${sessionTitle}` })).toBeVisible();
    // The mentee's own action item is not the mentor's to do.
    await expect(glance.getByText(action)).toHaveCount(0);
    await expectNoSeriousA11yIssues(m, "the mentor dashboard");
    expect(await smallTargets(m), "touch targets under 44 px").toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "2-mentor-dashboard.png"), fullPage: true });
    await glance.getByRole("link", { name: `Open the session ${sessionTitle}` }).click();
    await expect(m).toHaveURL(new RegExp(`/app/mentorship/sessions/${sessionId}$`));
    await m.context().close();
  });

  test("M7.10: every mentorship screen passes axe and has 44 px targets at 390 px", async ({ browser }) => {
    test.setTimeout(300_000);
    const y = await signedIn(browser, mentee);
    for (const [url, ready] of [
      // /app/talent/mentorship renders the same mentee pages but needs the Talent role, which this client
      // mentee does not have (it shows "Access denied"), so /app/mentorship covers them (U6a: one page each).
      ["/app/mentorship", "At a glance"],
      ["/app/mentorship/find", "Words to look for"],
      ["/app/mentorship/organisations", "Show organisations"],
      ["/app/mentorship/requests", "My requests"],
      ["/app/mentorship/mentorships", mentorName],
      ["/app/mentorship/privacy", "Blocked people"],
      [`/app/mentorship/m/${mentorshipId}`, milestone],
      // U6b (D-220): each tab of the mentorship.
      [`/app/mentorship/m/${mentorshipId}?tab=sessions`, sessionTitle],
      [`/app/mentorship/m/${mentorshipId}?tab=messages`, /can read these messages/],
      [`/app/mentorship/m/${mentorshipId}?tab=materials`, /Modules/],
      [`/app/mentorship/m/${mentorshipId}?tab=actions`, action],
      [`/app/mentorship/m/${mentorshipId}?tab=notes`, /private notes/i],
      [`/app/mentorship/m/${mentorshipId}?tab=timeline`, "Progress timeline"],
      [`/app/mentorship/sessions/${sessionId}`, sessionTitle],
      [`/app/mentorship/mentors/${profileId}`, `Banker mentoring graduates ${stamp}`],
      ["/app/mentorship/notifications", /email/i],
      ["/app/mentorship/moderation", /moderation/i],
    ] as const) {
      await checkScreen(y, url, ready);
    }
    await y.context().close();

    const m = await signedIn(browser, mentor);
    for (const [url, ready] of [
      ["/app/mentor", "At a glance"],
      // U5 (D-215): every Mentor workspace page on its own.
      ["/app/mentor/requests", "Requests and mentees"],
      ["/app/mentor/programmes", "Programmes"],
      ["/app/mentor/sessions", "Group sessions"],
      ["/app/mentor/library", "My library"],
      ["/app/mentor/modules", "My modules"],
      ["/app/mentor/profile", "Mentor profile"],
      ["/app/mentor/booking", "Booking settings"],
      ["/app/mentor/organisations", "Organisations"],
      ["/app/mentor/feedback", "Feedback"],
      [`/app/mentorship/m/${mentorshipId}`, milestone],
      // U6b (D-220): each tab of the mentorship.
      [`/app/mentorship/m/${mentorshipId}?tab=sessions`, sessionTitle],
      [`/app/mentorship/m/${mentorshipId}?tab=messages`, /can read these messages/],
      [`/app/mentorship/m/${mentorshipId}?tab=materials`, /Modules/],
      [`/app/mentorship/m/${mentorshipId}?tab=actions`, action],
      [`/app/mentorship/m/${mentorshipId}?tab=notes`, /private notes/i],
      [`/app/mentorship/m/${mentorshipId}?tab=timeline`, "Progress timeline"],
    ] as const) {
      await checkScreen(m, url, ready);
    }
    await m.context().close();

    const su = await signedIn(browser, loadState().admin);
    for (const [url, ready] of [
      ["/app/admin", "Mentorship monitoring"],
      ["/app/admin/mentorship/monitoring", /mentorships/i],
      [`/app/admin/mentorship/monitoring/${mentorshipId}`, /sessions/i],
      ["/app/admin/mentorship/settings", "Save settings"],
      ["/app/admin/mentorship/safeguarding", /report/i],
      ["/app/admin/mentorship/moderation", /review/i],
      ["/app/admin/mentorship/meeting-providers", /meeting/i],
    ] as const) {
      await checkScreen(su, url, ready);
    }
    await su.screenshot({ path: path.join(EVIDENCE, "3-staff-meeting-providers.png"), fullPage: true });
    await su.context().close();
  });

  test("M7.10: both dashboards pass axe at desktop width", async ({ browser }) => {
    for (const [who, url] of [
      [mentee, "/app/mentorship"],
      [mentor, "/app/mentor"],
    ] as const) {
      const page = await signedIn(browser, who, { width: 1280, height: 900 });
      await page.goto(url);
      await expect(page.getByRole("region", { name: "At a glance" })).toBeVisible();
      await expectNoSeriousA11yIssues(page, `${url} at 1280 px`);
      await page.context().close();
    }
  });
});
