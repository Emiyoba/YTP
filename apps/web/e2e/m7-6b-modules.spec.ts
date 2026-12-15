import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.6b acceptance in the browser (M7_6_PLAN §4.7, D-170, N2, N7 to N9, N11), on the isolated database. A
 * content manager adds a link to the organisation's library and builds and publishes a module that uses it. An
 * affiliated mentor, in a mentorship that came through the organisation, shares the organisation's link and
 * assigns the module. The mentee answers the reflection question privately, then shares the answer; the
 * mentor sees it only then. The mentor withdraws the module and the mentee keeps the record but loses access.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-6b-modules");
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

test.describe.serial("M7.6b: organisation libraries and modules", () => {
  let manager: Account;
  let mentor: Account;
  let mentee: Account;
  let orgId = "";
  let mentorship = "";
  let menteeName = "";
  const stamp = Date.now().toString(36);
  const orgName = `Kabwe Mentors ${stamp}`;
  const link = `Safety video ${stamp}`;
  const moduleTitle = `Starting work safely ${stamp}`;
  const question = `What will you check on day one ${stamp}?`;
  const answer = `I will ask where the first aid kit is ${stamp}.`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m76bmanager", "m76bmentor", "m76bmentee"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m76bmanager: manager, m76bmentor: mentor, m76bmentee: mentee } = made);
    const su = await signedIn(browser, loadState().admin);
    const ids: Record<string, string> = {};
    for (const [label, account, roles] of [["manager", manager, ["client", "employer"]], ["mentor", mentor, ["client", "mentor"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      ids[label] = list.data[0].id;
      expect((await apiCall(su, "PUT", `${API}/admin/users/${ids[label]}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    // A verified organisation that offers mentorship, whose owner holds the content manager key, and an
    // active affiliation for the mentor (keys, mode and affiliations are covered by the M7.3 spec).
    const o = await signedIn(browser, manager);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "ngo", contact_email: manager.email })).json()).data.id;
    await o.context().close();
    artisan([
      "tinker",
      "--execute",
      `DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'pending']);` +
        ` DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear(), 'mentorship_mode' => 'offers']);` +
        ` $m = App\\Modules\\Opportunities\\Models\\OrganisationMember::where('organisation_id', '${orgId}')->where('user_id', '${ids.manager}')->firstOrFail();` +
        ` App\\Modules\\Mentorship\\Models\\OrganisationMemberPermission::create(['organisation_member_id' => $m->id, 'permission' => 'mentorship.content_manager', 'granted_by' => '${ids.manager}', 'granted_at' => now()]);` +
        ` App\\Modules\\Mentorship\\Models\\MentorAffiliation::create(['organisation_id' => '${orgId}', 'user_id' => '${ids.mentor}', 'status' => 'active', 'invited_at' => now(), 'expires_at' => now()->addDays(14)]);`,
    ]);

    // A published mentor and an accepted request (covered by the M7.2 and M7.4 specs).
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: `Safety officer mentoring apprentices ${stamp}`,
          bio: "Twelve years in mining safety in Chingola. I mentor apprentices starting their first job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    const profileId = (await (await apiCall(m, "GET", `${API}/mentorship/mentor-profile`)).json()).data?.profile?.id;

    const y = await signedIn(browser, mentee);
    expect((await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const sent = await apiCall(y, "POST", `${API}/mentorship/requests`, {
      mentor_profile_id: profileId,
      objectives: "I want to start my apprenticeship safely.",
      frequency: "fortnightly",
      duration_months: 3,
      topics: [topics[0].id],
    });
    expect(sent.status(), await sent.text()).toBe(201);
    expect((await apiCall(m, "POST", `${API}/mentorship/requests/${(await sent.json()).data.id}/accept`)).status()).toBe(201);
    mentorship = (await (await apiCall(y, "GET", `${API}/mentorship/mentorships`)).json()).data[0].id;
    menteeName = (await (await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`)).json()).data[0].other;
    // The mentorship came through the organisation (organisation requests are covered by the M7.4 spec).
    artisan(["tinker", "--execute", `DB::table('mentorships')->where('id', '${mentorship}')->update(['organisation_id' => '${orgId}']);`]);
    await y.context().close();
    await m.context().close();
  });

  test("a content manager adds a link to the organisation's library and publishes a module", async ({ browser }) => {
    test.setTimeout(240_000);
    const o = await signedIn(browser, manager);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/mentorship`);
    await o.waitForLoadState("networkidle");

    const library = o.getByRole("region", { name: "Organisation library" });
    await expect(library.getByText(`${orgName} owns what is added here.`, { exact: false })).toBeVisible();
    const add = library.getByRole("form", { name: "Add to the organisation's library" });
    await add.getByRole("radio", { name: "A web link" }).check();
    await add.getByLabel("Link (starting with https://)").fill("https://videos.example.org/safety");
    await add.getByLabel("Title").fill(link);
    await add.getByRole("radio", { name: "I made this" }).check();
    await add.getByRole("button", { name: "Add to library" }).click();
    await expect(library.getByText("Link added.")).toBeVisible();
    await expect(library.getByText(/added by /).first()).toBeVisible();
    await expect(library.getByRole("button", { name: `Share: ${link}` })).toHaveCount(0);

    // The module reloads with the page so the new link is offered as a resource.
    await o.reload();
    await o.waitForLoadState("networkidle");
    const modules = o.getByRole("region", { name: "Organisation modules" });
    await expect(modules.getByText("It is not a qualification", { exact: false })).toBeVisible();
    const create = modules.getByRole("form", { name: "New module" });
    await create.getByLabel("Module title").fill(moduleTitle);
    await create.getByLabel("Estimated time in minutes (optional)").fill("30");
    await create.getByRole("button", { name: "Create draft module" }).click();
    await expect(modules.getByText("Draft module created.", { exact: false })).toBeVisible();
    await modules.getByRole("button", { name: `Items: ${moduleTitle}` }).click();

    const item = modules.getByRole("form", { name: `New item for ${moduleTitle}` });
    await item.getByLabel("Kind of item").selectOption("resource");
    await item.getByLabel("Library item").selectOption({ label: link });
    await item.getByLabel("Item title").fill("Watch the safety video");
    await item.getByRole("button", { name: "Add item" }).click();
    await expect(modules.getByText("Item added.")).toBeVisible();
    await item.getByLabel("Kind of item").selectOption("reflection");
    await item.getByLabel("Question").fill(question);
    await item.getByRole("button", { name: "Add item" }).click();
    await expect(modules.getByText(question, { exact: true })).toBeVisible();
    await modules.getByRole("button", { name: `Publish: ${moduleTitle}` }).click();
    await expect(modules.getByText("Published. Affiliated mentors can now assign it.")).toBeVisible();

    await expectNoSeriousA11yIssues(o, "organisation library and modules");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "organisation-modules-390.png"), fullPage: true });
    await o.context().close();
  });

  test("the affiliated mentor shares the organisation's link and assigns its module", async ({ browser }) => {
    test.setTimeout(240_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    await m.waitForLoadState("networkidle");

    const materials = m.getByRole("region", { name: "Materials" });
    const share = materials.getByRole("form", { name: "Share from my library" });
    await share.getByLabel("Item to share").selectOption({ label: `${link} (organisation)` });
    await share.getByRole("button", { name: `Share with ${menteeName}` }).click();
    await expect(materials.getByText("Shared. Your mentee has been told by email.")).toBeVisible();
    await expect(materials.getByText("from the organisation", { exact: false })).toBeVisible();

    const modules = m.getByRole("region", { name: "Modules" });
    const assign = modules.getByRole("form", { name: "Assign a module" });
    await assign.getByLabel("Module").selectOption({ label: `${moduleTitle} (organisation)` });
    await assign.getByRole("button", { name: `Assign to ${menteeName}` }).click();
    await expect(modules.getByText("Assigned. Your mentee has been told by email.")).toBeVisible();
    await expect(modules.getByText("0 of 2 required items done", { exact: false })).toBeVisible();

    await expectNoSeriousA11yIssues(m, "mentorship modules (mentor)");
    expect(await smallTargets(m)).toEqual([]);
    await m.context().close();
  });

  test("the mentee answers privately, then shares; the mentor withdraws the module", async ({ browser }) => {
    test.setTimeout(240_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    await y.waitForLoadState("networkidle");
    const modules = y.getByRole("region", { name: "Modules" });
    await expect(modules.getByText(moduleTitle)).toBeVisible();

    await modules.getByRole("button", { name: "Mark done: Watch the safety video" }).click();
    await expect(modules.getByText("1 of 2 required items done", { exact: false })).toBeVisible();
    const form = modules.getByRole("form", { name: `Answer: ${question}` });
    await form.getByLabel("Your answer").fill(answer);
    await form.getByRole("button", { name: "Save answer and mark done" }).click();
    await expect(modules.getByText("2 of 2 required items done", { exact: false })).toBeVisible();
    await expect(modules.getByText("Your answer (only you can see it):", { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship modules (mentee)");
    expect(await smallTargets(y)).toEqual([]);

    // Not shared: the mentor sees the item done but not the answer.
    const m = await signedIn(browser, mentor);
    await m.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    await m.waitForLoadState("networkidle");
    const mentorModules = m.getByRole("region", { name: "Modules" });
    await expect(mentorModules.getByText("2 of 2 required items done", { exact: false })).toBeVisible();
    await expect(mentorModules.getByText(answer)).toHaveCount(0);

    // Shared by the mentee's choice.
    await form.getByLabel("Share this answer with my mentor").check();
    await form.getByRole("button", { name: "Save answer and mark done" }).click();
    await expect(modules.getByText("Your answer (shared with your mentor):", { exact: false })).toBeVisible();
    await m.reload();
    await m.waitForLoadState("networkidle");
    await expect(mentorModules.getByText(answer)).toBeVisible();

    // Withdrawn: the mentee keeps the record but can no longer work on it.
    await mentorModules.getByRole("button", { name: `Withdraw module: ${moduleTitle}` }).click();
    await expect(mentorModules.getByText("Module withdrawn.", { exact: false })).toBeVisible();
    await y.reload();
    await y.waitForLoadState("networkidle");
    await expect(modules.getByText("No longer available", { exact: false })).toBeVisible();
    await expect(modules.getByText(answer)).toBeVisible();
    await expect(modules.getByRole("button", { name: /^Not done yet:/ })).toHaveCount(0);
    await y.screenshot({ path: path.join(EVIDENCE, "mentee-modules-390.png"), fullPage: true });
    await m.context().close();
    await y.context().close();
  });
});
