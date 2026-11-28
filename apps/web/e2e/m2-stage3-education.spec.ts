import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";

import { loadState, login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 3 acceptance (M2_PLAN §1a, D-048 to D-051): education and
 * certifications, ordering, self-declared badges, completion, accessibility.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage3");
mkdirSync(EVIDENCE, { recursive: true });
const API = "http://localhost:8000/api/v1";
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

function monthsFromNow(offset: number): string {
  const d = new Date();
  d.setUTCDate(1);
  d.setUTCMonth(d.getUTCMonth() + offset);
  return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, "0")}`;
}

async function fillEducation(page: Page, data: { level: string; qualification: string; institution: string; status: string; start: string; end?: string }) {
  await page.getByLabel("Level").selectOption({ label: data.level });
  await page.getByLabel("Qualification or award").fill(data.qualification);
  await page.getByLabel("Institution").fill(data.institution);
  await page.getByRole("radio", { name: data.status }).check();
  await page.getByLabel("Start month").fill(data.start);
  if (data.end) await page.getByLabel(/End month|Expected completion/).fill(data.end);
}

test.describe.serial("M2 Stage 3: education and certifications", () => {
  let youth: { email: string; password: string };

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "eduyouth", ["youth"]);
    await page.context().close();
  });

  test("empty states are accessible and Zambia is the default country", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);

    await page.goto("/app/talent/profile/education");
    await expect(page.getByText("No education added yet")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Education (empty)");
    await page.goto("/app/talent/profile/certifications");
    await expect(page.getByText("No certifications added yet")).toBeVisible();
    await expect(page.getByText(/optional and do not affect your profile completion/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Certifications (empty)");

    await page.goto("/app/talent/profile/education");
    await page.getByRole("button", { name: "Add education" }).click();
    await expect(page.getByLabel("Country (optional)")).toHaveValue(/.+/);
    await expect(page.getByLabel("Country (optional)").locator("option:checked")).toHaveText("Zambia");
  });

  test("adds, edits, reorders and deletes education; every record is self-declared", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/education");

    // Completed degree.
    await page.getByRole("button", { name: "Add education" }).click();
    await fillEducation(page, { level: "Bachelor's degree", qualification: "BSc Statistics", institution: "University of Zambia", status: "Completed", start: "2019-01", end: "2023-01" });
    await page.getByRole("button", { name: "Save education" }).click();
    await expect(page.getByText("Education added.")).toBeVisible();

    // Currently studying without an expected end date (valid).
    await page.getByRole("button", { name: "Add education" }).click();
    await fillEducation(page, { level: "Master's degree", qualification: "MSc Public Health", institution: "University of Zambia", status: "Currently studying", start: "2024-02" });
    await expect(page.getByLabel("Expected completion (optional)")).toBeVisible();
    await page.getByRole("button", { name: "Save education" }).click();
    await expect(page.getByText("Education added.")).toBeVisible();

    // Invalid: completed with a future end date.
    await page.getByRole("button", { name: "Add education" }).click();
    await fillEducation(page, { level: "Diploma", qualification: "Diploma in Journalism", institution: "Evelyn Hone College", status: "Completed", start: "2020-01", end: monthsFromNow(2) });
    await page.getByRole("button", { name: "Save education" }).click();
    await expect(page.getByText("The end date cannot be in the future unless you are currently studying.")).toBeVisible();
    await page.getByRole("button", { name: "Cancel" }).click();

    const list = page.getByRole("list", { name: "Your education" });
    await expect(list.getByRole("listitem")).toHaveCount(2);
    await expect(list.getByText("Self-declared")).toHaveCount(2);
    await expect(page.getByText(/verified by IAZ will be introduced/i)).toHaveCount(0); // note wording: "Verification by IAZ will be introduced"

    // Reorder: move the master's to the top.
    await page.getByRole("button", { name: "Move up: MSc Public Health, University of Zambia" }).click();
    await expect(page.getByText("Order saved.")).toBeVisible();
    await expect(list.getByRole("listitem").first()).toContainText("MSc Public Health");
    await page.reload();
    await expect(page.getByRole("list", { name: "Your education" }).getByRole("listitem").first()).toContainText("MSc Public Health");

    // Edit.
    await page.getByRole("button", { name: "Edit BSc Statistics, University of Zambia" }).click();
    await page.getByLabel("Grade or classification (optional)").fill("Merit");
    await page.getByRole("button", { name: "Save changes" }).click();
    await expect(page.getByText("Education updated.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Education (filled)");
    await page.screenshot({ path: path.join(EVIDENCE, "1-education-list.png"), fullPage: true });

    // Delete with confirmation, then re-add so completion keeps an education record.
    await page.getByRole("button", { name: "Delete BSc Statistics, University of Zambia" }).click();
    await expect(page.getByText("Delete this record? This cannot be undone.")).toBeVisible();
    await page.getByRole("button", { name: "Delete", exact: true }).click();
    await expect(page.getByText("Record deleted.")).toBeVisible();
    await expect(page.getByRole("list", { name: "Your education" }).getByRole("listitem")).toHaveCount(1);
  });

  test("certifications: optional, expired label by date, safe https link", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/certifications");

    await page.getByRole("button", { name: "Add certification" }).click();
    await page.getByLabel("Certification name").fill("First Aid");
    await page.getByLabel("Issuing organisation").fill("Red Cross");
    await page.getByLabel("Issue month (optional)").fill("2020-01");
    await page.getByLabel("Expiry month (optional)").fill("2022-01");
    await page.getByLabel("Credential link (optional)").fill("http://insecure.example.org");
    await page.getByRole("button", { name: "Save certification" }).click();
    await expect(page.getByText("Enter a full web address starting with https://").first()).toBeVisible();

    await page.getByLabel("Credential link (optional)").fill("https://credentials.example.org/first-aid");
    await page.getByRole("button", { name: "Save certification" }).click();
    await expect(page.getByText("Certification added.")).toBeVisible();

    const item = page.getByRole("list", { name: "Your certifications" }).getByRole("listitem").first();
    await expect(item.getByText("Expired")).toBeVisible();
    await expect(item.getByText("Self-declared")).toBeVisible();
    await expect(item.getByRole("link", { name: /Credential link/ })).toHaveAttribute("rel", "noopener noreferrer nofollow");
    await expectNoSeriousA11yIssues(page, "Certifications (filled)");
    await page.screenshot({ path: path.join(EVIDENCE, "2-certifications.png"), fullPage: true });
  });

  test("completion: education counts (1 of 8 = 13%), certifications do not", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    const bar = page.getByRole("progressbar", { name: "Profile completion" });
    await expect(bar).toHaveAttribute("aria-valuenow", "13"); // education only; no personal profile yet
    await expect(page.getByText(/may change as new sections become available/)).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "3-overview-completion.png"), fullPage: true });

    await page.goto("/app/talent/profile");
    await expect(page.getByRole("region", { name: "Education" })).toContainText("MSc Public Health");
    await expect(page.getByRole("region", { name: "Certifications (optional)" })).toContainText("First Aid");
  });

  test("records are refused to other users, and verification cannot be set", async ({ page, browser }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    const own = await (await page.request.get(`${API}/me/talent/education`, { headers: SPA })).json();
    const id = own.data[0].id as string;
    expect(own.data[0].verification).toEqual({ status: "self_declared", label: "Self-declared" });

    // A non-Youth account (the run's super admin) cannot read or change them.
    const other = await browser.newContext();
    const adminPage = await other.newPage();
    const { admin } = loadState();
    await login(adminPage, admin.email, admin.password);
    await expect(adminPage).toHaveURL(/\/app\/admin$/);
    expect((await adminPage.request.get(`${API}/me/talent/education`, { headers: SPA })).status()).toBe(403);
    // Trying to change that exact record (with a valid CSRF token) is refused too.
    await adminPage.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
    const xsrf = (await other.cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
    const attempt = await adminPage.request.delete(`${API}/me/talent/education/${id}`, {
      headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) },
    });
    expect(attempt.status()).toBe(403);
    await other.close();

    // The record is untouched.
    const after = await (await page.request.get(`${API}/me/talent/education`, { headers: SPA })).json();
    expect(after.data.map((r: { id: string }) => r.id)).toContain(id);
  });

  test("mobile: education page works without horizontal scrolling", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/education");
    await page.getByRole("button", { name: "Add education" }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await expectNoSeriousA11yIssues(page, "Education form (mobile)");
    await page.screenshot({ path: path.join(EVIDENCE, "4-mobile-education-form.png"), fullPage: true });
  });
});
