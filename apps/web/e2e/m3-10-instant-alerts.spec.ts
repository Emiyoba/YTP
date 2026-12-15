import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, linkFromEmail, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.10 acceptance in the browser (M3_10_PLAN, D-134): a matching posting is published and, without
 * any scheduled round, the young person with a saved search gets an alert by email and in YTP, and a
 * young person whose Talent Profile matches sees it recommended with its reason; someone applies and
 * the owner is told straight away, by email and in YTP, with the unread count in the header; the owner
 * can choose one summary a day; the young person asks for recommendation emails. New screens are
 * checked with axe and 44 px targets at 390 px. Organisation, verification and profiles are prepared
 * through the API.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-10");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);
const lusakaDate = (days: number) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka" }).format(new Date(Date.now() + days * 86_400_000));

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

async function untilShown(page: Page, url: string, check: () => Promise<void>) {
  await expect(async () => {
    await page.goto(url);
    await check();
  }).toPass({ timeout: 90_000, intervals: [2_000] });
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

async function xsrf(page: Page): Promise<Record<string, string>> {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  return page.request.fetch(url, { method, headers: await xsrf(page), data });
}

test.describe.serial("M3.10: alerts straight away and recommended opportunities", () => {
  let owner: Account;
  let searcher: Account;
  let matcher: Account;
  let applicant: Account;
  let orgId = "";
  let postingId = "";
  let cvVersionId = "";
  const stamp = Date.now().toString(36);
  const word = `qz${stamp}`;
  const skill = `Solar ${stamp} fitting`;
  const orgName = `Ndola Instant ${stamp}`;
  const title = `Solar ${word} technician`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["instowner", ["client"]], ["instreviewer", ["client"]], ["instsearch", ["youth"]], ["instmatch", ["youth"]], ["instapply", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ instowner: owner, instsearch: searcher, instmatch: matcher, instapply: applicant } = made);
    const reviewer = made.instreviewer;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email })).json()).data.id;
    for (const kind of ["pacra_certificate", "zra_tpin"]) {
      const res = await o.request.fetch(`${API}/employer/organisations/${orgId}/verification/evidence`, {
        method: "POST", headers: await xsrf(o), multipart: { kind, file: { name: `${kind}.pdf`, mimeType: "application/pdf", buffer: pdf(kind) } },
      });
      expect(res.status()).toBe(201);
    }
    await expect(async () => {
      const data = (await (await apiCall(o, "GET", `${API}/employer/organisations/${orgId}/verification`)).json()).data;
      expect(data.evidence.map((e: { status: string }) => e.status)).toEqual(["clean", "clean"]);
    }).toPass({ timeout: 150_000, intervals: [3_000] });
    const requestId = (await (await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "Instowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    await o.context().close();
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Registers checked.",
    })).status()).toBe(200);
    await staff.context().close();

    // The searcher saves a search with alerts on (straight away is the default).
    const s = await signedIn(browser, searcher, /\/app\/talent$/);
    expect((await apiCall(s, "POST", `${API}/me/saved-searches`, { name: "Solar", filters: { q: word }, alerts_enabled: true })).status()).toBe(201);
    await s.context().close();

    // The matcher's profile: open to jobs, Copperbelt, with the skill the posting asks for.
    const m = await signedIn(browser, matcher, /\/app\/talent$/);
    const provinces = (await (await apiCall(m, "GET", `${API}/reference/provinces`)).json()).data as { id: string; name: string }[];
    const copperbelt = provinces.find((p) => p.name === "Copperbelt")?.id;
    expect((await apiCall(m, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Solar technician", bio: "Fits solar systems.", province_id: copperbelt, town: "Ndola",
      availability: "immediately", availability_note: null, open_to: ["jobs"], industries: [], career_interests: [],
    })).ok()).toBe(true);
    expect((await apiCall(m, "POST", `${API}/me/talent/skills`, { custom_name: skill, proficiency: "intermediate" })).status()).toBe(201);
    await m.context().close();

    const a = await signedIn(browser, applicant, /\/app\/talent$/);
    expect((await apiCall(a, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Electrician", bio: "Wires buildings.", province_id: copperbelt, town: "Kitwe",
      availability: "immediately", availability_note: null, open_to: [], industries: [], career_interests: [],
    })).ok()).toBe(true);
    const cv = (await (await apiCall(a, "POST", `${API}/me/cvs`, { title: "Electrician CV", template: "classic" })).json()).data.id;
    cvVersionId = (await (await apiCall(a, "POST", `${API}/me/cvs/${cv}/versions`)).json()).data.id;
    await a.context().close();
  });

  test("a matching posting is published; the alert and the recommendation arrive without any daily round", async ({ browser }) => {
    test.setTimeout(240_000);
    await new Promise((r) => setTimeout(r, 1_100)); // published after the alert was turned on
    const o = await signedIn(browser, owner, /\/app\//);
    const provinces = (await (await apiCall(o, "GET", `${API}/opportunities`)).json()).filters.provinces as { id: string; name: string }[];
    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title, description: "Fit and service solar systems.", responsibilities: "Install panels.", requirements: "A certificate.",
      experience_level: "entry", work_arrangement: "on_site", employment_type: "full_time", openings: 1, closing_date: lusakaDate(20),
      province_id: provinces.find((p) => p.name === "Copperbelt")?.id, town: "Ndola", skills: [{ custom_name: skill }],
    });
    expect(created.status()).toBe(201);
    postingId = (await created.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();

    // The searcher: an email with the unsubscribe link, the notice in YTP, and the unread count.
    const link = await linkFromEmail(searcher.email, new RegExp(`New opportunity: ${title}`), "/job-alerts/unsubscribe");
    expect(link).toMatch(/\/job-alerts\/unsubscribe\?token=[A-Za-z0-9]{48}$/);
    const s = await signedIn(browser, searcher, /\/app\/talent$/);
    const notices = s.getByRole("list", { name: "Notifications" });
    await untilShown(s, "/app/talent/notifications", () => expect(notices.getByRole("link", { name: `New opportunity: ${title}` })).toBeVisible({ timeout: 2_000 }));
    await s.goto("/app/talent");
    await expect(s.getByRole("link", { name: /^Notifications, [1-9]\d* unread$/ })).toBeVisible();
    await s.context().close();

    // The matcher: recommended in YTP with the reason, not by email (not asked for yet).
    const m = await signedIn(browser, matcher, /\/app\/talent$/);
    await m.setViewportSize(MOBILE);
    const mine = m.getByRole("list", { name: "Notifications" });
    await untilShown(m, "/app/talent/notifications", () => expect(mine.getByRole("link", { name: `Recommended for you: ${title}` })).toBeVisible({ timeout: 2_000 }));
    await expect(mine).toContainText(`Matches your skill: ${skill}`);
    await m.goto("/app/talent/jobs");
    const recommended = m.getByRole("list", { name: "Recommended opportunities" });
    await expect(recommended.getByRole("link", { name: new RegExp(title) })).toBeVisible();
    await expect(recommended).toContainText(`Matches your skill: ${skill} · Copperbelt`);
    await expectNoSeriousA11yIssues(m, "Jobs & Internships with recommendations");
    expect(await smallTargets(m)).toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "1-recommended-390.png"), fullPage: true });

    // Asking for recommendation emails on Job alerts.
    await m.goto("/app/talent/jobs/alerts");
    await expect(m.getByRole("button", { name: "Straight away" })).toHaveAttribute("aria-pressed", "true");
    await m.getByRole("button", { name: "Email me recommendations" }).click();
    await expect(m.getByText("Recommendation emails are on.")).toBeVisible();
    await expect(m.getByRole("button", { name: "Stop emailing recommendations" })).toBeVisible();
    await expectNoSeriousA11yIssues(m, "job alert settings");
    expect(await smallTargets(m)).toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "2-alert-settings-390.png"), fullPage: true });
    await m.context().close();
  });

  test("someone applies; the owner is told straight away by email and in YTP, and may choose a daily summary", async ({ browser }) => {
    test.setTimeout(240_000);
    const a = await signedIn(browser, applicant, /\/app\/talent$/);
    expect((await apiCall(a, "POST", `${API}/me/applications`, { posting_id: postingId, cv_version_id: cvVersionId })).status()).toBe(201);
    await a.context().close();

    const link = await linkFromEmail(owner.email, new RegExp(`New application for ${title}`), `/app/employer/organisations/${orgId}/postings/${postingId}/`);
    expect(link).toContain(`/app/employer/organisations/${orgId}/postings/${postingId}/applications`);
    const o = await signedIn(browser, owner, /\/app\//);
    await o.setViewportSize(MOBILE);
    const list = o.getByRole("list", { name: "Notifications" });
    await untilShown(o, "/app/employer/notifications", () => expect(list.getByRole("link", { name: `New application for ${title}` })).toBeVisible({ timeout: 2_000 }));
    await expect(o.getByRole("link", { name: /^Notifications, [1-9]\d* unread$/ })).toHaveAttribute("href", "/app/employer/notifications");
    await o.screenshot({ path: path.join(EVIDENCE, "3-employer-notice-390.png"), fullPage: true });

    await o.goto(`/app/employer/organisations/${orgId}/profile`); // U7a: the notice choice is on the profile
    const section = o.getByRole("region", { name: "New applications" });
    await expect(section).toContainText("You are told straight away");
    await expectNoSeriousA11yIssues(o, "organisation with the notice choice");
    expect(await smallTargets(o)).toEqual([]);
    await section.getByRole("button", { name: "One summary a day" }).click();
    await expect(o.getByText("You will get one summary each morning at 07:00.")).toBeVisible();
    await o.reload();
    await expect(o.getByRole("region", { name: "New applications" }).getByRole("button", { name: "One summary a day" })).toHaveAttribute("aria-pressed", "true");
    await o.context().close();
  });
});
