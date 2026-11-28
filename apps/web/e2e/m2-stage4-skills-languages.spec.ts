import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";

import { loadState, login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 4.1 acceptance (M2_PLAN §1b, D-055 to D-072): skills and languages,
 * catalogue or own wording, no approval step, completion unchanged, accessibility.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage4-1");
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

test.describe.serial("M2 Stage 4.1: skills and languages", () => {
  let youth: { email: string; password: string };
  let completionBefore: string | null = null;

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "skillsyouth", ["youth"]);
    await page.context().close();
  });

  test("empty Skills and Languages pages are accessible", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    completionBefore = await completion(page);

    await page.goto("/app/talent/profile/skills");
    await expect(page.getByText("No skills added yet")).toBeVisible();
    await expect(page.getByText(/do not change your profile completion/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Skills (empty)");

    await page.goto("/app/talent/profile/languages");
    await expect(page.getByText("No languages added yet")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Languages (empty)");
  });

  test("adds a catalogue skill and a skill in the user's own words, immediately and self-declared", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/skills");

    // Catalogue skill, found through an alias, chosen with the keyboard.
    const search = page.getByRole("combobox", { name: "Add a skill" });
    await search.fill("ms excel");
    await expect(page.getByRole("option", { name: /Microsoft Excel/ })).toBeVisible();
    await search.press("ArrowDown");
    await search.press("Enter");
    const add = page.getByRole("form", { name: "Add Microsoft Excel" });
    await add.getByRole("radio", { name: /Intermediate/ }).check();
    await add.getByLabel("Experience (optional)").selectOption("1_2");
    await add.getByRole("button", { name: "Save skill" }).click();
    await expect(page.getByText("Microsoft Excel added.")).toBeVisible();

    // A skill nobody else has: added in the user's own words, shown straight away.
    await page.getByRole("combobox", { name: "Add a skill" }).fill("Chitenge garment printing");
    await page.getByRole("option", { name: "Add “Chitenge garment printing” as your own skill" }).click();
    const own = page.getByRole("form", { name: "Add Chitenge garment printing" });
    await own.getByRole("radio", { name: /Advanced/ }).check();
    await own.getByRole("checkbox", { name: "Mark as a top skill" }).check();
    await own.getByRole("button", { name: "Save skill" }).click();
    await expect(page.getByText("Chitenge garment printing added.")).toBeVisible();

    const list = page.getByRole("list", { name: "Your skills" });
    await expect(list.getByRole("listitem")).toHaveCount(2);
    await expect(list.getByRole("listitem").first()).toContainText("Chitenge garment printing"); // top skill first
    await expect(list.getByText("Self-declared")).toHaveCount(2);
    await expect(page.getByText(/pending|awaiting|approval/i)).toHaveCount(0);

    // Already-added skills cannot be chosen again.
    await page.getByRole("combobox", { name: "Add a skill" }).fill("excel");
    await expect(page.getByRole("option", { name: /Microsoft Excel/ })).toHaveAttribute("aria-disabled", "true");
    await page.getByRole("combobox", { name: "Add a skill" }).press("Escape");

    // Edit, then remove with confirmation.
    await page.getByRole("button", { name: "Edit Microsoft Excel" }).click();
    await page.getByRole("form", { name: "Edit Microsoft Excel" }).getByRole("radio", { name: /Advanced/ }).check();
    await page.getByRole("button", { name: "Save changes" }).click();
    await expect(page.getByText("Skill updated.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Skills (filled)");
    await page.screenshot({ path: path.join(EVIDENCE, "1-skills.png"), fullPage: true });

    await page.getByRole("combobox", { name: "Add a skill" }).fill("Kapenta fishing");
    await page.getByRole("option", { name: "Add “Kapenta fishing” as your own skill" }).click();
    await page.getByRole("form", { name: "Add Kapenta fishing" }).getByRole("radio", { name: /Beginner/ }).check();
    await page.getByRole("button", { name: "Save skill" }).click();
    await expect(page.getByText("Kapenta fishing added.")).toBeVisible();
    await page.getByRole("button", { name: "Remove Kapenta fishing" }).click();
    await page.getByRole("group", { name: "Confirm removing Kapenta fishing" }).getByRole("button", { name: "Remove" }).click();
    await expect(page.getByText("Kapenta fishing removed.")).toBeVisible();
    await expect(page.getByRole("list", { name: "Your skills" }).getByRole("listitem")).toHaveCount(2);
  });

  test("adds reference and custom languages, spoken and signed, with several first languages", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/languages");

    const search = page.getByRole("combobox", { name: "Add a language" });
    await search.fill("chewa");
    await page.getByRole("option", { name: /Nyanja/ }).click();
    const nyanja = page.getByRole("form", { name: "Add Nyanja" });
    await nyanja.getByRole("group", { name: "How well do you speak and understand it?" }).getByRole("radio", { name: /Fluent/ }).check();
    await nyanja.getByRole("group", { name: "How well do you read and write it?" }).getByRole("radio", { name: /Intermediate/ }).check();
    await nyanja.getByRole("checkbox", { name: /first language/ }).check();
    await nyanja.getByRole("button", { name: "Save language" }).click();
    await expect(page.getByText("Nyanja added.")).toBeVisible();

    await page.getByRole("combobox", { name: "Add a language" }).fill("Zambian Sign Language");
    await page.getByRole("option", { name: "Add “Zambian Sign Language” as your own language" }).click();
    const zsl = page.getByRole("form", { name: "Add Zambian Sign Language" });
    await zsl.getByRole("radio", { name: /Signed/ }).check();
    await zsl.getByRole("group", { name: "How well do you sign and understand it?" }).getByRole("radio", { name: /Fluent/ }).check();
    await zsl.getByRole("group", { name: "How well do you read and write it?" }).getByRole("radio", { name: /None/ }).check();
    await zsl.getByRole("checkbox", { name: /first language/ }).check();
    await zsl.getByRole("button", { name: "Save language" }).click();
    await expect(page.getByText("Zambian Sign Language added.")).toBeVisible();

    const list = page.getByRole("list", { name: "Your languages" });
    await expect(list.getByText("First language")).toHaveCount(2);
    await expect(list.getByText("Fluent signing · Written: none")).toBeVisible();

    await page.getByRole("button", { name: "Move up: Zambian Sign Language" }).click();
    await expect(page.getByText("Order saved.")).toBeVisible();
    await page.reload();
    await expect(page.getByRole("list", { name: "Your languages" }).getByRole("listitem").first()).toContainText("Zambian Sign Language");
    await expectNoSeriousA11yIssues(page, "Languages (filled)");
    await page.screenshot({ path: path.join(EVIDENCE, "2-languages.png"), fullPage: true });
  });

  test("Summary lists skills and languages; completion is unchanged", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    expect(await completion(page)).toBe(completionBefore);

    await page.goto("/app/talent/profile");
    await expect(page.getByRole("region", { name: "Skills" })).toContainText("Chitenge garment printing");
    await expect(page.getByRole("region", { name: "Languages" })).toContainText("Zambian Sign Language");
    await page.screenshot({ path: path.join(EVIDENCE, "3-summary.png"), fullPage: true });
  });

  test("other accounts cannot read or change a user's skills", async ({ page, browser }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    const own = await (await page.request.get(`${API}/me/talent/skills`, { headers: SPA })).json();
    const id = own.data[0].id as string;

    const other = await browser.newContext();
    const adminPage = await other.newPage();
    const { admin } = loadState();
    await login(adminPage, admin.email, admin.password);
    await expect(adminPage).toHaveURL(/\/app\/admin$/);
    expect((await adminPage.request.get(`${API}/me/talent/skills`, { headers: SPA })).status()).toBe(403);
    await adminPage.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
    const xsrf = (await other.cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
    expect((await adminPage.request.delete(`${API}/me/talent/skills/${id}`, { headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) } })).status()).toBe(403);
    await other.close();

    const after = await (await page.request.get(`${API}/me/talent/skills`, { headers: SPA })).json();
    expect(after.data.map((r: { id: string }) => r.id)).toContain(id);
  });

  test("mobile: search and forms work without horizontal scrolling", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/skills");
    await page.getByRole("combobox", { name: "Add a skill" }).fill("data");
    await expect(page.getByRole("option").first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await expectNoSeriousA11yIssues(page, "Skills search (mobile)");
    await page.screenshot({ path: path.join(EVIDENCE, "4-mobile-skill-search.png"), fullPage: true });

    await page.goto("/app/talent/profile/languages");
    await page.getByRole("combobox", { name: "Add a language" }).fill("Lamba");
    await page.getByRole("option", { name: "Add “Lamba” as your own language" }).click();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await expectNoSeriousA11yIssues(page, "Language form (mobile)");
    await page.screenshot({ path: path.join(EVIDENCE, "5-mobile-language-form.png"), fullPage: true });
  });
});
