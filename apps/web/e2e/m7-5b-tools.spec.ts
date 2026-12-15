import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser, openMentorshipTab } from "./support";

/**
 * M7.5b acceptance in the browser (M7_5_PLAN §4.5, D-161), on the isolated database. One mentor with two
 * mentees. With the first mentee: an action item done, a private note the mentor never sees, a reflection
 * shared and then unshared, the agenda and a shared note on a session in progress, and the timeline. The
 * mentor invites both mentees to a group session; one accepts and one declines. The second mentorship
 * ends and its mentee downloads the summary PDF. Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-5b-tools");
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

/** A datetime-local value some days ahead, in Africa/Lusaka (UTC+2, no daylight saving). */
function lusakaInput(daysAhead: number, hour: number): string {
  const d = new Date(Date.now() + daysAhead * 86_400_000);
  const day = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka", year: "numeric", month: "2-digit", day: "2-digit" }).format(d);
  return `${day}T${String(hour).padStart(2, "0")}:00`;
}

test.describe.serial("M7.5b: between sessions", () => {
  let mentor: Account;
  let first: Account;
  let second: Account;
  let mentorName = "";
  let firstName = "";
  let secondName = "";
  let firstMentorship = "";
  let secondMentorship = "";
  let sessionId = "";
  const stamp = Date.now().toString(36);
  const action = `Send three applications ${stamp}`;
  const secret = `Private worry about fees ${stamp}`;
  const reflection = `The mock interview helped ${stamp}`;
  const groupTitle = `CV clinic ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m75bmentor", "m75bfirst", "m75bsecond"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m75bmentor: mentor, m75bfirst: first, m75bsecond: second } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] })).status()).toBe(200);
    await su.context().close();

    // A published mentor and two accepted requests (covered by the M7.2 and M7.4 specs).
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    const availability = [1, 2, 3, 4, 5, 6, 7].map((weekday) => ({ weekday, starts_at: "08:00", ends_at: "18:00" }));
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: `Engineer mentoring graduates ${stamp}`,
          bio: "Ten years in civil engineering in Kitwe. I mentor graduates looking for their first job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
          availability,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    const profileId = (await (await apiCall(m, "GET", `${API}/mentorship/mentor-profile`)).json()).data?.profile?.id;

    const ids: string[] = [];
    for (const person of [first, second]) {
      const y = await signedIn(browser, person);
      expect((await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
      const sent = await apiCall(y, "POST", `${API}/mentorship/requests`, {
        mentor_profile_id: profileId,
        objectives: "I want help finding my first engineering job.",
        frequency: "fortnightly",
        duration_months: 3,
        topics: [topics[0].id],
      });
      expect(sent.status(), await sent.text()).toBe(201);
      expect((await apiCall(m, "POST", `${API}/mentorship/requests/${(await sent.json()).data.id}/accept`)).status()).toBe(201);
      const mine = (await (await apiCall(y, "GET", `${API}/mentorship/mentorships`)).json()).data[0];
      ids.push(mine.id);
      mentorName = mine.other;
      await y.context().close();
    }
    [firstMentorship, secondMentorship] = ids;
    const rows: { id: string; other: string }[] = (await (await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`)).json()).data;
    firstName = rows.find((r) => r.id === firstMentorship)?.other ?? "";
    secondName = rows.find((r) => r.id === secondMentorship)?.other ?? "";
    expect([mentorName, firstName, secondName]).not.toContain("");

    // A scheduled session with the first mentee, moved to now so that shared notes are open (isolated database only).
    const proposed = await apiCall(m, "POST", `${API}/mentorship/mentorships/${firstMentorship}/sessions`, {
      mode: "propose",
      starts_at: new Date(Date.now() + 3 * 86_400_000).toISOString(),
      duration_minutes: 60,
      title: `Interview practice ${stamp}`,
    });
    expect(proposed.status(), await proposed.text()).toBe(201);
    sessionId = (await proposed.json()).data.id;
    const y = await signedIn(browser, first);
    expect((await apiCall(y, "POST", `${API}/mentorship/sessions/${sessionId}/confirm`)).status()).toBe(200);
    await y.context().close();
    await m.context().close();
    const moved = artisan([
      "tinker",
      "--execute",
      `if (DB::connection()->getDatabaseName() !== 'ytp_e2e') { throw new RuntimeException('not ytp_e2e'); } ` +
        `DB::table('mentorship_sessions')->where('id', '${sessionId}')->update(['starts_at' => now()->subMinutes(20), 'ends_at' => now()->addMinutes(40)]); echo 'moved';`,
    ]);
    expect(moved).toContain("moved");
  });

  test("action items, a private note and a reflection shared then unshared", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${firstMentorship}?tab=actions`);
    const actions = m.getByRole("region", { name: "Action items" });
    const add = actions.getByRole("form", { name: "Add an action item" });
    await add.getByRole("textbox", { name: "What needs doing" }).fill(action);
    await add.getByRole("combobox", { name: "Who does it" }).selectOption({ label: firstName });
    await add.getByRole("button", { name: "Add action item" }).click();
    await expect(m.getByText("Action item added.")).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentorship page (mentor, tools)");
    expect(await smallTargets(m)).toEqual([]);

    const y = await signedIn(browser, first);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    // The mentorship row (U6a: on My mentorships).
    await expect(y.getByText("1 open action", { exact: true })).toBeVisible();
    await y.getByRole("link", { name: `Open mentorship with ${mentorName}` }).click();
    await openMentorshipTab(y, "Action items");
    await y.getByRole("region", { name: "Action items" }).getByRole("checkbox", { name: new RegExp(action) }).click();
    await expect(y.getByText("Marked done.")).toBeVisible();

    await openMentorshipTab(y, "Notes and reflections");
    const notes = y.getByRole("region", { name: "My private notes" });
    const addNote = notes.getByRole("form", { name: "Add a private note" });
    await addNote.getByRole("textbox", { name: "New note (only you see it)" }).fill(secret);
    await addNote.getByRole("button", { name: "Save private note" }).click();
    await expect(y.getByText("Private note saved.")).toBeVisible();
    await expect(notes).toContainText(secret);

    const reflections = y.getByRole("region", { name: "Reflections" });
    const write = reflections.getByRole("form", { name: "Write a reflection" });
    await write.getByRole("textbox", { name: "What are you learning?" }).fill(reflection);
    await write.getByRole("button", { name: "Save reflection" }).click();
    await expect(y.getByText("Reflection saved. Only you can see it.")).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship page (mentee, tools)");
    expect(await smallTargets(y)).toEqual([]);

    await m.goto(`/app/mentorship/m/${firstMentorship}?tab=notes`);
    await expect(m.getByRole("main")).not.toContainText(secret);
    await expect(m.getByRole("main")).not.toContainText(reflection);

    await reflections.getByRole("button", { name: "Share with my mentor" }).click();
    await expect(y.getByText("Your mentor can now see this reflection.")).toBeVisible();
    await m.reload(); // still on Notes and reflections
    await expect(m.getByRole("region", { name: "Reflections" })).toContainText(reflection);
    await openMentorshipTab(m, "Timeline");
    await expect(m.getByRole("region", { name: "Progress timeline" })).toContainText("The mentee shared a reflection.");
    await expect(m.getByRole("region", { name: "Progress timeline" })).toContainText(`Action done: ${action}`);
    await m.screenshot({ path: path.join(EVIDENCE, "1-mentor-tools.png"), fullPage: true });

    await reflections.getByRole("button", { name: "Stop sharing" }).click();
    await expect(y.getByText("This reflection is private again.")).toBeVisible();
    await m.goto(`/app/mentorship/m/${firstMentorship}?tab=notes`);
    await expect(m.getByRole("main")).not.toContainText(reflection);
    await y.screenshot({ path: path.join(EVIDENCE, "2-mentee-tools.png"), fullPage: true });
    await y.context().close();
    await m.context().close();
  });

  test("the agenda and shared notes of a session in progress", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, first);
    await y.setViewportSize(MOBILE);
    await y.goto(`/app/mentorship/sessions/${sessionId}`);
    const tools = y.getByRole("region", { name: "Agenda and shared notes" });
    const agenda = tools.getByRole("form", { name: "Add to the agenda" });
    await agenda.getByRole("textbox", { name: "Agenda item" }).fill("Practise the opening question");
    await agenda.getByRole("button", { name: "Add item" }).click();
    await expect(y.getByText("Added to the agenda.")).toBeVisible();
    const note = tools.getByRole("form", { name: "Write your shared note" });
    await note.getByRole("textbox", { name: "Your note for everyone in the session" }).fill("I will rewrite my answer about teamwork.");
    await note.getByRole("button", { name: "Save note" }).click();
    await expect(y.getByText("Your shared note is saved.")).toBeVisible();
    await expectNoSeriousA11yIssues(y, "session page (mentee, agenda and notes)");
    expect(await smallTargets(y)).toEqual([]);

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/sessions/${sessionId}`);
    const mentorTools = m.getByRole("region", { name: "Agenda and shared notes" });
    await mentorTools.getByRole("checkbox", { name: /Practise the opening question/ }).click();
    await expect(mentorTools.getByRole("checkbox", { name: /Practise the opening question/ })).toBeChecked();
    await expect(mentorTools).toContainText("I will rewrite my answer about teamwork.");
    await expect(mentorTools).toContainText(firstName);
    await m.screenshot({ path: path.join(EVIDENCE, "3-session-notes.png"), fullPage: true });
    await y.context().close();
    await m.context().close();
  });

  test("a group session: one mentee accepts and one declines", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/sessions");
    const groups = m.getByRole("region", { name: "Group sessions" });
    const form = groups.getByRole("form", { name: "Create a group session" });
    await form.getByRole("checkbox", { name: firstName }).check();
    await form.getByRole("checkbox", { name: secondName }).check();
    await form.getByRole("textbox", { name: "Session title" }).fill(groupTitle);
    await form.getByLabel(/^Starts/).fill(lusakaInput(4, 10));
    await expectNoSeriousA11yIssues(m, "mentor workspace (group session form)");
    expect(await smallTargets(m)).toEqual([]);
    await form.getByRole("button", { name: "Create and invite" }).click();
    await expect(m.getByText("Group session created. Your mentees have been invited.")).toBeVisible();
    await expect(groups.getByRole("link", { name: `Open group session “${groupTitle}”` })).toBeVisible();

    const y = await signedIn(browser, first);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    await y.getByRole("link", { name: `Open group session “${groupTitle}”` }).click();
    await expect(y).toHaveURL(/\/app\/mentorship\/sessions\//);
    await y.getByRole("button", { name: "Accept the invitation" }).click();
    await expect(y.getByText(/You have accepted\./)).toBeVisible();
    await expect(y.getByText(`${secondName} (mentee, not yet confirmed)`)).toBeVisible();
    await expectNoSeriousA11yIssues(y, "group session page (mentee)");
    expect(await smallTargets(y)).toEqual([]);

    const z = await signedIn(browser, second);
    await z.setViewportSize(MOBILE);
    await z.goto(y.url());
    await z.getByRole("button", { name: "Decline the invitation" }).click();
    await expect(z.getByText("You will not take part in this group session.")).toBeVisible();
    await y.reload();
    await expect(y.getByText(`${secondName} (mentee, declined)`)).toBeVisible();
    await y.screenshot({ path: path.join(EVIDENCE, "4-group-session.png"), fullPage: true });
    await y.context().close();
    await z.context().close();
    await m.context().close();
  });

  test("the summary PDF after the mentorship ends", async ({ browser }) => {
    test.setTimeout(120_000);
    const z = await signedIn(browser, second);
    await z.setViewportSize(MOBILE);
    expect((await apiCall(z, "POST", `${API}/mentorship/mentorships/${secondMentorship}/end`, { note: "Thank you" })).status()).toBe(200);
    await z.goto(`/app/mentorship/m/${secondMentorship}`);
    const summary = z.getByRole("region", { name: "Mentorship summary" });
    await expect(summary).toContainText("It is not a certificate");
    const download = z.waitForEvent("download");
    await summary.getByRole("button", { name: "Download the summary (PDF)" }).click();
    const file = await (await download).path();
    expect(readFileSync(file).subarray(0, 4).toString("latin1")).toBe("%PDF");
    await expectNoSeriousA11yIssues(z, "mentorship page (ended, summary)");
    expect(await smallTargets(z)).toEqual([]);
    await z.screenshot({ path: path.join(EVIDENCE, "5-summary.png"), fullPage: true });
    await z.context().close();

    const m = await signedIn(browser, mentor);
    await m.goto(`/app/mentorship/m/${secondMentorship}`);
    await expect(m.getByRole("region", { name: "Mentorship summary" })).toBeVisible();
    await expect(m.getByRole("button", { name: "Download the summary (PDF)" })).toHaveCount(0);
    await m.context().close();
  });
});
