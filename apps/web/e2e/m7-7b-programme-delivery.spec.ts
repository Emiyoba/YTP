import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.7b acceptance in the browser (M7_7_PLAN §4.3 to §4.7, D-179, P10 to P14), on the isolated database. A
 * running programme with one matched participant is set up through the API (the M7.7a spec covers that in the
 * browser). The manager adds a module, a suggested milestone and a programme session; the participant sees the
 * session without other participants' names and accepts; the mentor adds the suggested milestone to a goal; a
 * supporting organisation is invited and accepts; the manager opens the dashboard.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-7b-programme-delivery");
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

async function apiCall(page: Page, method: "GET" | "PUT" | "POST" | "DELETE", url: string, data?: unknown) {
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

/** Opens the programme on the organisation page and the "Run …" panel. */
async function runPanel(page: Page, orgId: string, title: string) {
  await page.goto(`/app/employer/organisations/${orgId}/mentorship`);
  await page.waitForLoadState("networkidle");
  const region = page.getByRole("region", { name: "Programmes" });
  await region.getByRole("button", { name: `Open ${title}` }).click();
  const card = region.getByRole("article", { name: `Programme ${title}` });
  await card.getByRole("button", { name: new RegExp(`^Run ${title}`) }).click();
  const group = card.getByRole("group", { name: `Parts of running ${title}` });
  await expect(group).toBeVisible();
  return { card, group };
}

test.describe.serial("M7.7b: running a programme", () => {
  let manager: Account;
  let mentor: Account;
  let mentee: Account;
  let sponsor: Account;
  let orgId = "";
  let sponsorId = "";
  let programmeId = "";
  let mentorshipId = "";
  const stamp = Date.now().toString(36);
  const title = `Graduate engineers ${stamp}`;
  const moduleTitle = `Writing a CV ${stamp}`;
  const sponsorName = `Copper Foundation ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(360_000);
    const made: Record<string, Account> = {};
    for (const label of ["m77bmanager", "m77bmentor", "m77bmentee", "m77bsponsor"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m77bmanager: manager, m77bmentor: mentor, m77bmentee: mentee, m77bsponsor: sponsor } = made);
    const su = await signedIn(browser, loadState().admin);
    const ids: Record<string, string> = {};
    for (const [label, account, roles] of [
      ["manager", manager, ["client", "employer"]],
      ["mentor", mentor, ["client", "mentor"]],
      ["sponsor", sponsor, ["client", "employer"]],
    ] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      ids[label] = list.data[0].id;
      await ok(await apiCall(su, "PUT", `${API}/admin/users/${ids[label]}/roles`, { roles }));
    }
    await su.context().close();

    const o = await signedIn(browser, manager);
    orgId = (await ok(await apiCall(o, "POST", `${API}/employer/organisations`, { name: `Ndola Mentors ${stamp}`, type: "ngo", contact_email: manager.email }), 201)).data.id;
    const topics = (await ok(await apiCall(o, "GET", `${API}/mentorship/topics`))).data;
    const languages = (await ok(await apiCall(o, "GET", `${API}/reference/languages`))).data;
    const s = await signedIn(browser, sponsor);
    sponsorId = (await ok(await apiCall(s, "POST", `${API}/employer/organisations`, { name: sponsorName, type: "ngo", contact_email: sponsor.email }), 201)).data.id;
    await s.context().close();

    // Both organisations verified (M7.3); the programme's organisation offers mentorship and its owner holds the
    // programme manager, coordinator and content manager keys; the sponsor supports mentorship and its owner is
    // its mentorship administrator. A published organisation module (M7.6b) and an affiliated mentor.
    const M = "App\\Modules\\Mentorship\\Models";
    const OM = "App\\Modules\\Opportunities\\Models\\OrganisationMember";
    artisan([
      "tinker",
      "--execute",
      `foreach ([['${orgId}', 'offers'], ['${sponsorId}', 'supports']] as [$o, $mode]) { DB::table('organisations')->where('id', $o)->update(['verification_status' => 'pending']);` +
        ` DB::table('organisations')->where('id', $o)->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'mentorship_mode' => $mode]); }` +
        ` $m = ${OM}::where('organisation_id', '${orgId}')->where('user_id', '${ids.manager}')->firstOrFail();` +
        ` foreach (['mentorship.programme_manager', 'mentorship.coordinator', 'mentorship.content_manager'] as $k) { ${M}\\OrganisationMemberPermission::create(['organisation_member_id' => $m->id, 'permission' => $k, 'granted_by' => '${ids.manager}', 'granted_at' => now()]); }` +
        ` $sm = ${OM}::where('organisation_id', '${sponsorId}')->where('user_id', '${ids.sponsor}')->firstOrFail();` +
        ` ${M}\\OrganisationMemberPermission::create(['organisation_member_id' => $sm->id, 'permission' => 'mentorship.admin', 'granted_by' => '${ids.sponsor}', 'granted_at' => now()]);` +
        ` $p = ${M}\\OrganisationMentorshipProfile::create(['organisation_id' => '${orgId}', 'summary' => 'We mentor young engineers starting their careers in the Copperbelt.']);` +
        ` $p->forceFill(['status' => 'published', 'published_at' => now()])->save(); $p->topics()->sync(['${topics[0].id}']); $p->languages()->sync(['${languages[0].id}']);` +
        ` ${M}\\MentorAffiliation::create(['organisation_id' => '${orgId}', 'user_id' => '${ids.mentor}', 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);` +
        ` $mod = ${M}\\MentorshipModule::create(['owner_organisation_id' => '${orgId}', 'title' => '${moduleTitle}', 'status' => 'published', 'revision' => 1, 'published_at' => now()]);` +
        ` ${M}\\MentorshipModuleItem::create(['module_id' => $mod->id, 'position' => 1, 'kind' => 'activity', 'title' => 'Draft your CV', 'required' => true]);`,
    ]);

    const m = await signedIn(browser, mentor);
    await ok(await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));
    await ok(
      await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
        headline: `Civil engineer mentoring graduates ${stamp}`,
        bio: "Fifteen years building roads in Ndola. I mentor graduates looking for their first engineering job.",
        topics: [topics[0].id],
        languages: [languages[0].id],
        discoverable: true,
      }),
    );
    await ok(await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`));
    const y = await signedIn(browser, mentee);
    await ok(await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true }));

    // A running programme with one matched participant (the M7.7a spec covers these steps in the browser).
    const base = `${API}/employer/organisations/${orgId}/mentorship/programmes`;
    const today = new Date().toLocaleDateString("en-CA", { timeZone: "Africa/Lusaka" });
    programmeId = (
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
    // An accepted agreement with one goal (M7.5a).
    const proposed = await ok(
      await apiCall(m, "POST", `${API}/mentorship/mentorships/${mentorshipId}/agreements`, {
        frequency: "fortnightly",
        expected_months: 3,
        communication: "Messages in YTP between sessions.",
        ground_rules: (await ok(await apiCall(m, "GET", `${API}/mentorship/mentorships/${mentorshipId}`))).data.default_ground_rules,
        goals: [{ title: "Find a first engineering job" }],
      }),
      201,
    );
    await ok(await apiCall(y, "POST", `${API}/mentorship/agreements/${proposed.data.proposal.id}/accept`));
    for (const p of [o, m, y]) await p.context().close();
  });

  test("the manager adds a module, a suggested milestone and a programme session", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    const { card, group } = await runPanel(o, orgId, title);

    // Resources (P10): the module reaches the programme's mentorship.
    const add = card.getByRole("form", { name: `Add a resource to ${title}` });
    await add.getByLabel("Published module or library item").selectOption({ label: moduleTitle });
    await add.getByRole("button", { name: "Add to the programme" }).click();
    await expect(card.getByText("Added. Every mentorship in the programme now has it", { exact: false })).toBeVisible();
    await expect(card.getByRole("button", { name: `Remove ${moduleTitle}` })).toBeVisible();
    await expectNoSeriousA11yIssues(o, "programme resources");
    expect(await smallTargets(o)).toEqual([]);

    // Suggested milestones (P12).
    await group.getByRole("button", { name: "Suggested milestones" }).click();
    const suggest = card.getByRole("form", { name: `Suggest a milestone for ${title}` });
    await suggest.getByLabel("Milestone", { exact: true }).fill("Send five applications");
    await suggest.getByLabel(/^What done looks like/).fill("Five applications sent");
    await suggest.getByLabel(/^Suggested week/).fill("4");
    await suggest.getByRole("button", { name: "Add suggested milestone" }).click();
    await expect(card.getByText("Suggested milestone added.", { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(o, "suggested milestones");
    expect(await smallTargets(o)).toEqual([]);

    // A programme session (P11) for all participants.
    await group.getByRole("button", { name: "Sessions" }).click();
    const session = card.getByRole("form", { name: "Arrange a programme session" });
    await session.getByLabel("Session title").fill("Programme welcome session");
    const tomorrow = addDays(new Date().toLocaleDateString("en-CA", { timeZone: "Africa/Lusaka" }), 2);
    await session.getByLabel(/^Starts/).fill(`${tomorrow}T14:00`);
    await expectNoSeriousA11yIssues(o, "programme session form");
    expect(await smallTargets(o)).toEqual([]);
    await session.getByRole("button", { name: "Send invitations" }).click();
    await expect(card.getByText("Invitations sent.", { exact: false })).toBeVisible();
    await expect(card.getByRole("link", { name: "Open Programme welcome session" })).toBeVisible();
    await o.screenshot({ path: path.join(EVIDENCE, "programme-delivery-390.png"), fullPage: true });
    await o.context().close();
  });

  test("the participant sees the session without other names; the mentor adopts the suggested milestone", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    const sessionId = (await ok(await apiCall(o, "GET", `${API}/employer/organisations/${orgId}/mentorship/programmes/${programmeId}/delivery`))).data.sessions[0].id;
    await o.context().close();

    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto(`/app/mentorship/sessions/${sessionId}`);
    await y.waitForLoadState("networkidle");
    await expect(y.getByText(title, { exact: false }).first()).toBeVisible();
    await expect(y.getByText("Other participants' names are not shown", { exact: false })).toBeVisible();
    await y.getByRole("button", { name: "Accept the invitation" }).click();
    await expect(y.getByText("You have accepted. The meeting link shows here once the organiser adds it.")).toBeVisible();
    await expectNoSeriousA11yIssues(y, "programme session");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "programme-session-390.png"), fullPage: true });

    // The programme's module reached the mentorship, marked as from the programme.
    await y.goto(`/app/mentorship/m/${mentorshipId}?tab=materials`);
    await y.waitForLoadState("networkidle");
    await expect(y.getByText("from the programme", { exact: false }).first()).toBeVisible();
    await y.context().close();

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${mentorshipId}`);
    await m.waitForLoadState("networkidle");
    const goals = m.getByRole("region", { name: "Goals and milestones" });
    await expect(goals.getByRole("heading", { name: "Suggested by the programme" })).toBeVisible();
    await expectNoSeriousA11yIssues(m, "suggested milestones for the mentor");
    expect(await smallTargets(m)).toEqual([]);
    await goals.getByRole("form", { name: "Add a suggested milestone to a goal" }).getByRole("button", { name: "Add to the goal" }).click();
    await expect(goals.getByText("Milestone added from the programme.", { exact: false })).toBeVisible();
    await expect(goals.getByText(/· suggested by the programme/)).toBeVisible();
    await m.screenshot({ path: path.join(EVIDENCE, "mentor-suggested-milestone-390.png"), fullPage: true });
    await m.context().close();
  });

  test("a supporting organisation accepts, and the manager opens the dashboard", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    let { card, group } = await runPanel(o, orgId, title);
    await group.getByRole("button", { name: "Supporters" }).click();
    const find = card.getByRole("form", { name: "Find a supporting organisation" });
    await find.getByLabel("Organisation name").fill(stamp);
    await find.getByRole("button", { name: "Search organisations that support mentorship" }).click();
    await card.getByRole("button", { name: `Invite ${sponsorName}` }).click();
    await expect(card.getByText(`${sponsorName} was invited.`, { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(o, "programme supporters");
    expect(await smallTargets(o)).toEqual([]);

    const s = await signedIn(browser, sponsor);
    await s.setViewportSize(MOBILE);
    await s.goto(`/app/employer/organisations/${sponsorId}/mentorship`);
    await s.waitForLoadState("networkidle");
    const supported = s.getByRole("region", { name: "Programmes you support" });
    await expect(supported).toContainText(title);
    const answer = supported.getByRole("form", { name: `Answer the invitation from ${title}` });
    await answer.getByLabel(/^Statement shown/).fill("We fund places for engineering graduates in the Copperbelt.");
    await answer.getByLabel(/^Places you sponsor/).fill("2");
    await expectNoSeriousA11yIssues(s, "supported programmes");
    expect(await smallTargets(s)).toEqual([]);
    await answer.getByRole("button", { name: "Accept and support" }).click();
    await expect(supported.getByText("You now support the programme.", { exact: false })).toBeVisible();
    await expect(supported.getByRole("form", { name: `Offer a link to ${title}` })).toBeVisible();
    // A supporter never sees participants or mentors.
    await expect(supported).not.toContainText("Find a first engineering job");
    await s.screenshot({ path: path.join(EVIDENCE, "supported-programmes-390.png"), fullPage: true });
    await s.context().close();

    // The dashboard: states and counts only.
    ({ card, group } = await runPanel(o, orgId, title));
    await group.getByRole("button", { name: "Dashboard" }).click();
    await card.getByRole("button", { name: `Show the dashboard for ${title}` }).click();
    await expect(card.getByRole("definition").first()).toBeVisible();
    await expect(card.getByText("Active mentorships")).toBeVisible();
    await expectNoSeriousA11yIssues(o, "programme dashboard");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "programme-dashboard-390.png"), fullPage: true });
    await o.context().close();
  });
});
