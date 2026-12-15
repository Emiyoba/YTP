import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.2 acceptance in the browser (M3_PLAN §M3.2, D-104): an owner uploads the company checklist
 * documents, which pass the real ClamAV check, and submits with the declaration; a YTP Staff reviewer
 * opens a document and asks for changes; the owner replaces a document and submits again; the
 * reviewer verifies and the owner sees "Verified organisation" with the date, with the name and type
 * now fixed.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage2");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const CHECK_TIMEOUT = 150_000;
const MOBILE = { width: 390, height: 844 };
const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);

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
  return page.locator("main").evaluate((main) =>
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

async function apiCall(page: Page, method: "GET" | "PUT", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

async function upload(page: Page, kind: string, name: string) {
  const form = page.getByRole("form", { name: "Upload a document" });
  await form.getByLabel("What is this document?").selectOption(kind);
  await form.getByLabel("File", { exact: true }).setInputFiles({ name, mimeType: "application/pdf", buffer: pdf(name) });
  await form.getByRole("button", { name: "Upload" }).click();
  await expect(page.getByText("File uploaded. It is being checked for security.")).toBeVisible();
}

/** Reloads until every uploaded document has passed the real ClamAV check. */
async function waitForChecks(page: Page, count: number) {
  await expect(async () => {
    await page.reload();
    const list = page.getByRole("list", { name: "Uploaded documents" });
    await expect(list.getByText(/· Checked$/)).toHaveCount(count, { timeout: 2_000 });
  }).toPass({ timeout: CHECK_TIMEOUT, intervals: [3_000] });
}

test.describe.serial("M3 Stage 2: organisation verification", () => {
  let owner: Account;
  let reviewer: Account;
  let verificationPath = "";
  let reviewPath = "";
  const orgName = `Kafue Solar ${Date.now().toString(36)}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["verowner", "verreviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ verowner: owner, verreviewer: reviewer } = made);

    // Roles through the API for speed: Employer for the owner (D-030), YTP Staff for the reviewer
    // (a staff role, assigned only by a super administrator).
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();
  });

  test("an owner uploads the checklist documents and submits with the declaration", async ({ browser }) => {
    test.setTimeout(300_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto("/app/employer/organisations/new");
    await page.getByLabel("Organisation name").fill(orgName);
    await page.getByLabel("Type of organisation").selectOption("company");
    await page.getByRole("button", { name: "Create organisation" }).click();
    await expect(page.getByRole("heading", { name: orgName })).toBeVisible();
    await expect(page.getByText("Not verified")).toBeVisible();

    await page.getByRole("link", { name: "Verification" }).click();
    await expect(page).toHaveURL(/\/verification$/);
    verificationPath = new URL(page.url()).pathname;
    await expect(page.getByRole("heading", { name: "Documents needed" })).toBeVisible();
    await expect(page.getByText(/Still needed: PACRA certificate.*ZRA TPIN certificate/)).toBeVisible();
    await page.waitForLoadState("networkidle");

    await upload(page, "pacra_certificate", "pacra-certificate.pdf");
    await upload(page, "zra_tpin", "zra-tpin.pdf");
    await waitForChecks(page, 2);
    await expectNoSeriousA11yIssues(page, "Verification (owner, ready to submit)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the verification page").toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "verification-owner-390.png"), fullPage: true });

    const submit = page.getByRole("form", { name: "Submit for verification" });
    await submit.getByLabel("Your full name").fill("Verowner Test");
    await submit.getByLabel("Your position in the organisation").fill("Managing Director");
    await submit.getByLabel(/I confirm that I am authorised/).check();
    await submit.getByRole("button", { name: "Submit for verification" }).click();
    await expect(page.getByText("Submitted. The YTP team will review your organisation.")).toBeVisible();
    await expect(page.getByText("Waiting for YTP review").first()).toBeVisible();
    await expect(page.getByRole("form", { name: "Upload a document" })).toHaveCount(0);
    await page.context().close();
  });

  test("a YTP Staff reviewer opens a document and asks for changes", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, reviewer, /\/app\//);
    await page.goto("/app/admin");
    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Organisation verification/ }).click();
    await expect(page.getByRole("heading", { name: "Organisation verification" })).toBeVisible();
    await page.getByRole("link", { name: new RegExp(orgName) }).click();
    await expect(page).toHaveURL(/\/app\/admin\/organisations\/[0-9a-f-]{36}$/);
    reviewPath = new URL(page.url()).pathname;
    await expect(page.getByText("Verowner Test", { exact: false }).first()).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Organisation review");

    const download = page.waitForEvent("download");
    await page.getByRole("button", { name: /Open\s*pacra-certificate\.pdf/ }).click();
    expect((await download).suggestedFilename()).toBe("pacra-certificate.pdf");

    const form = page.getByRole("form", { name: "Decision" });
    await form.getByLabel("Ask for changes").check();
    await form.getByLabel("Reason").fill("The TPIN certificate is unreadable. Please upload a clearer copy.");
    await form.getByRole("button", { name: "Record decision" }).click();
    await expect(page.getByText("Decision recorded.")).toBeVisible();
    await expect(page.getByRole("form", { name: "Decision" })).toHaveCount(0);
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the review page").toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "review-390.png"), fullPage: true });
    await page.context().close();
  });

  test("the owner replaces the document and submits again", async ({ browser }) => {
    test.setTimeout(300_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(verificationPath);
    await expect(page.getByText("The TPIN certificate is unreadable. Please upload a clearer copy.").first()).toBeVisible();
    await page.getByRole("button", { name: /Remove\s*zra-tpin\.pdf/ }).click();
    await expect(page.getByText("File removed.")).toBeVisible();
    await page.waitForLoadState("networkidle");
    await upload(page, "zra_tpin", "zra-tpin-clear.pdf");
    await waitForChecks(page, 2);
    const submit = page.getByRole("form", { name: "Submit for verification" });
    await submit.getByLabel("Your full name").fill("Verowner Test");
    await submit.getByLabel("Your position in the organisation").fill("Managing Director");
    await submit.getByLabel(/I confirm that I am authorised/).check();
    await submit.getByRole("button", { name: "Submit for verification" }).click();
    await expect(page.getByText("Submitted. The YTP team will review your organisation.")).toBeVisible();
    await page.context().close();
  });

  test("the reviewer verifies; the owner sees it and the name and type are fixed", async ({ browser }) => {
    test.setTimeout(120_000);
    const staff = await signedIn(browser, reviewer, /\/app\//);
    await staff.goto(reviewPath);
    const form = staff.getByRole("form", { name: "Decision" });
    await form.getByLabel("Verify the organisation").check();
    await form.getByLabel("Reason").fill("PACRA certificate and TPIN match the public registers.");
    await form.getByRole("button", { name: "Record decision" }).click();
    await expect(staff.getByText("Decision recorded.")).toBeVisible();
    await staff.context().close();

    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto("/app/employer");
    await expect(page.getByText(/Verified organisation · since/)).toBeVisible();
    await page.goto(verificationPath);
    await expect(page.getByText(/Verified on .*; valid until/)).toBeVisible();
    await expect(page.getByText("PACRA certificate and TPIN match the public registers.")).toHaveCount(0);
    await page.goto(verificationPath.replace(/\/verification$/, "/profile")); // U7a: the details form
    await expect(page.getByLabel("Type of organisation")).toBeDisabled();
    await expectNoSeriousA11yIssues(page, "Organisation profile (verified)");
    await page.context().close();
  });
});
