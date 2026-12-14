import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.3 acceptance in the browser (M7_3_PLAN §4.5, D-151), on the isolated database. The owner of a
 * verified organisation gives themselves the mentorship permissions, turns on "offers mentorship",
 * writes and publishes the mentorship profile and invites a mentor; the mentor accepts and their preview
 * names the organisation; the organisation's preview lists the mentor; the owner ends the affiliation.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-3-organisation-mentorship");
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

test.describe.serial("M7.3: organisational participation", () => {
  let owner: Account;
  let mentor: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Kabwe Mentors ${stamp}`;
  const mentorship = () => `/app/employer/organisations/${orgId}/mentorship`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["orgmentorowner", "orgmentor"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ orgmentorowner: owner, orgmentor: mentor } = made);
    const su = await signedIn(browser, loadState().admin);
    for (const [account, roles] of [[owner, ["client", "employer"]], [mentor, ["client", "mentor"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "ngo", contact_email: owner.email })).json()).data.id;
    await o.context().close();
    // A verified organisation (the verification review itself is covered by the M3.2 spec).
    artisan(["tinker", "--execute", `DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'pending']); DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);`]);

    // A mentor with a published profile.
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: "Nurse mentoring health graduates",
          bio: "Fifteen years in public health in Kabwe. I mentor graduates starting out in health careers.",
          topics: [topics[0].id],
          languages: [languages[0].id],
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    await m.context().close();
  });

  test("an owner sets up mentorship and invites a mentor", async ({ browser }) => {
    test.setTimeout(180_000);
    const o = await signedIn(browser, owner);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}`);
    await o.getByRole("navigation", { name: "Organisation sections" }).getByRole("link", { name: "Mentorship" }).click();
    await expect(o).toHaveURL(mentorship());
    await expect(o.getByText(/A member with the Mentorship administrator permission can change this/)).toBeVisible();
    await expectNoSeriousA11yIssues(o, "organisation mentorship (no permissions)");
    expect(await smallTargets(o)).toEqual([]);

    const own = o.getByRole("form", { name: /^Mentorship permissions of / });
    await own.getByRole("checkbox", { name: /^Mentorship administrator/ }).check();
    await own.getByRole("checkbox", { name: /^Mentor coordinator/ }).check();
    await own.getByRole("button", { name: /^Save permissions of / }).click();
    await expect(o.getByText("Permissions saved.")).toBeVisible();
    await o.reload();

    const mode = o.getByRole("form", { name: "Mentorship mode" });
    await mode.getByRole("radio", { name: /^Offers mentorship/ }).check();
    await mode.getByRole("button", { name: "Save choice" }).click();
    await expect(mode.getByText("Saved.")).toBeVisible();

    const profile = o.getByRole("form", { name: "Organisation mentorship profile" });
    await profile.getByRole("textbox", { name: "Summary", exact: true }).fill("We connect young people in Central Province with experienced health and business mentors.");
    await profile.getByRole("group", { name: "Topics you offer" }).getByRole("checkbox").first().check();
    await profile.getByRole("group", { name: "Languages you mentor in" }).getByRole("checkbox").first().check();
    await profile.getByRole("button", { name: "Save mentorship profile" }).click();
    await expect(o.getByText("Mentorship profile saved.")).toBeVisible();
    await profile.getByRole("button", { name: "Publish mentorship profile" }).click();
    await expect(o.getByText("Mentorship profile published.")).toBeVisible();
    await o.reload();
    await expect(o.getByText(/Your mentorship profile is published/)).toBeVisible();

    const invite = o.getByRole("form", { name: "Invite a mentor" });
    await invite.getByRole("textbox", { name: "Mentor's email address" }).fill(mentor.email);
    await invite.getByRole("button", { name: "Send invitation" }).click();
    await expect(o.getByText(/Invitation sent if this person is a YTP mentor/)).toBeVisible();
    await expect(o.getByText(/· Invitation waiting/)).toBeVisible();
    await expectNoSeriousA11yIssues(o, "organisation mentorship (set up)");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "1-organisation-390.png"), fullPage: true });
  });

  test("the mentor accepts and both previews show the link", async ({ browser }) => {
    test.setTimeout(120_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/organisations");
    const card = m.getByRole("article", { name: `Affiliation with ${orgName}` });
    await expect(card.getByText("Invitation waiting")).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentor organisations");
    expect(await smallTargets(m)).toEqual([]);
    await card.getByRole("button", { name: "Accept invitation" }).click();
    await expect(m.getByText(`You are now affiliated with ${orgName}.`)).toBeVisible();
    await expect(card.getByRole("checkbox", { name: `Show ${orgName} on my mentor profile` })).toBeChecked();

    await m.goto("/app/mentor/profile"); // the preview has its own page since U5
    await m.getByRole("button", { name: "Show preview" }).click();
    await expect(m.getByRole("article", { name: "Profile preview" }).getByText(orgName)).toBeVisible();

    const o = await signedIn(browser, owner);
    await o.goto(mentorship());
    await o.getByRole("button", { name: "Show preview" }).click();
    await expect(o.getByRole("article", { name: "Organisation profile preview" }).getByText(/Nurse mentoring health graduates/)).toBeVisible();
    await expect(o.getByText(/· Affiliated/)).toBeVisible();
  });

  test("the organisation ends the affiliation and the mentor sees it", async ({ browser }) => {
    const o = await signedIn(browser, owner);
    await o.goto(mentorship());
    await o.getByRole("button", { name: /^End the affiliation with / }).click();
    await expect(o.getByText("Affiliation ended.")).toBeVisible();

    const m = await signedIn(browser, mentor);
    await m.goto("/app/mentor/organisations");
    await expect(m.getByRole("article", { name: `Affiliation with ${orgName}` })).toHaveCount(0);
    await m.getByText("Earlier invitations and affiliations").click();
    await expect(m.getByText(`${orgName} · Ended`)).toBeVisible();
  });
});
