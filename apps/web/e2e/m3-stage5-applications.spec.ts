import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.5 acceptance in the browser (M3_PLAN §M3.5, D-107): a young person applies to an open posting
 * with a saved CV and an answer, after reviewing exactly what will be sent; the organisation opens
 * the CV (recorded), shortlists and keeps a note; the young person sees the status and "Viewed by",
 * then withdraws and deletes the application. The organisation, its verification, the posting and
 * the CV are prepared through the API (documents checked by the real ClamAV).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage5");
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
  // getByRole skips the hidden copy of the previous route that Next.js keeps for instant Back.
  return page.getByRole("main").evaluate((main) =>
    Array.from(main.querySelectorAll<HTMLElement>("button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
      .filter((el) => el.offsetParent !== null)
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext({ acceptDownloads: true })).newPage();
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

test.describe.serial("M3 Stage 5: applications", () => {
  let owner: Account;
  let youth: Account;
  let orgId = "";
  let postingId = "";
  let applicationPath = "";
  const stamp = Date.now().toString(36);
  const title = `Electrical apprentice ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["appowner", ["client"]], ["appreviewer", ["client"]], ["appyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ appowner: owner, appyouth: youth } = made);
    const reviewer = made.appreviewer;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: `Kafue Electrics ${stamp}`, type: "company", contact_email: owner.email })).json()).data.id;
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
      representative_name: "Appowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const filters = (await (await apiCall(o, "GET", `${API}/opportunities`)).json()).filters;
    const lusaka = filters.provinces.find((p: { name: string }) => p.name === "Lusaka").id;
    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title, description: "Wire homes and small businesses.", responsibilities: "Install wiring.", requirements: "Trade test certificate.",
      experience_level: "entry", work_arrangement: "on_site", employment_type: "full_time", openings: 2, province_id: lusaka,
      closing_date: lusakaDate(20), questions: ["When can you start?"],
    });
    postingId = (await created.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();

    // The young person's profile and a saved CV version, through the API.
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    expect((await apiCall(y, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Electrical technician", bio: "Trade-tested electrician.", province_id: lusaka, town: "Lusaka",
      availability: "immediately", availability_note: null, open_to: ["jobs"], industries: [filters.industries[0].id], career_interests: ["Electrician"],
    })).ok()).toBe(true);
    const cv = (await (await apiCall(y, "POST", `${API}/me/cvs`, { title: "Electrician CV", template: "classic" })).json()).data.id;
    expect((await apiCall(y, "POST", `${API}/me/cvs/${cv}/versions`)).status()).toBe(201);
    await y.context().close();
  });

  test("a young person reviews and sends an application", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto(`/opportunities/${postingId}`);
    await page.getByRole("link", { name: /^Apply/ }).click();
    await expect(page.getByRole("heading", { name: `Apply: ${title}` })).toBeVisible();
    await expect(page.getByLabel(/Electrician CV · version 1/)).toBeChecked();
    await page.getByLabel("Cover note (optional)").fill("I am a trade-tested electrician and can start at once.");
    await page.getByLabel("When can you start?").fill("Immediately.");
    await expectNoSeriousA11yIssues(page, "Apply");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the apply page").toEqual([]);
    await page.getByRole("button", { name: "Review before sending" }).click();
    await expect(page.getByRole("heading", { name: "Check before sending" })).toBeVisible();
    await expect(page.getByText(/self-declared/)).toBeVisible();
    await expect(page.getByText("Immediately.")).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "review-390.png"), fullPage: true });
    await page.getByRole("button", { name: "Send application" }).click();
    await expect(page.getByText("Application sent. You can follow it here.")).toBeVisible();
    applicationPath = new URL(page.url()).pathname;
    await expect(page.getByText("Nobody has opened your CV or documents yet.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "My application");
    await page.context().close();
  });

  test("the organisation opens the CV, shortlists and keeps a note", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/postings/${postingId}`);
    await page.getByRole("link", { name: "See the applications" }).click();
    await page.getByRole("link", { name: /Appyouth/ }).click();
    await expect(page.getByText(/self-declared/)).toBeVisible();
    await expect(page.getByText("Immediately.")).toBeVisible();
    const download = page.waitForEvent("download");
    await page.getByRole("button", { name: /Open CV/ }).click();
    expect((await download).suggestedFilename()).toMatch(/\.pdf$/);
    await page.getByRole("button", { name: "Shortlist" }).click();
    await expect(page.getByText("Status: Shortlisted.")).toBeVisible();
    await page.getByRole("textbox", { name: /Add a note/ }).fill("Good practical experience.");
    await page.getByRole("button", { name: "Add note" }).click();
    await expect(page.getByText("Good practical experience.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Application (organisation)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the application page").toEqual([]);
    await page.context().close();
  });

  test("the young person sees the status and who opened the CV, then withdraws and deletes", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto(applicationPath);
    await expect(page.getByText("Shortlisted").first()).toBeVisible();
    await expect(page.getByText(/Viewed by Kafue Electrics .*\(your CV\)/)).toBeVisible();
    await expect(page.getByText("Good practical experience.")).toHaveCount(0);
    await page.getByRole("button", { name: "Withdraw…" }).click();
    await page.getByRole("button", { name: "Withdraw application" }).click();
    await expect(page.getByText("Withdrawn").first()).toBeVisible();
    await page.getByRole("button", { name: "Delete this withdrawn application" }).click();
    await expect(page).toHaveURL(/\/app\/talent\/jobs$/);
    await expect(page.getByText("You have not applied for anything yet.")).toBeVisible();
    await page.context().close();
  });
});
