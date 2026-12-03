import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";

import { login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 5 acceptance (M2_PLAN §1d, D-084): experience (nine types,
 * including informal work), projects and links (https only, rel attributes),
 * the Summary, unchanged completion, ownership and accessibility on desktop
 * and mobile. Runs only on the isolated database (global setup).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage5");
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

async function completion(page: Page): Promise<string | null> {
  await page.goto("/app/talent");
  return page.getByRole("progressbar", { name: "Profile completion" }).getAttribute("aria-valuenow");
}

test.describe.serial("M2 Stage 5: experience, projects and links", () => {
  let youth: { email: string; password: string };
  let completionBefore: string | null = null;

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "stage5youth", ["youth"]);
    await page.context().close();
  });

  test("empty Experience and Projects pages are accessible on desktop and mobile", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    completionBefore = await completion(page);

    for (const size of [{ width: 1280, height: 900 }, { width: 390, height: 844 }]) {
      await page.setViewportSize(size);
      await page.goto("/app/talent/profile/experience");
      await expect(page.getByText("No experience added yet")).toBeVisible();
      await expectNoSeriousA11yIssues(page, `Experience (empty, ${size.width}px)`);
      await page.goto("/app/talent/profile/projects");
      await expect(page.getByText("No projects added yet")).toBeVisible();
      await expect(page.getByText("No links added yet")).toBeVisible();
      await expectNoSeriousA11yIssues(page, `Projects (empty, ${size.width}px)`);
    }
  });

  test("adds informal work as current experience, shown self-declared", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/experience");

    await page.getByRole("button", { name: "Add experience" }).click();
    const form = page.getByRole("form", { name: "Add experience" });
    await expect(form.getByLabel("Type of experience").locator("option")).toHaveCount(10); // placeholder + nine types
    await form.getByLabel("Type of experience").selectOption("informal");
    await form.getByLabel(/Role or activity/).fill("Tailor");
    await form.getByLabel(/Organisation or business/).fill("Self-employed");
    await form.getByLabel(/Town or city/).fill("Kitwe");
    await form.getByRole("checkbox", { name: "I currently do this" }).check();
    await expect(form.getByLabel("Expected end (optional)")).toBeVisible();
    await form.getByLabel("Start month").fill("2022-03");
    await form.getByLabel(/What you did/).fill("School uniforms and chitenge dresses for customers in Kitwe.");
    await form.getByRole("button", { name: "Save experience" }).click();

    await expect(page.getByText("Experience added.")).toBeVisible();
    const list = page.getByRole("list", { name: "Your experience" });
    await expect(list.getByText("Tailor")).toBeVisible();
    await expect(list.getByText(/Informal work · Mar 2022 – present/)).toBeVisible();
    await expect(list.getByText("Self-declared")).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText(/verified by (IAZ|YTP)|IAZ/);

    // A future end date for a past role is refused by the server, with the field error shown.
    await page.getByRole("button", { name: "Add experience" }).click();
    const bad = page.getByRole("form", { name: "Add experience" });
    await bad.getByLabel("Type of experience").selectOption("volunteering");
    await bad.getByLabel(/Role or activity/).fill("Mentor");
    await bad.getByLabel(/Organisation or business/).fill("Youth club");
    await bad.getByLabel("Start month").fill("2023-01");
    const future = new Date();
    future.setUTCMonth(future.getUTCMonth() + 3);
    await bad.getByLabel("End month").fill(`${future.getUTCFullYear()}-${String(future.getUTCMonth() + 1).padStart(2, "0")}`);
    await bad.getByRole("button", { name: "Save experience" }).click();
    await expect(page.getByText("The end date cannot be in the future unless this is your current role.")).toBeVisible();
    await bad.getByRole("button", { name: "Cancel" }).click();
    await page.screenshot({ path: path.join(EVIDENCE, "experience-desktop.png"), fullPage: true });
  });

  test("adds a project and a link; only https addresses, opened safely", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/projects");

    await page.getByRole("button", { name: "Add project" }).click();
    const project = page.getByRole("form", { name: "Add project" });
    await project.getByLabel("Type").selectOption("practical");
    await project.getByLabel("Title").fill("Solar maize dryer");
    await project.getByLabel(/Web address/).fill("http://example.org/dryer");
    await project.getByRole("button", { name: "Save project" }).click();
    await expect(page.getByText("Enter a full web address starting with https://")).toBeVisible();
    await project.getByLabel(/Web address/).fill("https://example.org/dryer");
    await project.getByRole("button", { name: "Save project" }).click();
    await expect(page.getByText("Project added.")).toBeVisible();

    const projectLink = page.getByRole("link", { name: "Open Solar maize dryer on example.org (opens in a new tab)" });
    await expect(projectLink).toHaveAttribute("href", "https://example.org/dryer");
    await expect(projectLink).toHaveAttribute("target", "_blank");
    await expect(projectLink).toHaveAttribute("rel", "noopener noreferrer nofollow");

    await page.getByRole("button", { name: "Add link" }).click();
    const link = page.getByRole("form", { name: "Add link" });
    await link.getByLabel("Kind of link").selectOption("github");
    await link.getByLabel(/^Label/).fill("My code");
    await link.getByLabel(/^Web address/).fill("javascript:alert(1)");
    await link.getByRole("button", { name: "Save link" }).click();
    await expect(page.getByText("Enter a full web address starting with https://")).toBeVisible();
    await link.getByLabel(/^Web address/).fill("https://github.com/example");
    await link.getByRole("button", { name: "Save link" }).click();
    await expect(page.getByText("Link added.")).toBeVisible();
    const profileLink = page.getByRole("link", { name: "My code on github.com (opens in a new tab)" });
    await expect(profileLink).toHaveAttribute("rel", "noopener noreferrer nofollow");

    // Links are a separate section, not mixed into project records.
    await expect(page.getByRole("list", { name: "Your projects" }).getByText("My code")).toHaveCount(0);
    await expectNoSeriousA11yIssues(page, "Projects and links (with records)");
    await page.setViewportSize({ width: 390, height: 844 });
    await expectNoSeriousA11yIssues(page, "Projects and links (mobile)");
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    await page.screenshot({ path: path.join(EVIDENCE, "projects-mobile.png"), fullPage: true });
  });

  test("the Summary lists the new records and completion is unchanged", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    expect(await completion(page)).toBe(completionBefore);
    await page.goto("/app/talent/profile");
    await expect(page.getByRole("region", { name: "Experience" })).toContainText("Tailor");
    await expect(page.getByRole("region", { name: "Projects" })).toContainText("Solar maize dryer");
    await expect(page.getByRole("region", { name: "Links" })).toContainText("My code");
    await expectNoSeriousA11yIssues(page, "Profile summary");
  });

  test("another user cannot see or change these records", async ({ browser }) => {
    const ownerPage = await (await browser.newContext()).newPage();
    await login(ownerPage, youth.email, youth.password);
    await expect(ownerPage).toHaveURL(/\/app\/talent$/);
    const ids = {
      experiences: (await (await ownerPage.request.get(`${API}/me/talent/experiences`, { headers: SPA })).json()).data[0].id as string,
      projects: (await (await ownerPage.request.get(`${API}/me/talent/projects`, { headers: SPA })).json()).data[0].id as string,
      links: (await (await ownerPage.request.get(`${API}/me/talent/links`, { headers: SPA })).json()).data[0].id as string,
    };
    await ownerPage.context().close();

    const registration = await (await browser.newContext()).newPage();
    const intruder = await registerVerifiedUser(registration, "stage5other", ["youth"]);
    await registration.context().close();
    const other = await (await browser.newContext()).newPage();
    await login(other, intruder.email, intruder.password);
    await expect(other).toHaveURL(/\/app\/talent$/);
    await other.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
    const xsrf = decodeURIComponent((await other.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "");
    for (const [collection, id] of Object.entries(ids)) {
      const list = await (await other.request.get(`${API}/me/talent/${collection}`, { headers: SPA })).json();
      expect(list.data).toEqual([]);
      const res = await other.request.delete(`${API}/me/talent/${collection}/${id}`, { headers: { ...SPA, "X-XSRF-TOKEN": xsrf } });
      expect(res.status(), collection).toBe(404);
    }
    await other.context().close();
  });
});
