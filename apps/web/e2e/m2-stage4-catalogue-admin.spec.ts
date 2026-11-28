import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { artisan, E2E_DOMAIN, loadState, login, registerVerifiedUser } from "./support";

/**
 * M2 Checkpoint 4.2 acceptance (D-064, D-069, D-071): the IAZ Catalogue Editor,
 * catalogue administration and the anonymous review of custom terms. Every
 * catalogue row created here is named "E2E …" and removed by global teardown.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage4-2");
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

/** Calls the API with the page's session and a CSRF token. */
async function apiCall(page: Page, method: "PUT" | "GET", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

async function asSuperAdmin<T>(browser: Browser, work: (page: Page) => Promise<T>): Promise<T> {
  const context = await browser.newContext();
  const page = await context.newPage();
  const { admin } = loadState();
  await login(page, admin.email, admin.password);
  await expect(page).toHaveURL(/\/app\/admin$/);
  try {
    return await work(page);
  } finally {
    await context.close();
  }
}

test.describe.serial("M2 Checkpoint 4.2: catalogue administration", () => {
  let editor: { email: string; password: string };
  let term: string;
  const youthEmails: string[] = [];

  test.beforeAll(async ({ browser }) => {
    const { runId } = loadState();
    term = `E2E net mending ${runId}`;

    // A catalogue editor: an ordinary account given the role by the super administrator.
    const page = await (await browser.newContext()).newPage();
    editor = await registerVerifiedUser(page, "cateditor", ["client"]);
    await page.context().close();
    await asSuperAdmin(browser, async (admin) => {
      const list = await (await apiCall(admin, "GET", `${API}/admin/users?search=${encodeURIComponent(editor.email)}`)).json();
      const id = list.data[0].id as string;
      const res = await apiCall(admin, "PUT", `${API}/admin/users/${id}/roles`, { roles: ["iaz_catalogue_editor"] });
      expect(res.status()).toBe(200);
    });

    // Three people who typed the same skill in their own words (test accounts only).
    for (let i = 1; i <= 3; i++) youthEmails.push(`termuser${i}-${runId}@${E2E_DOMAIN}`);
    const code = youthEmails
      .map(
        (email, i) =>
          `$u = \\App\\Models\\User::factory()->withRoles('youth')->create(['email' => '${email}', 'first_name' => 'Term', 'last_name' => 'User${i + 1}']); ` +
          `$s = new \\App\\Modules\\Talent\\Models\\TalentSkill(['custom_name' => '${term}', 'proficiency' => 'advanced']); $s->forceFill(['user_id' => $u->id])->save();`,
      )
      .join(" ");
    artisan(["tinker", "--execute", code]);
  });

  test("the editor sees only catalogue tools and cannot open user administration", async ({ page }) => {
    await login(page, editor.email, editor.password);
    await expect(page).toHaveURL(/\/app\/admin$/);
    const tools = page.getByRole("region", { name: "Administration tools" });
    await expect(tools.getByRole("link")).toHaveCount(1);
    await expect(tools.getByRole("link", { name: /Skills catalogue/ })).toBeVisible();

    for (const path of ["/app/admin/users", "/app/admin/audit", "/app/admin/role-requests", "/app/talent/profile/skills"]) {
      await page.goto(path);
      await expect(page.getByRole("heading", { name: /You do not have access/ })).toBeVisible();
    }
    expect((await page.request.get(`${API}/admin/users`, { headers: SPA })).status()).toBe(403);
    expect((await page.request.get(`${API}/me/talent/skills`, { headers: SPA })).status()).toBe(403);
  });

  test("manages skills, aliases and categories", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, editor.email, editor.password);
    await expect(page).toHaveURL(/\/app\/admin$/);

    await page.goto("/app/admin/skills?search=excel");
    await expect(page.getByRole("list", { name: "Catalogue skills" }).getByRole("link", { name: "Microsoft Excel" })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Catalogue skills");
    await page.screenshot({ path: path.join(EVIDENCE, "1-catalogue-skills.png"), fullPage: true });

    await page.getByRole("link", { name: "Microsoft Excel" }).click();
    await expect(page.getByText("Identifier: microsoft-excel (never changes)")).toBeVisible();
    await page.getByLabel("New alias").fill(`E2E spreadsheet alias ${loadState().runId}`);
    await page.getByRole("button", { name: "Add alias" }).click();
    await expect(page.getByText("Alias added.")).toBeVisible();
    await page.getByLabel("New alias").fill("Python");
    await page.getByRole("button", { name: "Add alias" }).click();
    await expect(page.getByText(/already in the catalogue \(Python\)/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Edit skill");
    await page.getByRole("button", { name: `Remove alias E2E spreadsheet alias ${loadState().runId}` }).click();
    await expect(page.getByText(/removed\./)).toBeVisible();

    await page.goto("/app/admin/skills/categories");
    await expect(page.getByRole("list", { name: "Skill categories" }).getByRole("listitem")).toHaveCount(13);
    await expect(page.getByText("Transport, logistics and supply chain")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Skill categories");
  });

  test("reviews an anonymous custom term without seeing who uses it, and changes no profile", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, editor.email, editor.password);
    await expect(page).toHaveURL(/\/app\/admin$/);
    await page.goto("/app/admin/catalogue-terms");

    const item = page.getByRole("list", { name: "Custom terms" }).getByRole("listitem").filter({ hasText: term });
    await expect(item).toContainText("Used by 3 people");
    const body = await page.content();
    for (const email of youthEmails) expect(body).not.toContain(email);
    expect(body).not.toContain("Term User");
    await expectNoSeriousA11yIssues(page, "Custom terms");
    await page.screenshot({ path: path.join(EVIDENCE, "2-custom-terms.png"), fullPage: true });

    await item.getByRole("button", { name: /as a new skill/ }).click();
    const form = page.getByRole("form", { name: /as a new skill/ });
    await form.getByLabel("Standard name").fill(`E2E Fishing net mending ${loadState().runId}`);
    await form.getByLabel("Category").selectOption({ label: "Agriculture, natural resources and environment" });
    await form.getByRole("button", { name: "Add skill" }).click();
    await expect(page.getByText(/Skill added\. No one's profile was changed/)).toBeVisible();
    await page.goto("/app/admin/catalogue-terms?kind=skill&status=added");
    await expect(page.getByRole("list", { name: "Custom terms" })).toContainText(`Added as E2E Fishing net mending ${loadState().runId}`);
  });

  test("a person keeps their own wording until they choose the catalogue skill", async ({ page }) => {
    await login(page, youthEmails[0], "password");
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/app/talent/profile/skills");
    const card = page.getByRole("list", { name: "Your skills" }).getByRole("listitem").first();
    await expect(card.getByRole("heading", { name: term })).toBeVisible();
    await expect(card.getByText(/is now in the catalogue as E2E Fishing net mending/)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Skills with link offer");
    await page.screenshot({ path: path.join(EVIDENCE, "3-link-offer.png"), fullPage: true });

    await card.getByRole("button", { name: /(catalogue skill)/ }).click();
    await expect(page.getByText(/Now using the catalogue skill E2E Fishing net mending/)).toBeVisible();
    await expect(page.getByRole("list", { name: "Your skills" }).getByRole("listitem").first()).toContainText("Agriculture, natural resources and environment");
  });

  test("mobile: the custom terms page works without horizontal scrolling", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, editor.email, editor.password);
    await expect(page).toHaveURL(/\/app\/admin$/);
    await page.goto("/app/admin/catalogue-terms?kind=skill&status=added");
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await expectNoSeriousA11yIssues(page, "Custom terms (mobile)");
    await page.screenshot({ path: path.join(EVIDENCE, "4-mobile-terms.png"), fullPage: true });
  });
});
