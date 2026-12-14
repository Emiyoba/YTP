import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 8 acceptance in the browser (M2_PLAN §1g, D-091, D-098): a super administrator assigns the
 * registry roles; a Verification Officer gives a reason, finds a young person, opens the profile and a
 * checked document using the keyboard only; a Registry Officer cannot open documents and the refusal is
 * recorded; the young person sees each access by role and downloads their data; the access log shows
 * the staff account to the super administrator. Also measures 44 px touch targets on every M2 page at
 * 390 px (closing the D-087 exception).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage8");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const CHECK_TIMEOUT = 150_000;
const REASON = "Checking the Grade 12 certificate for the bursary.";
const MOBILE = { width: 390, height: 844 };

const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);

type Account = { email: string; password: string };

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

/** Form controls and buttons in the page's main area must be at least 44 px high at 390 px (D-087, D-098). */
async function smallTargets(page: Page): Promise<string[]> {
  return page.locator("main").evaluate((main) =>
    Array.from(main.querySelectorAll<HTMLElement>("button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
      .filter((el) => el.offsetParent !== null && !el.closest("[aria-hidden=true]"))
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

async function expectTouchTargets(page: Page, name: string) {
  expect(await smallTargets(page), `Touch targets under 44 px on ${name}`).toEqual([]);
}

async function signedIn(browser: Browser, user: Account, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

async function apiCall(page: Page, method: "GET" | "POST" | "PUT", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

test.describe.serial("M2 Stage 8: registry governance", () => {
  let youth: Account;
  let officer: Account;
  let verifier: Account;
  let admin: Account;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    admin = loadState().admin;
    const accounts: Record<string, Account> = {};
    for (const [label, roles] of [["regyouth", ["youth"]], ["regofficer", ["client"]], ["regverifier", ["client"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      accounts[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ regyouth: youth, regofficer: officer, regverifier: verifier } = accounts);

    // Only a super administrator assigns registry roles (D-089).
    const su = await signedIn(browser, admin, /\/app\/admin$/);
    for (const [account, role] of [[officer, "registry_officer"], [verifier, "verification_officer"]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: [role] })).status()).toBe(200);
    }
    await su.context().close();

    // The young person uploads a document and waits for the real check.
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto("/app/talent/profile/documents");
    await page.waitForLoadState("networkidle");
    await page.locator("#document-file").setInputFiles({ name: "Grade 12 certificate.pdf", mimeType: "application/pdf", buffer: pdf("Grade 12") });
    await expect(page.getByText("Ready", { exact: true })).toBeVisible({ timeout: CHECK_TIMEOUT });
    await page.context().close();
  });

  test("a verification officer gives a reason, finds the young person and opens the profile and a document, keyboard only", async ({ browser }) => {
    const page = await signedIn(browser, verifier, /\/app\/admin$/);
    await expect(page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Talent registry/ })).toBeVisible();
    await expect(page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Registry access log/ })).toHaveCount(0);
    await page.goto("/app/admin/registry");
    await expect(page.getByRole("heading", { name: "Talent registry" })).toBeVisible();
    await page.waitForLoadState("networkidle");
    await expectNoSeriousA11yIssues(page, "Talent registry");

    // No reason: refused with the reasons linked to the fields.
    await page.getByLabel("Name or exact email address").focus();
    await page.keyboard.type(youth.email);
    await page.keyboard.press("Enter");
    await expect(page.getByText("The reason field is required.")).toBeVisible();
    await expect(page.getByLabel("Reason", { exact: true })).toHaveAttribute("aria-invalid", "true");

    await page.getByLabel("Category").focus();
    await page.keyboard.press("ArrowDown"); // first category: Verification
    await page.getByLabel("Reason", { exact: true }).focus();
    await page.keyboard.type(REASON);
    await page.getByRole("button", { name: "Search" }).focus();
    await page.keyboard.press("Enter");
    const result = page.getByRole("list", { name: "Search results" }).getByRole("button", { name: /Open profile of Regyouth E2E/ });
    await expect(result).toBeVisible();
    await result.focus();
    await page.keyboard.press("Enter");
    await expect(page.getByRole("heading", { name: "Regyouth E2E" })).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText(youth.email);
    await expectNoSeriousA11yIssues(page, "Registry profile view");

    const open = page.getByRole("button", { name: "Open document Grade 12 certificate.pdf" });
    await open.focus();
    const downloading = page.waitForEvent("download");
    await page.keyboard.press("Enter");
    const download = await downloading;
    expect(download.suggestedFilename()).toBe("Grade 12 certificate.pdf");
    expect(readFileSync(await download.path()).toString()).toContain("Grade 12");

    await page.setViewportSize(MOBILE);
    await expectTouchTargets(page, "Registry profile view (390 px)");
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "registry-390.png"), fullPage: true });
    await page.context().close();
  });

  test("a registry officer cannot open documents and the refusal is recorded", async ({ browser }) => {
    const page = await signedIn(browser, officer, /\/app\/admin$/);
    const found = await (await apiCall(page, "POST", `${API}/admin/registry/search`, { query: youth.email, reason_category: "support_request", reason: "They asked us to check their profile." })).json();
    const userId = found.data[0].id as string;
    const profile = await apiCall(page, "POST", `${API}/admin/registry/${userId}/profile-access`, { reason_category: "support_request", reason: "They asked us to check their profile." });
    expect(profile.status()).toBe(200);
    expect((await profile.json()).data.documents).toBeUndefined();
    const denied = await apiCall(page, "POST", `${API}/admin/registry/${userId}/documents/00000000-0000-0000-0000-000000000000/access`, { reason_category: "verification", reason: REASON });
    expect(denied.status()).toBe(403);
    expect((await apiCall(page, "GET", `${API}/admin/registry/access-log`)).status()).toBe(403);
    await page.context().close();
  });

  test("the young person sees each access by role and downloads their data", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto("/app/talent/profile/privacy");
    const list = page.getByRole("list", { name: "Registry access to your data" });
    await expect(list.getByText("Verification Officer opened your profile")).toBeVisible();
    await expect(list.getByText("Registry Officer opened your profile")).toBeVisible();
    await expect(list.getByText("Grade 12 certificate.pdf")).toBeVisible();
    await expect(list.getByText(`Reason: ${REASON}`).first()).toBeVisible();
    for (const staff of [officer.email, verifier.email, "Regverifier", "Regofficer"]) {
      await expect(page.getByRole("main")).not.toContainText(staff);
    }
    await expectNoSeriousA11yIssues(page, "Privacy (access history)");

    const downloading = page.waitForEvent("download");
    await page.getByRole("button", { name: "Download my data" }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toMatch(/^my-ytp-data-\d{4}-\d{2}-\d{2}\.json$/);
    const data = JSON.parse(readFileSync(await download.path(), "utf8"));
    expect(data.account.email).toBe(youth.email);
    expect(data.registry_access.map((a: { role: string }) => a.role)).toEqual(expect.arrayContaining(["Verification Officer", "Registry Officer"]));
    expect(JSON.stringify(data)).not.toContain(verifier.email);
    await expect(page.getByRole("status", { name: "Data download status" })).toContainText("Your data file has been downloaded.");
    await page.context().close();
  });

  test("the super administrator sees the access log with the staff account; viewing it is recorded", async ({ browser }) => {
    const page = await signedIn(browser, admin, /\/app\/admin$/);
    await expect(page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Registry access log/ })).toBeVisible();
    await expect(page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Talent registry/ })).toHaveCount(0); // sees the log, cannot search
    await page.goto("/app/admin/registry/access-log");
    const table = page.getByRole("table", { name: "Registry access log, newest first" });
    await expect(table.getByText(verifier.email).first()).toBeVisible();
    await expect(table.getByText(officer.email).first()).toBeVisible();
    await expect(table.getByText("Denied").first()).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Registry access log");

    await page.getByLabel("Outcome").selectOption("denied");
    await page.getByRole("button", { name: "Filter" }).click();
    await expect(page).toHaveURL(/outcome=denied/);
    await expect(table.getByText("Granted")).toHaveCount(0);

    const audit = await (await apiCall(page, "GET", `${API}/admin/audit-logs?action=audit.protected_viewed`)).json();
    expect(audit.data.some((e: { metadata: { view: string } }) => e.metadata.view === "registry_access_log")).toBe(true);
    await page.context().close();
  });

  test("every M2 page meets 44 px touch targets at 390 px", async ({ browser }) => {
    test.setTimeout(240_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    const pages = [
      "/app/talent",
      "/app/talent/profile",
      ...["personal", "privacy", "education", "certifications", "skills", "languages", "reviews", "experience", "projects", "referees", "documents"].map((t) => `/app/talent/profile/${t}`),
      "/app/talent/cvs",
      "/app/talent/settings",
    ];
    const failures: string[] = [];
    for (const url of pages) {
      await page.goto(url);
      await page.waitForLoadState("networkidle");
      failures.push(...(await smallTargets(page)).map((f) => `${url}: ${f}`));
    }
    expect(failures, "Touch targets under 44 px").toEqual([]);
    await page.context().close();
  });
});
