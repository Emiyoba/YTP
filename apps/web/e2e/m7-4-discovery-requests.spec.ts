import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, loadState, login, openAccountMenu, registerVerifiedUser } from "./support";

/**
 * M7.4 acceptance in the browser (M7_4_PLAN §4.5, D-156), on the isolated database. A young person
 * confirms they are an adult, finds a mentor, asks them; the mentor accepts from the Mentor workspace,
 * and either of them can end it. The young person then asks an organisation; its coordinator offers the
 * request to an affiliated mentor, who accepts; the young person never sees which mentor before then.
 * Finally the young person blocks and unblocks a mentor. Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-4-discovery-requests");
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

test.describe.serial("M7.4: discovery and requests", () => {
  let mentee: Account;
  let mentor: Account;
  let owner: Account;
  let orgId = "";
  let mentorName = "";
  const stamp = Date.now().toString(36);
  const orgName = `Ndola Mentors ${stamp}`;
  const headline = `Accountant mentoring graduates ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["m74mentee", "m74mentor", "m74owner"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m74mentee: mentee, m74mentor: mentor, m74owner: owner } = made);
    const su = await signedIn(browser, loadState().admin);
    for (const [account, roles] of [[mentor, ["client", "mentor"]], [owner, ["client", "employer"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    // A mentor with a published profile (the profile editor is covered by the M7.2 spec).
    const m = await signedIn(browser, mentor);
    mentorName = (await (await apiCall(m, "GET", `${API}/me`)).json()).data?.full_name ?? "";
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline,
          bio: "Twelve years in audit and finance in Ndola. I mentor graduates looking for their first job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);

    // A verified organisation that offers mentorship, with the owner as coordinator (set-up is covered by the M7.3 spec).
    const o = await signedIn(browser, owner);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "ngo", contact_email: owner.email })).json()).data.id;
    artisan(["tinker", "--execute", `DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'pending']); DB::table('organisations')->where('id', '${orgId}')->update(['verification_status' => 'verified', 'verified_at' => now(), 'verification_expires_at' => now()->addYear()]);`]);
    const base = `${API}/employer/organisations/${orgId}/mentorship`;
    const members = (await (await apiCall(o, "GET", `${base}/permissions`)).json()).data;
    expect((await apiCall(o, "PUT", `${base}/permissions/${members[0].member_id}`, { keys: ["mentorship.admin", "mentorship.coordinator"] })).status()).toBe(200);
    expect((await apiCall(o, "PUT", `${base}/mode`, { mode: "offers" })).status()).toBe(200);
    expect(
      (await apiCall(o, "PUT", `${base}/profile`, { summary: "We connect graduates on the Copperbelt with experienced finance mentors.", topics: [topics[0].id], languages: [languages[0].id] })).status(),
    ).toBe(200);
    expect((await apiCall(o, "POST", `${base}/profile/publish`)).status()).toBe(200);
    expect((await apiCall(o, "POST", `${base}/affiliations`, { email: mentor.email })).status()).toBe(202);
    await o.context().close();
    const invitation = (await (await apiCall(m, "GET", `${API}/mentorship/affiliations`)).json()).data[0];
    expect((await apiCall(m, "POST", `${API}/mentorship/affiliations/${invitation.id}/accept`)).status()).toBe(200);
    await m.context().close();
  });

  test("a young person finds a mentor and asks; the mentor accepts; the mentee ends it", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    // On a phone, mentorship is reached from the account page, opened from the account menu (U2).
    await openAccountMenu(y);
    await y.getByRole("menuitem", { name: "Account" }).click();
    await y.getByRole("link", { name: "Go to mentorship" }).click();
    await expect(y).toHaveURL(/\/app\/mentorship$/);
    const declaration = y.getByRole("form", { name: "Confirm your age" });
    await declaration.getByRole("checkbox", { name: "I confirm that I am 18 or over." }).check();
    await declaration.getByRole("button", { name: "Confirm and continue" }).click();
    await expect(y.getByRole("region", { name: "Your mentoring" })).toBeVisible();
    await y.goto("/app/mentorship/find"); // U6a: each mentee feature has its own page

    const search = y.getByRole("form", { name: "Search mentors" });
    await search.getByRole("textbox", { name: "Words to look for" }).fill(stamp);
    await search.getByRole("button", { name: "Search" }).click();
    await expect(y.getByText("1 mentor found.")).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship (mentee)");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "1-find-a-mentor.png"), fullPage: true });

    const card = y.getByRole("article", { name: /^Mentor / });
    await expect(card).toContainText("Mentors with " + orgName);
    await expect(card).not.toContainText(mentor.email);
    await card.getByRole("link", { name: /^View .*profile$/ }).click();
    await expect(y).toHaveURL(/\/app\/mentorship\/mentors\//);
    const form = y.getByRole("form", { name: /^Mentorship request to / });
    await form.getByRole("textbox", { name: "What do you hope to achieve?" }).fill("I want help preparing for my first accounting job interviews.");
    await form.getByRole("group", { name: /^Topics/ }).getByRole("checkbox").first().check();
    await expectNoSeriousA11yIssues(y, "mentor page (mentee)");
    expect(await smallTargets(y)).toEqual([]);
    await form.getByRole("button", { name: "Send request" }).click();
    await expect(y.getByText("Your request is waiting for an answer.")).toBeVisible();
    await y.goto("/app/mentorship/requests");
    await expect(y.getByRole("article", { name: /^Request to / })).toContainText("Waiting for an answer");

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/requests");
    const request = m.getByRole("article", { name: /^Request from / });
    await expect(request).toContainText("first accounting job interviews");
    await expectNoSeriousA11yIssues(m, "mentor workspace with a request");
    expect(await smallTargets(m)).toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "2-mentor-requests.png"), fullPage: true });
    await request.getByRole("button", { name: /^Accept / }).click();
    await expect(m.getByText("No requests are waiting for you.")).toBeVisible();
    await expect(m.getByRole("article", { name: /^Mentorship with / })).toBeVisible();
    await expect(m.getByText(/You mentor 1 of up to/)).toBeVisible();
    await m.context().close();

    await y.goto("/app/mentorship/mentorships"); // U6a: mentorships have their own page
    const mine = y.getByRole("article", { name: /^Mentorship with / });
    await expect(mine).toBeVisible();
    await mine.getByRole("button", { name: /^End mentorship with / }).click();
    await expect(y.getByText(/has ended\.$/)).toBeVisible();
    await expect(y.getByText("No active mentorships.")).toBeVisible();
    await y.context().close();
  });

  test("an organisation offers a request to one of its mentors, who accepts", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, mentee);
    await y.goto(`/app/mentorship/organisations/${orgId}`);
    const form = y.getByRole("form", { name: `Mentorship request to ${orgName}` });
    await form.getByRole("textbox", { name: "What do you hope to achieve?" }).fill("I would like a mentor to help me plan my accounting qualifications.");
    await form.getByRole("group", { name: /^Topics/ }).getByRole("checkbox").first().check();
    await form.getByRole("button", { name: "Send request" }).click();
    await expect(y.getByText(`Your request is with ${orgName}.`)).toBeVisible();

    const o = await signedIn(browser, owner);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/mentorship`);
    const incoming = o.getByRole("article", { name: /^Request from / });
    await incoming.getByRole("button", { name: /^Answer .* request$/ }).click();
    const offer = o.getByRole("form", { name: /^Offer the request from / });
    await offer.getByRole("combobox", { name: "Offer to one of your mentors" }).selectOption({ index: 1 });
    await expectNoSeriousA11yIssues(o, "organisation requests");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "3-organisation-offer.png"), fullPage: true });
    await offer.getByRole("button", { name: "Offer request" }).click();
    await expect(o.getByRole("article", { name: /^Request from / })).toContainText("Offered to");
    await o.context().close();

    await y.goto("/app/mentorship/requests");
    const waiting = y.getByRole("article", { name: `Request to ${orgName}` });
    await expect(waiting).toContainText("A mentor is considering it");
    if (mentorName) await expect(waiting).not.toContainText(mentorName);

    const m = await signedIn(browser, mentor);
    await m.goto("/app/mentor/requests");
    const offered = m.getByRole("article", { name: /^Request from / });
    await expect(offered).toContainText(`offered to you by ${orgName}`);
    await offered.getByRole("button", { name: /^Accept / }).click();
    await expect(m.getByRole("article", { name: /^Mentorship with / })).toContainText(`through ${orgName}`);
    await m.context().close();

    await y.goto("/app/mentorship/mentorships");
    await expect(y.getByRole("article", { name: /^Mentorship with / })).toContainText(`through ${orgName}`);
    await y.context().close();
  });

  test("a young person blocks a mentor, who disappears, and unblocks them", async ({ browser }) => {
    test.setTimeout(120_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship/mentorships");
    const mentorship = y.getByRole("article", { name: /^Mentorship with / });
    await mentorship.getByRole("button", { name: /^Block / }).click();
    await expect(y.getByText(/They are not told\.$/)).toBeVisible();
    await expect(y.getByText("No active mentorships.")).toBeVisible();

    await y.goto("/app/mentorship/find");
    const search = y.getByRole("form", { name: "Search mentors" });
    await search.getByRole("textbox", { name: "Words to look for" }).fill(stamp);
    await search.getByRole("button", { name: "Search" }).click();
    await expect(y.getByText("0 mentors found.")).toBeVisible();

    await y.goto("/app/mentorship/privacy");
    const blocked = y.getByRole("region", { name: "Blocked people" });
    await expectNoSeriousA11yIssues(y, "mentorship with a block");
    expect(await smallTargets(y)).toEqual([]);
    await blocked.getByRole("button", { name: /^Unblock / }).click();
    await expect(y.getByText(/is no longer blocked\.$/)).toBeVisible();
    await y.goto("/app/mentorship/find"); // U6a: the search is on its own page
    await search.getByRole("textbox", { name: "Words to look for" }).fill(stamp);
    await search.getByRole("button", { name: "Search" }).click();
    await expect(y.getByText("1 mentor found.")).toBeVisible();
    await y.context().close();
  });
});
