import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, artisan, linkFromEmail, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.9 acceptance in the browser (M3_9_PLAN, D-128): a young person saves a search with alerts on, a
 * matching posting is published and the daily round sends one alert (email and list), and the
 * one-click link turns emails off; the owner reopens a posting closed early and copies it; the owner
 * proposes an interview and the young person accepts it; an open opportunity carries Google
 * job-listing data and is in the sitemap. New screens are checked with axe and 44 px targets at 390 px.
 * Organisation, verification, postings and the profile are prepared through the API.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-9");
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

test.describe.serial("M3.9: job alerts, reposting, interviews and search listing", () => {
  let owner: Account;
  let youth: Account;
  let orgId = "";
  let postingId = "";
  let cvVersionId = "";
  let applicationId = "";
  const stamp = Date.now().toString(36);
  const word = `kw${stamp}`;
  const orgName = `Kitwe Alerts ${stamp}`;
  const postingTitle = `Store clerk ${stamp}`;
  const alertTitle = `Solar ${word} installer`;

  const newPosting = async (o: Page, title: string, description = "Keep the store.") => {
    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title, description, responsibilities: "Count stock.", requirements: "Grade 12.",
      experience_level: "entry", work_arrangement: "remote", employment_type: "full_time", openings: 1, closing_date: lusakaDate(20),
      pay_min: 5000, pay_max: 7000, pay_period: "month",
    });
    expect(created.status()).toBe(201);
    const id = (await created.json()).data.id as string;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${id}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    return id;
  };

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["alertowner", ["client"]], ["alertreviewer", ["client"]], ["alertyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ alertowner: owner, alertyouth: youth } = made);
    const reviewer = made.alertreviewer;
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
      representative_name: "Alertowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Registers checked.",
    })).status()).toBe(200);
    await staff.context().close();
    postingId = await newPosting(o, postingTitle);
    await o.context().close();

    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const provinces = (await (await apiCall(y, "GET", `${API}/reference/provinces`)).json()).data as { id: string; name: string }[];
    expect((await apiCall(y, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Store clerk", bio: "Careful with stock.", province_id: provinces.find((p) => p.name === "Copperbelt")?.id,
      town: "Kitwe", availability: "immediately", availability_note: null, open_to: ["jobs"], industries: [], career_interests: ["Retail"],
    })).ok()).toBe(true);
    const cv = (await (await apiCall(y, "POST", `${API}/me/cvs`, { title: "Clerk CV", template: "classic" })).json()).data.id;
    cvVersionId = (await (await apiCall(y, "POST", `${API}/me/cvs/${cv}/versions`)).json()).data.id;
    await y.context().close();
  });

  test("the young person saves a search with daily alerts and manages it", async ({ browser }) => {
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    await y.setViewportSize(MOBILE);
    await y.goto(`/opportunities?q=${word}`);
    await y.getByRole("button", { name: "Save this search" }).click();
    const form = y.getByRole("form", { name: "Save the current search" });
    await expect(form.getByLabel("Name")).toHaveValue(word);
    await form.getByLabel(/Send me new matches/).check();
    await form.getByRole("button", { name: "Save" }).click();
    await expect(y.getByText("Search saved. You will hear about new matches straight away, or once a day if you chose that in Job alerts.")).toBeVisible();
    await expectNoSeriousA11yIssues(y, "opportunities with the saved search message");

    await y.getByRole("link", { name: "Manage job alerts" }).click();
    await expect(y).toHaveURL(/\/app\/talent\/jobs\/alerts$/);
    const list = y.getByRole("list", { name: "Saved searches" });
    await expect(list.getByRole("heading", { name: word })).toBeVisible();
    await expect(list).toContainText("Alerts on since");
    await expectNoSeriousA11yIssues(y, "job alerts");
    expect(await smallTargets(y)).toEqual([]);
    await y.screenshot({ path: path.join(EVIDENCE, "1-job-alerts-390.png"), fullPage: true });
    await y.context().close();
  });

  test("a matching posting is published; the daily alert comes by email and in the list; the link turns emails off", async ({ browser }) => {
    await new Promise((r) => setTimeout(r, 1_100)); // published after the alert was turned on
    const o = await signedIn(browser, owner, /\/app\//);
    const alerted = await newPosting(o, alertTitle, "Fit solar panels.");
    await o.context().close();
    expect(artisan(["ytp:job-alerts"])).toMatch(/People alerted: \d+/);

    const link = await linkFromEmail(youth.email, new RegExp(`New opportunity: ${alertTitle}`), "/job-alerts/unsubscribe");
    expect(link).toMatch(/\/job-alerts\/unsubscribe\?token=[A-Za-z0-9]{48}$/);
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const notices = y.getByRole("list", { name: "Notifications" });
    await untilShown(y, "/app/talent/notifications", () => expect(notices.getByRole("link", { name: `New opportunity: ${alertTitle}` })).toBeVisible({ timeout: 2_000 }));

    // Again the same day: nothing more.
    artisan(["ytp:job-alerts"]);
    await y.reload();
    await expect(notices.getByRole("link", { name: `New opportunity: ${alertTitle}` })).toHaveCount(1);

    // The one-click link (no sign-in) turns emails off.
    const anon = await (await browser.newContext()).newPage();
    await anon.setViewportSize(MOBILE);
    await anon.goto(link.replace("http://localhost:3000", ""));
    await expect(anon.getByRole("heading", { name: "Stop job alert emails" })).toBeVisible();
    await expectNoSeriousA11yIssues(anon, "unsubscribe");
    expect(await smallTargets(anon)).toEqual([]);
    await anon.getByRole("button", { name: "Stop job alert emails" }).click();
    await expect(anon.getByText("Job alert and recommendation emails are off.")).toBeVisible();
    await anon.context().close();
    await y.goto("/app/talent/jobs/alerts");
    await expect(y.getByRole("button", { name: "Turn job alert emails on" })).toBeVisible();
    expect(alerted).toBeTruthy();
    await y.context().close();
  });

  test("an open opportunity carries Google job-listing data and is in the sitemap", async ({ page, request }) => {
    await page.goto(`/opportunities/${postingId}`);
    const json = JSON.parse((await page.locator('script[type="application/ld+json"]').textContent()) ?? "{}");
    expect(json).toMatchObject({
      "@type": "JobPosting", title: postingTitle, jobLocationType: "TELECOMMUTE", employmentType: "FULL_TIME",
      hiringOrganization: { name: orgName }, baseSalary: { currency: "ZMW", value: { minValue: 5000, maxValue: 7000, unitText: "MONTH" } },
    });
    const sitemap = await (await request.get("/sitemap.xml")).text();
    expect(sitemap).toContain(`/opportunities/${postingId}`);
    expect(sitemap).toContain(`/organisations/${orgId}`);
    const robots = await (await request.get("/robots.txt")).text();
    expect(robots).toContain("Disallow: /app/");
    expect(robots).toMatch(/Sitemap: .*\/sitemap\.xml/);
  });

  test("the owner reopens a posting closed early, once, and copies it", async ({ browser }) => {
    const o = await signedIn(browser, owner, /\/app\//);
    const closedId = await newPosting(o, `Driver ${stamp}`);
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${closedId}/close`)).status()).toBe(200);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/postings/${closedId}`);
    const reopen = o.getByRole("form", { name: "Reopen this posting" });
    // A date typed before the page is interactive is reset by React: type it until Reopen is enabled.
    await expect(async () => {
      await reopen.getByLabel("New closing date").fill(lusakaDate(25));
      await expect(reopen.getByRole("button", { name: "Reopen" })).toBeEnabled({ timeout: 1_000 });
    }).toPass({ timeout: 30_000 });
    await expectNoSeriousA11yIssues(o, "closed posting with reopen");
    expect(await smallTargets(o)).toEqual([]);
    await o.screenshot({ path: path.join(EVIDENCE, "2-reopen-390.png"), fullPage: true });
    await reopen.getByRole("button", { name: "Reopen" }).click();
    await expect(o.getByText("Posting reopened.")).toBeVisible();
    await expect(o.getByRole("form", { name: "Extend the closing date" })).toBeVisible();

    // Closed again: reopening is not offered a second time.
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${closedId}/close`)).status()).toBe(200);
    await o.reload();
    await expect(o.getByText("A posting can be reopened only once. Copy this posting to advertise it again.")).toBeVisible();
    await o.getByRole("button", { name: "Copy into a new draft" }).click();
    await expect(o).toHaveURL(new RegExp(`/app/employer/organisations/${orgId}/postings/(?!${closedId})[0-9a-f-]{36}$`));
    await expect(o.getByRole("heading", { name: `Driver ${stamp}` })).toBeVisible();
    await o.context().close();
  });

  test("the owner proposes an interview and the young person accepts it", async ({ browser }) => {
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const sent = await apiCall(y, "POST", `${API}/me/applications`, { posting_id: postingId, cv_version_id: cvVersionId });
    expect(sent.status()).toBe(201);
    applicationId = (await sent.json()).data.id;
    await y.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/applications/${applicationId}/status`, { status: "shortlisted" })).status()).toBe(200);
    await o.setViewportSize(MOBILE);
    await o.goto(`/app/employer/organisations/${orgId}/postings/${postingId}/applications/${applicationId}`);
    await o.getByRole("button", { name: "Propose an interview" }).click();
    const form = o.getByRole("form", { name: "Interview proposal" });
    await form.getByLabel("Date").fill(lusakaDate(5));
    await form.getByLabel("Time (Lusaka)").fill("10:30");
    await form.getByLabel("Video call link").fill("https://meet.example.com/ytp-e2e");
    await expectNoSeriousA11yIssues(o, "interview proposal");
    expect(await smallTargets(o)).toEqual([]);
    await form.getByRole("button", { name: "Send the proposal" }).click();
    await expect(o.getByText("Interview proposed. The applicant has been told.")).toBeVisible();
    await expect(o.getByRole("region", { name: "Interview", exact: true })).toContainText("Waiting for the applicant");
    await o.context().close();

    await linkFromEmail(youth.email, new RegExp(`Interview invitation for ${postingTitle}`), "/app/talent/jobs/applications/");
    const y2 = await signedIn(browser, youth, /\/app\/talent$/);
    await y2.setViewportSize(MOBILE);
    await y2.goto(`/app/talent/jobs/applications/${applicationId}`);
    const section = y2.getByRole("region", { name: "Interview", exact: true });
    await expect(section).toContainText("10:30 to 11:00 (Lusaka time)");
    await expect(section.getByRole("link", { name: "Video call link" })).toHaveAttribute("href", "https://meet.example.com/ytp-e2e");
    await expectNoSeriousA11yIssues(y2, "my interview");
    expect(await smallTargets(y2)).toEqual([]);
    await y2.screenshot({ path: path.join(EVIDENCE, "3-my-interview-390.png"), fullPage: true });
    await section.getByRole("button", { name: "Accept" }).click();
    await expect(y2.getByText("You accepted the interview. The organisation has been told.")).toBeVisible();
    await expect(section).toContainText("You accepted");
    await y2.context().close();

    const o2 = await signedIn(browser, owner, /\/app\//);
    await untilShown(o2, "/app/employer/notifications", () =>
      expect(o2.getByRole("list", { name: "Notifications" }).getByRole("link", { name: `Interview accepted: ${postingTitle}` })).toBeVisible({ timeout: 2_000 }),
    );
    await o2.context().close();
  });
});
