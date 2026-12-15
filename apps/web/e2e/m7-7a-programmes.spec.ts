import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.7a acceptance in the browser (M7_7_PLAN §4.6, D-179, P2 to P6), on the isolated database. A programme
 * manager creates a programme and invites an affiliated mentor, who accepts; the manager publishes it. A mentee
 * finds it and applies; the manager accepts and the mentee confirms the place. The programme starts, a
 * coordinator offers the participant to the mentor, who accepts, and the mentee sees the programme mentorship.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-7a-programmes");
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

/** "2027-01-11" plus days, as a calendar date. */
function addDays(day: string, days: number): string {
  const d = new Date(`${day}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + days);
  return d.toISOString().slice(0, 10);
}

async function openProgramme(page: Page, orgId: string, title: string) {
  await page.goto(`/app/employer/organisations/${orgId}/mentorship`);
  await page.waitForLoadState("networkidle");
  const region = page.getByRole("region", { name: "Programmes" });
  await region.getByRole("button", { name: `Open ${title}` }).click();
  const card = region.getByRole("article", { name: `Programme ${title}` });
  await expect(card.getByRole("heading", { name: "Participants" })).toBeVisible();
  return card;
}

test.describe.serial("M7.7a: programmes and places", () => {
  let manager: Account;
  let mentor: Account;
  let mentee: Account;
  let orgId = "";
  let topicName = "";
  const stamp = Date.now().toString(36);
  const orgName = `Ndola Mentors ${stamp}`;
  const title = `Graduate engineers ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m77amanager", "m77amentor", "m77amentee"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m77amanager: manager, m77amentor: mentor, m77amentee: mentee } = made);
    const su = await signedIn(browser, loadState().admin);
    const ids: Record<string, string> = {};
    for (const [label, account, roles] of [["manager", manager, ["client", "employer"]], ["mentor", mentor, ["client", "mentor"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      ids[label] = list.data[0].id;
      expect((await apiCall(su, "PUT", `${API}/admin/users/${ids[label]}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    // A verified organisation that offers mentorship with a published profile; its owner holds the programme
    // manager and coordinator keys; the mentor is affiliated (all covered by the M7.3 spec).
    const o = await signedIn(browser, manager);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "ngo", contact_email: manager.email })).json()).data.id;
    const topics = (await (await apiCall(o, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(o, "GET", `${API}/reference/languages`)).json()).data;
    topicName = topics[0].name;
    await o.context().close();
    const M = "App\\Modules\\Mentorship\\Models";
    artisan([
      "tinker",
      "--execute",
      `DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'pending']);` +
        ` DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);` +
        ` $m = App\\Modules\\Opportunities\\Models\\OrganisationMember::where('organisation_id', '${orgId}')->where('user_id', '${ids.manager}')->firstOrFail();` +
        ` foreach (['mentorship.programme_manager', 'mentorship.coordinator'] as $k) { ${M}\\OrganisationMemberPermission::create(['organisation_member_id' => $m->id, 'permission' => $k, 'granted_by' => '${ids.manager}', 'granted_at' => now()]); }` +
        ` $p = ${M}\\OrganisationMentorshipProfile::create(['organisation_id' => '${orgId}', 'summary' => 'We mentor young engineers starting their careers in the Copperbelt.']);` +
        ` $p->forceFill(['status' => 'published', 'published_at' => now()])->save(); $p->topics()->sync(['${topics[0].id}']); $p->languages()->sync(['${languages[0].id}']);` +
        ` ${M}\\MentorAffiliation::create(['organisation_id' => '${orgId}', 'user_id' => '${ids.mentor}', 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);`,
    ]);

    // A published mentor (covered by the M7.2 spec) and a mentee who made the adult declaration.
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: `Civil engineer mentoring graduates ${stamp}`,
          bio: "Fifteen years building roads in Ndola. I mentor graduates looking for their first engineering job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    await m.context().close();
    const y = await signedIn(browser, mentee);
    expect((await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    await y.context().close();
  });

  test("a programme manager creates a programme and invites an affiliated mentor", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/mentorship`);
    await o.waitForLoadState("networkidle");

    const region = o.getByRole("region", { name: "Programmes" });
    await region.getByRole("button", { name: "Create a programme" }).click();
    const form = region.getByRole("form", { name: "New programme" });
    await form.getByLabel("Programme title").fill(title);
    await form.getByLabel("One-line summary").fill("Six months of mentoring for new engineers.");
    await form.getByLabel("What the programme offers").fill("Each participant is matched with an experienced engineer for six months.");
    await form.getByLabel(/^Who can apply/).fill("A recent engineering graduate\nLiving in Zambia");
    await form.getByRole("spinbutton", { name: "Places", exact: true }).fill("5");
    const today = await form.getByLabel("Applications open").inputValue();
    await form.getByLabel("Applications close").fill(addDays(today, 10));
    await form.getByLabel("Programme starts").fill(addDays(today, 14));
    await form.getByLabel(/^Programme ends/).fill(addDays(today, 180));
    await form.getByRole("checkbox", { name: topicName }).check();
    await expectNoSeriousA11yIssues(o, "new programme form");
    expect(await smallTargets(o)).toEqual([]);
    await form.getByRole("button", { name: "Create draft programme" }).click();
    await expect(region.getByText("Draft programme created.", { exact: false })).toBeVisible();

    await region.getByRole("button", { name: `Open ${title}` }).click();
    const card = region.getByRole("article", { name: `Programme ${title}` });
    await expect(card.getByText("No mentors yet.", { exact: false })).toBeVisible();
    const invite = card.getByRole("form", { name: `Invite a mentor to ${title}` });
    await invite.getByLabel("Affiliated mentor").selectOption({ index: 1 });
    await invite.getByRole("button", { name: "Invite mentor" }).click();
    await expect(card.getByText("Invitation sent.", { exact: false })).toBeVisible();
    await expect(card.getByText("· Invited")).toBeVisible();

    // Publishing waits for a mentor who accepted (P6).
    await card.getByRole("button", { name: "Publish", exact: true }).click();
    await expect(card.getByText("at least one", { exact: false }).first()).toBeVisible();
    await expectNoSeriousA11yIssues(o, "organisation programme");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "organisation-programme-390.png"), fullPage: true });
    await o.context().close();
  });

  test("the mentor accepts the invitation and the manager publishes", async ({ browser }) => {
    test.setTimeout(240_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/programmes");
    await m.waitForLoadState("networkidle");
    const region = m.getByRole("region", { name: "Programmes" });
    await region.getByRole("button", { name: `Accept invitation to ${title}` }).click();
    await expect(region.getByText("You are now a mentor in the programme.")).toBeVisible();
    await expect(region.getByRole("button", { name: `Leave ${title}` })).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentor programmes");
    expect(await smallTargets(m)).toEqual([]);
    await m.context().close();

    const o = await signedIn(browser, manager);
    const card = await openProgramme(o, orgId, title);
    await expect(card.getByText("· Taking part")).toBeVisible();
    await card.getByRole("button", { name: "Publish", exact: true }).click();
    await expect(card.getByText("Done. The programme is now: taking applications.")).toBeVisible();
    await o.context().close();
  });

  test("a mentee finds the programme, applies, is accepted and confirms the place", async ({ browser }) => {
    test.setTimeout(240_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/organisations");
    await y.waitForLoadState("networkidle");
    const finder = y.getByRole("region", { name: "Programmes" });
    await finder.getByLabel("Words in the title or summary").fill(stamp);
    await finder.getByRole("button", { name: "Show programmes" }).click();
    await expect(finder.getByRole("article", { name: title })).toContainText(orgName);
    await finder.getByRole("link", { name: `See ${title}` }).click();
    await expect(y).toHaveURL(/\/app\/mentorship\/programmes\//);
    await y.waitForLoadState("networkidle");

    await expect(y.getByText("A recent engineering graduate")).toBeVisible();
    const form = y.getByRole("form", { name: `Application to ${title}` });
    await form.getByLabel(/^Why you want to take part/).fill("I graduated in civil engineering last year and want help finding my first job.");
    await form.getByRole("button", { name: "Send application" }).click();
    await expect(y.getByText("You must confirm that you meet the requirements", { exact: false }).first()).toBeVisible();
    await form.getByRole("checkbox", { name: /I meet the requirements/ }).check();
    await form.getByRole("button", { name: "Send application" }).click();
    await expect(y.getByText("Application sent.", { exact: false })).toBeVisible();
    await expect(y.getByText("Your application: Waiting for an answer.", { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "programme page");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "programme-page-390.png"), fullPage: true });

    // The manager accepts with a message.
    const o = await signedIn(browser, manager);
    const card = await openProgramme(o, orgId, title);
    const application = card.getByRole("article", { name: /^Application from / });
    await expect(application).toContainText("I graduated in civil engineering last year");
    await application.getByLabel(/^Message to /).fill("Welcome to the programme.");
    await application.getByRole("button", { name: /^Accept / }).click();
    await expect(application).toContainText("Place offered");

    // The mentee confirms within 7 days (P5).
    await y.goto("/app/mentorship/organisations");
    await y.waitForLoadState("networkidle");
    const mine = y.getByRole("region", { name: "My programmes" });
    await expect(mine).toContainText("Welcome to the programme.");
    await mine.getByRole("button", { name: `Confirm my place in ${title}` }).click();
    await expect(mine.getByText("Place confirmed.", { exact: false })).toBeVisible();
    await expect(mine).toContainText("Waiting for a mentor");
    await expectNoSeriousA11yIssues(y, "my programmes");
    expect(await smallTargets(y)).toEqual([]);
    await o.context().close();
    await y.context().close();
  });

  test("the programme starts, the participant is matched and sees the programme mentorship", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    const card = await openProgramme(o, orgId, title);
    await card.getByRole("button", { name: "Start the programme" }).click();
    await expect(card.getByText("Done. The programme is now: running.")).toBeVisible();

    const participant = card.getByRole("article", { name: /^Participant / });
    await participant.getByRole("button", { name: /^Find a mentor for / }).click();
    const offer = participant.getByRole("form", { name: /^Offer .* to a mentor$/ });
    await offer.getByLabel("Programme mentor").selectOption({ index: 1 });
    await offer.getByRole("button", { name: /^Offer / }).click();
    await expect(card.getByRole("article", { name: /^Participant / })).toContainText("Offered to a mentor");
    await expectNoSeriousA11yIssues(o, "programme participants");
    expect(await smallTargets(o)).toEqual([]);
    await o.context().close();

    // The participant never sees who they were offered to.
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/organisations");
    await y.waitForLoadState("networkidle");
    await expect(y.getByRole("region", { name: "My programmes" })).toContainText("Waiting for a mentor");

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/programmes");
    await m.waitForLoadState("networkidle");
    const region = m.getByRole("region", { name: "Programmes" });
    const offered = region.getByRole("article", { name: /^Participant offered: / });
    await expect(offered).toContainText("I graduated in civil engineering last year");
    await expectNoSeriousA11yIssues(m, "programme offer");
    expect(await smallTargets(m)).toEqual([]);
    await offered.getByRole("button", { name: /^Mentor / }).click();
    await expect(region.getByText("Accepted.", { exact: false })).toBeVisible();
    await m.context().close();

    await y.reload();
    await y.waitForLoadState("networkidle");
    const mine = y.getByRole("region", { name: "My programmes" });
    await expect(mine).toContainText("Matched with");
    await mine.getByRole("link", { name: "Open your programme mentorship" }).click();
    await expect(y).toHaveURL(/\/app\/mentorship\/m\//);
    await expect(y.getByText(`Part of the programme ${title}`, { exact: false })).toBeVisible();
    await y.screenshot({ path: path.join(EVIDENCE, "programme-mentorship-390.png"), fullPage: true });
    await y.context().close();
  });
});
