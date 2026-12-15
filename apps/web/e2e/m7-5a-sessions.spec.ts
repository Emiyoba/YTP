import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser, openMentorshipTab } from "./support";

/**
 * M7.5a acceptance in the browser (M7_5_PLAN, D-161), on the isolated database. A mentor proposes an
 * agreement that the mentee accepts; the mentor adds a milestone and marks it done, and the mentee
 * confirms it. The mentee books one of the mentor's free times; the mentor adds the meeting link, which
 * only the two of them see on the session page; the calendar file never contains it. The mentee asks
 * for a new time, the mentor accepts, and the mentee cancels. Staff manage the meeting services.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-5a-sessions");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const LINK = "https://meet.google.com/ytp-e2e-test";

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

/** A datetime-local value some days ahead, in Africa/Lusaka (UTC+2, no daylight saving). */
function lusakaInput(daysAhead: number, hour: number): string {
  const d = new Date(Date.now() + daysAhead * 86_400_000);
  const day = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka", year: "numeric", month: "2-digit", day: "2-digit" }).format(d);
  return `${day}T${String(hour).padStart(2, "0")}:00`;
}

test.describe.serial("M7.5a: agreement, milestones and sessions", () => {
  let mentee: Account;
  let mentor: Account;
  let mentorName = "";
  let menteeName = "";
  const stamp = Date.now().toString(36);
  const goal = `Pass the first accountancy exams ${stamp}`;
  const milestone = `Book the exam date ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["m75mentee", "m75mentor"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m75mentee: mentee, m75mentor: mentor } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] })).status()).toBe(200);
    await su.context().close();

    // A published mentor with weekly times, and an accepted request (both covered by the M7.2 and M7.4 specs).
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    const availability = [1, 2, 3, 4, 5, 6, 7].map((weekday) => ({ weekday, starts_at: "08:00", ends_at: "18:00" }));
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: `Accountant mentoring graduates ${stamp}`,
          bio: "Twelve years in audit and finance in Ndola. I mentor graduates looking for their first job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
          availability,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    const profileId = (await (await apiCall(m, "GET", `${API}/mentorship/mentor-profile`)).json()).data?.profile?.id;

    const y = await signedIn(browser, mentee);
    expect((await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const sent = await apiCall(y, "POST", `${API}/mentorship/requests`, {
      mentor_profile_id: profileId,
      objectives: "I want help preparing for my first accountancy exams.",
      frequency: "fortnightly",
      duration_months: 3,
      topics: [topics[0].id],
    });
    expect(sent.status(), await sent.text()).toBe(201);
    expect((await apiCall(m, "POST", `${API}/mentorship/requests/${(await sent.json()).data.id}/accept`)).status()).toBe(201);
    // Each person's name as the other sees it.
    mentorName = (await (await apiCall(y, "GET", `${API}/mentorship/mentorships`)).json()).data[0].other;
    menteeName = (await (await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`)).json()).data[0].other;
    expect(mentorName).not.toBe("");
    await y.context().close();
    await m.context().close();
  });

  test("the mentor proposes an agreement, the mentee accepts, and confirms a milestone", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/requests");
    await m.getByRole("link", { name: /^Open mentorship with / }).click();
    await expect(m).toHaveURL(/\/app\/mentorship\/m\//);
    const agreement = m.getByRole("region", { name: "Mentorship agreement" });
    await agreement.getByRole("button", { name: "Propose an agreement" }).click();
    const form = m.getByRole("form", { name: "New agreement version" });
    await form.getByRole("textbox", { name: "Goal 1", exact: true }).fill(goal);
    await expectNoSeriousA11yIssues(m, "mentorship page (mentor, agreement form)");
    expect(await smallTargets(m)).toEqual([]);
    await form.getByRole("button", { name: "Send for acceptance" }).click();
    await expect(agreement.getByText(/waiting for /)).toBeVisible();
    const workUrl = m.url();

    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    await y.getByRole("link", { name: `Open mentorship with ${mentorName}` }).click();
    await expect(y).toHaveURL(workUrl);
    await y.getByRole("button", { name: "Accept agreement version 1" }).click();
    await expect(y.getByText("Agreement version 1 is now in force.")).toBeVisible();
    await expect(y.getByRole("article", { name: `Goal: ${goal}` })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship page (mentee, agreement in force)");
    expect(await smallTargets(y)).toEqual([]);

    await m.reload();
    const goalCard = m.getByRole("article", { name: `Goal: ${goal}` });
    await goalCard.getByText("Add a milestone").click();
    const add = m.getByRole("form", { name: `New milestone for ${goal}` });
    await add.getByRole("textbox", { name: "Milestone", exact: true }).fill(milestone);
    await add.getByRole("button", { name: "Add milestone" }).click();
    await expect(m.getByText("Milestone added.")).toBeVisible();
    await m.getByRole("button", { name: `Mark done: ${milestone}` }).click();
    await expect(m.getByText("Waiting for the mentee to confirm")).toBeVisible();
    await m.screenshot({ path: path.join(EVIDENCE, "1-mentor-milestone.png"), fullPage: true });

    await y.reload();
    await y.getByRole("button", { name: `Confirm achieved: ${milestone}` }).click();
    await expect(y.getByText("1 of 1 milestones achieved")).toBeVisible();
    await y.screenshot({ path: path.join(EVIDENCE, "2-mentee-confirmed.png"), fullPage: true });

    // Either may pause; nothing new is arranged until it resumes.
    await y.getByRole("button", { name: "Pause mentorship" }).click();
    await expect(y.getByText(/The mentorship is paused\./)).toBeVisible();
    await openMentorshipTab(y, "Sessions"); // U6b: sessions have their own tab
    await expect(y.getByRole("button", { name: /free times$/ })).toHaveCount(0);
    await openMentorshipTab(y, "Overview");
    await y.getByRole("button", { name: "Resume mentorship" }).click();
    await expect(y.getByText("The mentorship has resumed.")).toBeVisible();
    await y.context().close();
    await m.context().close();
  });

  test("the mentee books a free time; the link is seen only on the session page", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/booking");
    const booking = m.getByRole("form", { name: "Booking settings" });
    await booking.getByRole("combobox", { name: "Session length" }).selectOption("45");
    await booking.getByRole("button", { name: "Save booking settings" }).click();
    await expect(m.getByText("Booking settings saved.")).toBeVisible();

    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    await y.getByRole("link", { name: `Open mentorship with ${mentorName}` }).click();
    await openMentorshipTab(y, "Sessions");
    const sessions = y.getByRole("region", { name: "Sessions" });
    await sessions.getByRole("button", { name: `Show ${mentorName}'s free times` }).click();
    const book = y.getByRole("form", { name: "Book a free time" });
    await expect(book.getByRole("combobox", { name: "Free time (45 minutes)" })).toBeVisible();
    await book.getByRole("textbox", { name: "Session title (optional)" }).fill("Exam plan");
    await expectNoSeriousA11yIssues(y, "mentorship page (mentee, booking)");
    expect(await smallTargets(y)).toEqual([]);
    await book.getByRole("button", { name: "Book this time" }).click();
    await expect(y.getByText("Session booked. It is in your upcoming sessions.")).toBeVisible();
    await sessions.getByRole("link", { name: /^Open session: Exam plan/ }).click();
    await expect(y).toHaveURL(/\/app\/mentorship\/sessions\//);
    const sessionUrl = y.url();
    await expect(y.getByText("Your mentor adds the meeting link before the session.")).toBeVisible();

    const download = y.waitForEvent("download");
    await y.getByRole("button", { name: "Add to my calendar" }).click();
    const file = await (await download).path();
    const ics = readFileSync(file, "utf8");
    expect(ics).toContain("BEGIN:VEVENT");
    expect(ics).toContain("SUMMARY:YTP mentorship: Exam plan");
    expect(ics).not.toContain("meet.google.com");

    await m.goto(sessionUrl);
    const link = m.getByRole("form", { name: "Session meeting link" });
    await link.getByRole("textbox", { name: "Link to your Google Meet, Zoom or Teams meeting" }).fill("https://example.com/meet");
    await link.getByRole("button", { name: "Save link" }).click();
    await expect(m.getByText(/Use a link from one of the allowed meeting services/).first()).toBeVisible();
    await link.getByRole("textbox", { name: "Link to your Google Meet, Zoom or Teams meeting" }).fill(LINK);
    await link.getByRole("button", { name: "Save link" }).click();
    await expect(m.getByText("Meeting link saved.")).toBeVisible();
    await expect(m.getByRole("link", { name: "Join on Google Meet (opens in a new tab)" })).toHaveAttribute("href", LINK);
    await expectNoSeriousA11yIssues(m, "session page (mentor)");
    expect(await smallTargets(m)).toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "3-session-mentor.png"), fullPage: true });

    await y.reload();
    await expect(y.getByRole("link", { name: "Join on Google Meet (opens in a new tab)" })).toHaveAttribute("href", LINK);
    await expect(y.getByText(`${mentorName} (mentor)`)).toBeVisible();
    await y.goto("/app/mentorship");
    await expect(y.locator("main")).not.toContainText(LINK);

    // The mentee asks for a new time; the mentor accepts it; the mentee then cancels.
    await y.goto(sessionUrl);
    await y.getByText("Ask for a new time").click();
    const move = y.getByRole("form", { name: "New session time" });
    await move.getByLabel(/^New start/).fill(lusakaInput(6, 15));
    await move.getByRole("button", { name: "Send new time" }).click();
    await expect(y.getByText("New time sent for confirmation.")).toBeVisible();
    await m.reload();
    await m.getByRole("button", { name: "Accept the new time" }).click();
    await expect(m.getByText("The session has moved to the new time.")).toBeVisible();
    await expect(m.getByText(/15:00 \(Africa\/Lusaka\)/).first()).toBeVisible();
    await y.reload();
    await y.getByRole("textbox", { name: "Reason (optional)" }).fill("My exam date moved");
    await y.getByRole("button", { name: "Cancel session" }).click();
    await expect(y.getByText("The session is cancelled.")).toBeVisible();
    await expect(y.getByRole("link", { name: /Join on/ })).toHaveCount(0);
    await y.screenshot({ path: path.join(EVIDENCE, "4-session-cancelled.png"), fullPage: true });
    await y.context().close();
    await m.context().close();
    expect(menteeName).not.toBe("");
  });

  test("staff manage the meeting services", async ({ browser }) => {
    test.setTimeout(120_000);
    const su = await signedIn(browser, loadState().admin);
    await su.setViewportSize(MOBILE);
    await su.goto("/app/admin");
    await su.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Meeting services/ }).click();
    await expect(su).toHaveURL(/\/app\/admin\/mentorship\/meeting-providers$/);
    const list = su.getByRole("list", { name: "Meeting services" });
    await expect(list).toContainText("Google Meet");
    const add = su.getByRole("form", { name: "Add a meeting service" });
    await add.getByRole("textbox", { name: "Service name" }).fill(`Jitsi ${stamp}`);
    await add.getByRole("textbox", { name: /^Host names/ }).fill("https://meet.jit.si");
    await add.getByRole("button", { name: "Add service" }).click();
    await expect(su.getByText(/Give a host name such as/).first()).toBeVisible();
    await add.getByRole("textbox", { name: /^Host names/ }).fill("meet.jit.si");
    await add.getByRole("button", { name: "Add service" }).click();
    await expect(su.getByText("Meeting service added.")).toBeVisible();
    await su.getByRole("button", { name: `Switch off Jitsi ${stamp}` }).click();
    await expect(su.getByText(`Jitsi ${stamp} is switched off for new links.`)).toBeVisible();
    await expectNoSeriousA11yIssues(su, "meeting services (staff)");
    expect(await smallTargets(su)).toEqual([]);
    await su.screenshot({ path: path.join(EVIDENCE, "5-meeting-services.png"), fullPage: true });
    await su.context().close();
  });
});
