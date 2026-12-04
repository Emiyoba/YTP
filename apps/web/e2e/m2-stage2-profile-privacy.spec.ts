import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";

import { login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 2 acceptance (M2_PLAN §8): personal profile, completion,
 * privacy and consent, and automated accessibility checks (D-040).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage2");
mkdirSync(EVIDENCE, { recursive: true });

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

test.describe.serial("M2 Stage 2: personal profile, privacy and consent", () => {
  let youth: { email: string; password: string };

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "profileyouth", ["youth"]);
    await page.context().close();
  });

  test("a new youth starts at 0% with guidance, and nothing is created by viewing", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);

    const bar = page.getByRole("progressbar", { name: "Profile completion" });
    await expect(bar).toHaveAttribute("aria-valuenow", "0");
    await expect(page.getByText("It is not a rating of you or your employability.", { exact: false })).toBeVisible();
    await expect(page.getByRole("link", { name: "Choose your career stage" })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Overview");

    await page.goto("/app/talent/profile");
    await expect(page.getByText("You have not saved a profile yet.")).toBeVisible();
    await expect(page.getByRole("navigation", { name: "Profile sections" }).getByText("Later update")).toHaveCount(0); // every section is open (Experience and Projects opened in Stage 5, D-084)
  });

  test("an incomplete profile can be saved, then finished later; completion rises", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/personal");
    await expectNoSeriousA11yIssues(page, "Personal profile (empty)");

    // Required choices only.
    await page.getByRole("radio", { name: "Graduate" }).check();
    await page.getByRole("radio", { name: "Within 1 month" }).check();
    await page.getByRole("button", { name: "Save profile" }).click();
    await expect(page.getByText(/Your profile has been saved/)).toBeVisible();

    await page.goto("/app/talent");
    await expect(page.getByRole("progressbar", { name: "Profile completion" })).toHaveAttribute("aria-valuenow", "25"); // 2 of 8 (D-050)

    // Continue later.
    await page.goto("/app/talent/profile/personal");
    await page.getByLabel("Headline").fill("Statistics graduate interested in health data");
    await page.getByLabel("Biography").fill("I studied statistics at university and want to work with public health and community data in Zambia.");
    await page.getByLabel("Province").selectOption({ label: "Lusaka" });
    await page.getByLabel("Town or city").fill("Lusaka");
    await page.getByRole("checkbox", { name: "Internships" }).check();
    await page.getByRole("checkbox", { name: "Health and social care" }).check();
    await page.getByRole("checkbox", { name: "ICT and digital" }).check();
    await page.getByLabel("Add a career interest").fill("Data analyst");
    await page.getByRole("button", { name: "Add" }).click();
    await page.getByRole("button", { name: "Save profile" }).click();
    await expect(page.getByText(/Your profile has been saved/)).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "1-personal-profile.png"), fullPage: true });

    await page.goto("/app/talent");
    await expect(page.getByRole("progressbar", { name: "Profile completion" })).toHaveAttribute("aria-valuenow", "88"); // 7 of 8: education still to add (D-050)
    await expect(page.getByRole("link", { name: "Add at least one education record" })).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "2-overview-completion.png"), fullPage: true });

    // Completing the profile did not make it discoverable.
    await page.goto("/app/talent/profile");
    await expect(page.getByText("Private", { exact: true })).toBeVisible();
  });

  test("privacy: agreement makes the profile findable by verified employers; withdrawal is recorded", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/privacy");
    await expectNoSeriousA11yIssues(page, "Privacy");

    await expect(page.getByText("Private", { exact: true })).toBeVisible();
    await expect(page.getByText("Nothing.")).toBeVisible();
    const record = page.getByRole("button", { name: "Record my agreement" });
    await expect(record).toBeDisabled();

    await page.getByRole("checkbox", { name: /I have read this statement/ }).check();
    await record.click();
    await expect(page.getByText("Your agreement has been recorded.")).toBeVisible();
    await expect(page.getByText("Agreed to employer discovery").first()).toBeVisible();
    await expect(page.getByText("Your profile.", { exact: true })).toBeVisible(); // M3.7: verified employers can now find it
    await page.screenshot({ path: path.join(EVIDENCE, "3-privacy-agreed.png"), fullPage: true });

    await page.getByRole("button", { name: "Withdraw and make my profile private" }).click();
    await expect(page.getByText("Your profile is private. Your withdrawal has been recorded.")).toBeVisible();
    const history = page.getByRole("region", { name: "Your consent history" });
    await expect(history.getByRole("listitem")).toHaveCount(2);
    await expect(history.getByRole("listitem").first()).toContainText("Withdrew agreement");
    await page.screenshot({ path: path.join(EVIDENCE, "4-privacy-history.png"), fullPage: true });

    // The API agrees: private, nothing active.
    const state = await (await page.request.get("http://localhost:8000/api/v1/me/privacy", {
      headers: { Accept: "application/json", Referer: "http://localhost:3000/" },
    })).json();
    expect(state).toMatchObject({ visibility: "private", employer_discovery_active: true, findable: false, consent: { granted: false } });
  });

  test("mobile: profile pages work in the drawer layout without horizontal scrolling", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/personal");
    await expect(page.getByRole("button", { name: "Save profile" })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await expectNoSeriousA11yIssues(page, "Personal profile (mobile)");
    await page.screenshot({ path: path.join(EVIDENCE, "5-mobile-personal.png"), fullPage: true });
  });
});
