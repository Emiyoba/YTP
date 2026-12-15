import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser, openMentorshipTab } from "./support";

/**
 * M7.8b acceptance in the browser (M7_8_PLAN §4.4, D-189, Q7 to Q13), on the isolated database. A running
 * programme with one matched participant is set up through the API (the M7.7a spec covers that in the browser).
 * The mentor writes to the mentee and withdraws a message; the mentee sees the unread count in the list, reads
 * and replies (with the online-only warning); the manager posts an announcement, which the participant and the
 * mentor see. Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-8b-messages");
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

function addDays(day: string, days: number): string {
  const d = new Date(`${day}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

test.describe.serial("M7.8b: mentorship messages and programme announcements", () => {
  let manager: Account;
  let mentor: Account;
  let mentee: Account;
  let orgId = "";
  let mentorshipId = "";
  let mentorName = "";
  const stamp = Date.now().toString(36);
  const title = `Graduate engineers ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(360_000);
    const made: Record<string, Account> = {};
    for (const label of ["m78bmanager", "m78bmentor", "m78bmentee"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m78bmanager: manager, m78bmentor: mentor, m78bmentee: mentee } = made);
    const su = await signedIn(browser, loadState().admin);
    const ids: Record<string, string> = {};
    for (const [label, account, roles] of [
      ["manager", manager, ["client", "employer"]],
      ["mentor", mentor, ["client", "mentor"]],
    ] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      ids[label] = list.data[0].id;
      await ok(await apiCall(su, "PUT", `${API}/admin/users/${ids[label]}/roles`, { roles }));
    }
    await su.context().close();

    const o = await signedIn(browser, manager);
    orgId = (await ok(await apiCall(o, "POST", `${API}/employer/organisations`, { name: `Kitwe Mentors ${stamp}`, type: "ngo", contact_email: manager.email }), 201)).data.id;
    const topics = (await ok(await apiCall(o, "GET", `${API}/mentorship/topics`))).data;
    const languages = (await ok(await apiCall(o, "GET", `${API}/reference/languages`))).data;
    // The organisation is verified and offers mentorship (M7.3); its owner manages and coordinates programmes; the mentor is affiliated.
    const M = "App\\Modules\\Mentorship\\Models";
    const OM = "App\\Modules\\Opportunities\\Models\\OrganisationMember";
    artisan([
      "tinker",
      "--execute",
      `DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'pending']);` +
        ` DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);` +
        ` $m = ${OM}::where('organisation_id', '${orgId}')->where('user_id', '${ids.manager}')->firstOrFail();` +
        ` foreach (['mentorship.programme_manager', 'mentorship.coordinator'] as $k) { ${M}\\OrganisationMemberPermission::create(['organisation_member_id' => $m->id, 'permission' => $k, 'granted_by' => '${ids.manager}', 'granted_at' => now()]); }` +
        ` $p = ${M}\\OrganisationMentorshipProfile::create(['organisation_id' => '${orgId}', 'summary' => 'We mentor young engineers starting their careers in the Copperbelt.']);` +
        ` $p->forceFill(['status' => 'published', 'published_at' => now()])->save(); $p->topics()->sync(['${topics[0].id}']); $p->languages()->sync(['${languages[0].id}']);` +
        ` ${M}\\MentorAffiliation::create(['organisation_id' => '${orgId}', 'user_id' => '${ids.mentor}', 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);`,
    ]);

    const m = await signedIn(browser, mentor);
    await ok(await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));
    await ok(
      await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
        headline: `Civil engineer mentoring graduates ${stamp}`,
        bio: "Fifteen years building roads in Kitwe. I mentor graduates looking for their first engineering job.",
        topics: [topics[0].id],
        languages: [languages[0].id],
        discoverable: true,
      }),
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`));
    const y = await signedIn(browser, mentee);
    await ok(await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));

    // A running programme with one matched participant.
    const base = `${API}/employer/organisations/${orgId}/mentorship/programmes`;
    const today = new Date().toLocaleDateString("en-CA", { timeZone: "Africa/Lusaka" });
    const programmeId = (
      await ok(
        await apiCall(o, "POST", base, {
          title,
          summary: "Six months of mentoring for new engineers.",
          description: "Each participant is matched with an experienced engineer for six months.",
          objectives: null,
          eligibility: ["A recent engineering graduate"],
          admission: "first_come",
          places: 5,
          per_mentor_limit: null,
          applications_open_on: today,
          applications_close_on: addDays(today, 10),
          starts_on: addDays(today, 14),
          ends_on: addDays(today, 180),
          topics: [topics[0].id],
        }),
        201,
      )
    ).data.id;
    await ok(await apiCall(o, "POST", `${base}/${programmeId}/mentors`, { user_id: ids.mentor }), 201);
    const invitation = (await ok(await apiCall(m, "GET", `${API}/mentorship/programme-mentoring`))).data.invitations[0].id;
    await ok(await apiCall(m, "POST", `${API}/mentorship/programme-invitations/${invitation}/accept`));
    await ok(await apiCall(o, "POST", `${base}/${programmeId}/actions/publish`));
    const application = (
      await ok(
        await apiCall(y, "POST", `${API}/mentorship/programmes/${programmeId}/applications`, {
          statement: "I graduated in civil engineering last year and want help finding my first job.",
          eligibility_confirmed: true,
        }),
        201,
      )
    ).data.id;
    await ok(await apiCall(y, "POST", `${API}/mentorship/programme-applications/${application}/confirm`));
    await ok(await apiCall(o, "POST", `${base}/${programmeId}/actions/start`));
    const member = (await ok(await apiCall(o, "GET", `${base}/${programmeId}`))).data.members[0].id;
    await ok(await apiCall(o, "POST", `${base}/${programmeId}/members/${member}/offer`, { mentor_id: ids.mentor }));
    mentorshipId = (await ok(await apiCall(m, "POST", `${API}/mentorship/programme-offers/${member}/accept`), 201)).data.mentorship_id;
    mentorName = (await ok(await apiCall(y, "GET", `${API}/mentorship/mentorships/${mentorshipId}`))).data.other;
    for (const p of [o, m, y]) await p.context().close();
  });

  test("the mentor writes to the mentee and withdraws a message", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${mentorshipId}?tab=messages`);
    const messages = m.getByRole("region", { name: "Messages" });
    await expect(messages.getByText("No messages yet.")).toBeVisible();
    await expect(messages.getByText(/Only you and .+ can read these messages/)).toBeVisible();

    const send = messages.getByRole("form", { name: "Send a message" });
    await send.getByRole("textbox").fill("Welcome! What would you like to work on first?");
    await send.getByRole("button", { name: "Send message" }).click();
    await expect(messages.getByText("Message sent.")).toBeVisible();
    await send.getByRole("textbox").fill("Sorry, wrong mentorship.");
    await send.getByRole("button", { name: "Send message" }).click();
    const conversation = messages.getByRole("list", { name: "Conversation" });
    await expect(conversation.getByText("Sorry, wrong mentorship.")).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentorship messages");
    expect(await smallTargets(m)).toEqual([]);

    await conversation.getByRole("listitem").last().getByRole("button", { name: "Withdraw message" }).click();
    await expect(messages.getByText(/Message withdrawn\. The other person/)).toBeVisible();
    await expect(conversation.getByText("Message withdrawn", { exact: true })).toBeVisible();
    await expect(conversation.getByText("Sorry, wrong mentorship.")).toHaveCount(0);
    await m.screenshot({ path: path.join(EVIDENCE, "1-mentor-messages.png"), fullPage: true });
    await m.context().close();
  });

  test("the mentee sees the unread count, reads and replies with the online-only warning", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    const row = y.getByRole("article", { name: `Mentorship with ${mentorName}` });
    await expect(row.getByText("1 unread message")).toBeVisible();
    await row.getByRole("link", { name: `Open mentorship with ${mentorName}` }).click();
    await expect(y).toHaveURL(new RegExp(`/app/mentorship/m/${mentorshipId}$`));
    await openMentorshipTab(y, "Messages"); // U6b: the conversation is marked read only here

    const messages = y.getByRole("region", { name: "Messages" });
    const conversation = messages.getByRole("list", { name: "Conversation" });
    await expect(conversation.getByText("Welcome! What would you like to work on first?")).toBeVisible();
    await expect(conversation.getByText("Message withdrawn", { exact: true })).toBeVisible();
    const send = messages.getByRole("form", { name: "Send a message" });
    await send.getByRole("textbox").fill("My CV, please. You can call me on 0977 123 456.");
    await send.getByRole("button", { name: "Send message" }).click();
    await expect(messages.getByText(/YTP mentorship is online only/)).toBeVisible();
    await expect(conversation.getByText("My CV, please.", { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentee messages");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "2-mentee-messages.png"), fullPage: true });

    // Opening the conversation marked it read.
    await y.goto("/app/mentorship/mentorships");
    await expect(y.getByRole("article", { name: `Mentorship with ${mentorName}` }).getByText(/unread message/)).toHaveCount(0);
    await y.context().close();
  });

  test("the manager posts an announcement that the participant and the mentor see", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/mentorship`);
    await o.waitForLoadState("networkidle");
    const region = o.getByRole("region", { name: "Programmes" });
    await region.getByRole("button", { name: `Open ${title}` }).click();
    const card = region.getByRole("article", { name: `Programme ${title}` });
    await card.getByRole("button", { name: new RegExp(`^Run ${title}`) }).click();
    await card.getByRole("group", { name: `Parts of running ${title}` }).getByRole("button", { name: "Announcements" }).click();

    const post = card.getByRole("form", { name: `Post an announcement in ${title}` });
    await post.getByLabel("Send to").selectOption("both");
    await post.getByLabel("Announcement text").fill(`Our first group session is next week ${stamp}.`);
    await post.getByRole("button", { name: "Post announcement" }).click();
    await expect(card.getByText("Announcement posted.", { exact: false })).toBeVisible();
    await expect(card.getByRole("list", { name: "Announcements" }).getByText(`Our first group session is next week ${stamp}.`)).toBeVisible();
    await expectNoSeriousA11yIssues(o, "programme announcements");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "3-manager-announcement.png"), fullPage: true });
    await o.context().close();

    const y = await signedIn(browser, mentee);
    await y.goto("/app/mentorship/organisations");
    const application = y.getByRole("article", { name: `Application to ${title}` });
    await expect(application.getByText(`Our first group session is next week ${stamp}.`)).toBeVisible();
    await expect(application.getByText(/from Kitwe Mentors/)).toBeVisible();
    await y.context().close();

    const m = await signedIn(browser, mentor);
    await m.goto("/app/mentor/programmes");
    await expect(m.getByRole("article", { name: `Programme ${title}` }).getByText(`Our first group session is next week ${stamp}.`)).toBeVisible();
    await m.context().close();
  });
});
