import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, linkFromEmail, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.8 acceptance in the browser (M3_PLAN §M3.8, D-113): notices by email and in a simple list in each
 * workspace. The owner is told the organisation is verified; a young person applies and is told it was
 * sent, by email and in the Talent list; the owner moves the application and the young person sees the
 * update; the daily round sends the owner a digest. Lists are checked with axe and 44 px targets at
 * 390 px. Organisation, verification, posting and profile are prepared through the API.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage8");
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

/** Notices are written by the queue worker: reload until the text appears. */
async function untilShown(page: Page, url: string, check: () => Promise<void>) {
  await expect(async () => {
    await page.goto(url);
    await check();
  }).toPass({ timeout: 60_000, intervals: [2_000] });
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

test.describe.serial("M3 Stage 8: notifications", () => {
  let owner: Account;
  let youth: Account;
  let orgId = "";
  let postingId = "";
  let cvVersionId = "";
  let applicationId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Ndola Notices ${stamp}`;
  const postingTitle = `Store clerk ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["noticeowner", ["client"]], ["noticereviewer", ["client"]], ["noticeyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ noticeowner: owner, noticeyouth: youth } = made);
    const reviewer = made.noticereviewer;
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
      representative_name: "Noticeowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Internal note: registers checked.",
    })).status()).toBe(200);
    await staff.context().close();

    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title: postingTitle, description: "Keep the store.", responsibilities: "Count stock.", requirements: "Grade 12.",
      experience_level: "entry", work_arrangement: "remote", employment_type: "full_time", openings: 1, closing_date: lusakaDate(20),
    });
    postingId = (await created.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();

    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const provinces = (await (await apiCall(y, "GET", `${API}/reference/provinces`)).json()).data as { id: string; name: string }[];
    expect((await apiCall(y, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Store clerk", bio: "Careful with stock.", province_id: provinces.find((p) => p.name === "Copperbelt")?.id,
      town: "Ndola", availability: "immediately", availability_note: null, open_to: ["jobs"], industries: [], career_interests: ["Retail"],
    })).ok()).toBe(true);
    const cv = (await (await apiCall(y, "POST", `${API}/me/cvs`, { title: "Clerk CV", template: "classic" })).json()).data.id;
    cvVersionId = (await (await apiCall(y, "POST", `${API}/me/cvs/${cv}/versions`)).json()).data.id;
    await y.context().close();
  });

  test("the owner is told the organisation is verified, without the internal note", async ({ browser }) => {
    const link = await linkFromEmail(owner.email, new RegExp(`${orgName} is verified`), "/app/employer/organisations/");
    expect(link).toContain(`/app/employer/organisations/${orgId}/verification`);
    const page = await signedIn(browser, owner, /\/app\//);
    await untilShown(page, "/app/employer", () => expect(page.getByRole("region", { name: "Notifications" })).toContainText(`${orgName} is verified`, { timeout: 2_000 }));
    await page.getByRole("link", { name: /See all \(1 unread\)/ }).click();
    await expect(page).toHaveURL(/\/app\/employer\/notifications$/);
    const list = page.getByRole("list", { name: "Notifications" });
    await expect(list).toContainText(`${orgName} is now verified on YTP`);
    await expect(page.getByRole("main")).not.toContainText("Internal note");
    await page.setViewportSize(MOBILE);
    await expectNoSeriousA11yIssues(page, "employer notifications");
    expect(await smallTargets(page)).toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "1-employer-notifications-390.png"), fullPage: true });
    await page.getByRole("button", { name: "Mark all as read" }).click();
    await expect(page.getByText("All notifications are marked as read.")).toBeVisible();
    await expect(page.getByRole("status").filter({ hasText: "unread" })).toHaveText("No unread notifications");
    await page.context().close();
  });

  test("the young person applies and is told, by email and in the Talent list", async ({ browser }) => {
    // M3.10 (D-134): this spec covers the daily summary, so the owner chooses it; straight-away
    // notices are covered by m3-10-instant-alerts.spec.ts.
    const o = await signedIn(browser, owner, /\/app\//);
    expect((await apiCall(o, "PUT", `${API}/employer/organisations/${orgId}/notice-preference`, { mode: "daily" })).status()).toBe(200);
    await o.context().close();
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const sent = await apiCall(y, "POST", `${API}/me/applications`, { posting_id: postingId, cv_version_id: cvVersionId });
    expect(sent.status()).toBe(201);
    applicationId = (await sent.json()).data.id;
    const link = await linkFromEmail(youth.email, new RegExp(`Your application for ${postingTitle} was sent`), "/app/talent/jobs/applications/");
    expect(link).toContain(`/app/talent/jobs/applications/${applicationId}`);

    await y.setViewportSize(MOBILE);
    await untilShown(y, "/app/talent", () => expect(y.getByRole("region", { name: "Notifications" })).toContainText(`Your application for ${postingTitle} was sent`, { timeout: 2_000 }));
    // U4 (D-217): the overview counts the application and the unread notice, and passes axe at 390 px.
    const activity = y.getByRole("region", { name: "Your activity" });
    await expect(activity.getByRole("link", { name: /^Open applications/ })).toContainText("1");
    await expect(activity.getByRole("link", { name: /^Unread notifications/ })).toContainText("See what is new");
    await expectNoSeriousA11yIssues(y, "talent overview");
    expect(await smallTargets(y)).toEqual([]);
    await y.goto("/app/talent/notifications");
    const list = y.getByRole("list", { name: "Notifications" });
    await expect(list.getByRole("link", { name: `Your application for ${postingTitle} was sent` })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "talent notifications");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "2-talent-notifications-390.png"), fullPage: true });
    await y.context().close();
  });

  test("the owner moves the application; the young person sees the update and opens it", async ({ browser }) => {
    const o = await signedIn(browser, owner, /\/app\//);
    const url = `${API}/employer/organisations/${orgId}/postings/${postingId}/applications/${applicationId}/status`;
    expect((await apiCall(o, "POST", url, { status: "under_review" })).status()).toBe(200);
    expect((await apiCall(o, "POST", url, { status: "shortlisted" })).status()).toBe(200);
    await o.context().close();

    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const list = y.getByRole("list", { name: "Notifications" });
    await untilShown(y, "/app/talent/notifications", () => expect(list).toContainText(`at ${orgName} has been shortlisted.`, { timeout: 2_000 }));
    await expect(y.getByRole("main")).not.toContainText(owner.email);
    await list.getByRole("button", { name: /Mark as read: Update on your application/ }).first().click();
    await expect(list.getByRole("button", { name: /Mark as read: Update on your application/ })).toHaveCount(1);
    await list.getByRole("link", { name: `Your application for ${postingTitle} was sent` }).click();
    await expect(y).toHaveURL(new RegExp(`/app/talent/jobs/applications/${applicationId}$`));
    await y.context().close();
  });

  test("the daily round sends the owner one digest", async ({ browser }) => {
    expect(artisan(["ytp:opportunity-reminders"])).toMatch(/Digests: \d+/);
    artisan(["ytp:opportunity-reminders"]);
    const o = await signedIn(browser, owner, /\/app\//);
    const list = o.getByRole("list", { name: "Notifications" });
    await untilShown(o, "/app/employer/notifications", () => expect(list.getByText(`1 new application for ${postingTitle}`)).toHaveCount(1, { timeout: 2_000 }));
    await expect(list.getByRole("link", { name: `1 new application for ${postingTitle}` })).toHaveAttribute(
      "href",
      `/app/employer/organisations/${orgId}/postings/${postingId}/applications`,
    );
    await o.context().close();
  });
});
