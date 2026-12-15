import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.1 acceptance in the browser (M3_PLAN §M3.1, D-102): an employer creates an organisation and edits
 * it, uploads a logo that appears only after the real ClamAV check, invites a colleague who accepts
 * from the Employer workspace, changes roles and leaves; a young person sees an invitation but needs
 * the Employer role to accept; outsiders cannot open the organisation; the owner deletes it.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage1");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const CHECK_TIMEOUT = 150_000;
const MOBILE = { width: 390, height: 844 };
// A real 1×1 PNG.
const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==", "base64");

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
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(landing);
  return page;
}

async function apiCall(page: Page, method: "GET" | "PUT", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

test.describe.serial("M3 Stage 1: organisations", () => {
  let owner: Account;
  let colleague: Account;
  let youth: Account;
  let outsider: Account;
  let orgPath = "";
  const orgName = `Copperbelt Solar ${Date.now().toString(36)}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["orgowner", ["client"]], ["orgcolleague", ["client"]], ["orgyouth", ["youth"]], ["orgoutsider", ["client"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ orgowner: owner, orgcolleague: colleague, orgyouth: youth, orgoutsider: outsider } = made);

    // The Employer role is granted by an administrator (D-030); here through the API for speed.
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const account of [owner, colleague, outsider]) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "employer"] })).status()).toBe(200);
    }
    await su.context().close();
  });

  test("an employer creates an organisation, edits it and adds a checked logo", async ({ browser }) => {
    test.setTimeout(240_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto("/app/employer");
    await expect(page.getByText("No organisation yet")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Employer workspace (empty)");

    await page.getByRole("link", { name: "Create an organisation" }).click();
    await expect(page.getByLabel("Contact email")).toHaveValue(owner.email);
    await page.getByRole("button", { name: "Create organisation" }).click();
    await expect(page.getByText("The name field is required.")).toBeVisible();
    await page.getByLabel("Organisation name").fill(orgName);
    await page.getByLabel("Type of organisation").selectOption("company");
    await page.getByLabel("Province (optional)").selectOption({ label: "Copperbelt" });
    await page.getByLabel("Website (optional)").fill("http://not-secure.example");
    await page.getByRole("button", { name: "Create organisation" }).click();
    await expect(page.getByText("Enter a website address starting with https://")).toBeVisible();
    await page.getByLabel("Website (optional)").fill("https://solar.example");
    await page.getByRole("button", { name: "Create organisation" }).click();
    await expect(page.getByRole("heading", { name: orgName })).toBeVisible();
    await expect(page).toHaveURL(/\/profile$/); // U7a: a new organisation opens on its profile
    orgPath = new URL(page.url()).pathname.replace(/\/profile$/, "");

    await page.getByLabel("Town or city (optional)").fill("Kitwe");
    await page.getByRole("button", { name: "Save details" }).click();
    await expect(page.getByText("Organisation details saved.")).toBeVisible();

    await page.waitForLoadState("networkidle");
    await page.getByLabel("Choose a logo image").setInputFiles({ name: "logo.png", mimeType: "image/png", buffer: PNG });
    await expect(page.getByText("Logo uploaded. It is being checked for security.")).toBeVisible();
    // No reload: the page refreshes itself while the logo is being checked.
    await expect(page.getByRole("img", { name: `${orgName} logo` })).toBeVisible({ timeout: CHECK_TIMEOUT });
    // The image really loads: its address must be one the browser can reach (not an internal host).
    await expect(async () => {
      const loaded = await page.getByRole("img", { name: `${orgName} logo` }).evaluate((img: HTMLImageElement) => img.complete && img.naturalWidth > 0);
      expect(loaded).toBe(true);
    }).toPass({ timeout: CHECK_TIMEOUT, intervals: [3_000] });
    await expectNoSeriousA11yIssues(page, "Organisation profile (owner)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the organisation profile").toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "organisation-390.png"), fullPage: true });
    await page.context().close();
  });

  test("a colleague accepts an invitation, roles change and a member leaves", async ({ browser }) => {
    test.setTimeout(150_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`${orgPath}/members`);
    await page.getByLabel("Email address").fill(colleague.email);
    await page.getByRole("button", { name: "Send invitation" }).click();
    await expect(page.getByText(`Invitation sent to ${colleague.email}.`)).toBeVisible();
    await expect(page.getByRole("list", { name: "Open invitations" }).getByText(colleague.email)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Members (owner)");

    const other = await signedIn(browser, colleague, /\/app\//);
    await other.goto("/app/employer");
    await other.getByRole("button", { name: `Accept invitation to ${orgName}` }).click();
    await expect(other.getByText(`You joined ${orgName}.`)).toBeVisible();
    await other.goto(`${orgPath}/profile`);
    await expect(other.getByText("Only owners can change these details.")).toBeVisible();
    await expect(other.getByRole("form", { name: "Organisation details" })).toHaveCount(0);

    await page.reload();
    await page.getByLabel(/Role of Orgcolleague/).selectOption("owner");
    await expect(page.getByText(/is now an owner/)).toBeVisible();
    await page.getByRole("button", { name: "Leave the organisation" }).click();
    await expect(page).toHaveURL(/\/app\/employer$/);
    await expect(page.getByText("No organisation yet")).toBeVisible();

    // Back in for the later tests: the new owner invites the first owner again.
    await other.goto(`${orgPath}/members`);
    await other.getByLabel("Email address").fill(owner.email);
    await other.getByRole("radio", { name: /Owner/ }).check();
    await other.getByRole("button", { name: "Send invitation" }).click();
    await expect(other.getByText(`Invitation sent to ${owner.email}.`)).toBeVisible();
    await page.reload();
    await page.getByRole("button", { name: `Accept invitation to ${orgName}` }).click();
    await expect(page.getByText(`You joined ${orgName}.`)).toBeVisible();
    await other.context().close();
    await page.context().close();
  });

  test("a young person needs the Employer role to accept, and outsiders cannot open the organisation", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`${orgPath}/members`);
    await page.getByLabel("Email address").fill(youth.email);
    await page.getByRole("button", { name: "Send invitation" }).click();
    await expect(page.getByText(`Invitation sent to ${youth.email}.`)).toBeVisible();
    await page.context().close();

    const young = await signedIn(browser, youth, /\/app\/talent$/);
    await young.goto("/app/talent/settings");
    await expect(young.getByText("You need the Employer role to join an organisation.")).toBeVisible();
    await expect(young.getByRole("button", { name: `Accept invitation to ${orgName}` })).toBeDisabled();
    await expectNoSeriousA11yIssues(young, "Account settings (invitation)");
    await young.getByRole("button", { name: `Decline invitation to ${orgName}` }).click();
    await expect(young.getByText("Invitation declined.")).toBeVisible();
    await young.context().close();

    const stranger = await signedIn(browser, outsider, /\/app\//);
    await stranger.goto(orgPath);
    await expect(stranger.getByRole("heading", { name: "Page not found" })).toBeVisible();
    await stranger.context().close();
  });

  test("an owner deletes the organisation after typing its name", async ({ browser }) => {
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`${orgPath}/profile`);
    await page.getByRole("button", { name: "Delete organisation…" }).click();
    await page.getByLabel(`Type “${orgName}” to confirm`).fill(orgName);
    await page.getByRole("button", { name: "Delete permanently" }).click();
    await expect(page).toHaveURL(/\/app\/employer$/);
    await expect(page.getByText("No organisation yet")).toBeVisible();
    await page.context().close();
  });
});
