import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import { expect, test, type Page } from "@playwright/test";

import { login, openNavGroups, registerVerifiedUser } from "./support";

/**
 * M2 Stage 1 acceptance criteria (M2_PLAN §8): Youth workspace sidebar,
 * mobile drawer, Overview (real counts since U4), Coming soon routes and settings inside the
 * layout, with M1 access rules unchanged.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage1");
mkdirSync(EVIDENCE, { recursive: true });

const sections = [
  { label: "Overview", href: "/app/talent", heading: "Talent workspace" },
  { label: "My Talent Profile", href: "/app/talent/profile", heading: "My Talent Profile" },
  { label: "My CVs", href: "/app/talent/cvs", heading: "My CVs" },
  { label: "Jobs & Internships", href: "/app/talent/jobs", heading: "Jobs & Internships" },
  { label: "Skills Marketplace", href: "/app/talent/marketplace", heading: "Skills Marketplace" },
  // U6a (D-220): the Mentorship group; its first page is "Mentorship home".
  { label: "Mentorship home", href: "/app/talent/mentorship", heading: "Mentorship" },
  { label: "Find a mentor", href: "/app/talent/mentorship/find", heading: "Find a mentor" },
  { label: "Organisations and programmes", href: "/app/talent/mentorship/organisations", heading: "Organisations and programmes" },
  { label: "My requests", href: "/app/talent/mentorship/requests", heading: "My requests" },
  { label: "My mentorships", href: "/app/talent/mentorship/mentorships", heading: "My mentorships" },
  { label: "Privacy and blocking", href: "/app/talent/mentorship/privacy", heading: "Privacy and blocking" },
  // M8.5 (D-238 B1): the Learning Centre is its own area for every account, so this link leaves the workspace.
  { label: "Learning Centre", href: "/app/learning", heading: "Learning Centre", leaves: true },
  // M4.6 (D-122): shown only while the payment features are on, as they are in the isolated browser-test run.
  { label: "Credits and payments", href: "/app/talent/wallet", heading: "Credits and payments" },
  { label: "Account Settings", href: "/app/talent/settings", heading: "Account settings" },
];

const sidebar = (page: Page) => page.getByRole("complementary").getByRole("navigation", { name: "Talent workspace" });

test.describe.serial("M2 Stage 1: Talent workspace layout", () => {
  let youth: { email: string; password: string };
  let client: { email: string; password: string };

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "layoutyouth", ["youth"]);
    await page.context().clearCookies();
    client = await registerVerifiedUser(page, "layoutclient", ["client"]);
    await page.context().close();
  });

  test("desktop: persistent sidebar with every section in its group, the current one marked", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);

    const nav = sidebar(page);
    await expect(nav).toBeVisible();
    // Each group is a drop-down; on Overview (no group) they all start closed. Overview, Learning Centre and
    // Account Settings stand alone (with Credits and payments, on in this run), so only those four are listed.
    const groups = ["Profile and jobs", "Mentorship"];
    for (const group of groups) await expect(nav.getByRole("button", { name: group })).toHaveAttribute("aria-expanded", "false");
    await expect(nav.getByRole("link")).toHaveCount(4);
    await page.screenshot({ path: path.join(EVIDENCE, "1-desktop-overview-groups-closed.png"), fullPage: true });
    await openNavGroups(nav);
    for (const group of groups) await expect(nav.getByRole("button", { name: group })).toHaveAttribute("aria-expanded", "true");
    await expect(nav.getByRole("link")).toHaveCount(sections.length); // 14 since U6a
    for (const s of sections) await expect(nav.getByRole("link", { name: new RegExp(s.label) })).toBeVisible();
    await expect(nav.getByRole("link", { name: /Overview/ })).toHaveAttribute("aria-current", "page");
    await expect(nav.getByText("Coming soon")).toHaveCount(1); // only Skills Marketplace (Learning Centre opened in M8.5)

    // Header and branding.
    await expect(page.getByRole("banner").getByRole("link", { name: /Youth Talent Portal/ })).toBeVisible();
    await expect(page.getByRole("banner").getByRole("button", { name: /^Account, / })).toBeVisible(); // holds Log out since U2
    await expect(page.getByRole("button", { name: "Menu" })).toBeHidden();
    await page.screenshot({ path: path.join(EVIDENCE, "1-desktop-overview.png"), fullPage: true });
  });

  test("Overview: real activity counts for a new person, nothing invented (U4)", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page.getByText(/Welcome, Layoutyouth\./)).toBeVisible();
    const main = page.getByRole("main");
    await expect(main.getByRole("region", { name: "Notifications" })).toContainText("No notifications yet");
    await expect(main.getByRole("region", { name: "Profile completion" })).toContainText("not a rating of you");
    // U4 (D-211, D-217): the person's own counts, each a link to where it can be acted on. A new person has none.
    const activity = main.getByRole("region", { name: "Your activity" });
    for (const [name, value, href] of [
      [/^Open applications/, "0", "/app/talent/jobs"],
      [/^Saved opportunities/, "0", "/app/talent/jobs"],
      [/^Next mentorship session/, "None soon", "/app/talent/mentorship"],
      [/^Unread notifications/, "0", "/app/talent/notifications"],
    ] as const) {
      const tile = activity.getByRole("link", { name });
      await expect(tile).toContainText(value);
      await expect(tile).toHaveAttribute("href", href);
    }
    // No Talent Profile yet: recommendations say how to get them.
    await expect(main.getByRole("region", { name: "Recommended for you" })).toContainText("Create your Talent Profile to get recommendations");
    // The Learning Centre opened in M8.5: a link, no figures and no "Coming soon".
    const learning = main.getByRole("region", { name: "Learning Centre" });
    await expect(learning.getByRole("link", { name: "Browse courses" })).toHaveAttribute("href", "/app/learning");
    await expect(learning).not.toContainText("Coming soon");
    expect(await learning.innerText()).not.toMatch(/\d/);
    await expect(main.getByText("Latest jobs and internships")).toHaveCount(0);
  });

  test("each section opens its own page inside the same layout", async ({ page }) => {
    test.setTimeout(120_000); // 15 sections, and since M8.5 a visit out to the Learning Centre and back
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);

    for (const s of sections) {
      await openNavGroups(sidebar(page));
      await sidebar(page).getByRole("link", { name: new RegExp(s.label) }).click();
      await expect(page).toHaveURL(new RegExp(`${s.href.replace(/\//g, "\\/")}$`));
      await expect(page.getByRole("heading", { level: 1, name: s.heading })).toBeVisible();
      if ("leaves" in s) {
        await page.goto("/app/talent");
        continue;
      }
      await expect(sidebar(page).getByRole("link", { name: new RegExp(s.label) })).toHaveAttribute("aria-current", "page");
    }
    await page.goto("/app/talent/marketplace"); // Jobs & Internships opened in M3.4
    await expect(page.getByRole("status").filter({ hasText: "This section is not open yet." })).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "2-desktop-coming-soon-marketplace.png"), fullPage: true });
  });

  test("Account Settings works inside the layout and /app/account still works", async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/); // session established

    await page.goto("/app/talent/settings");
    await expect(sidebar(page)).toBeVisible();
    await expect(page.getByRole("form", { name: "Your name" })).toBeVisible();
    await expect(page.getByRole("form", { name: "Password" })).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "3-desktop-settings.png"), fullPage: true });

    await page.goto("/app/account");
    await expect(page.getByRole("heading", { level: 1, name: "Account settings" })).toBeVisible();
    await expect(page.getByRole("form", { name: "Your name" })).toBeVisible();
    await expect(page.getByRole("navigation", { name: "Talent workspace" })).toHaveCount(0);
  });

  test("mobile: drawer opens, traps focus, closes with Escape and on navigation", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await expect(page.getByRole("complementary")).toBeHidden();

    const menu = page.getByRole("button", { name: "Menu" });
    await menu.click();
    const drawer = page.getByRole("dialog");
    await expect(drawer).toBeVisible();
    await expect(drawer.getByRole("link")).toHaveCount(4); // Overview, Learning Centre, Credits and payments, Account Settings; the groups are closed drop-downs
    await openNavGroups(drawer);
    await expect(drawer.getByRole("link")).toHaveCount(sections.length); // the same links as the sidebar (U6a)
    await page.screenshot({ path: path.join(EVIDENCE, "4-mobile-drawer-open.png") });

    // Focus moves into the drawer when it opens and cannot reach the page behind it.
    const focusInDrawer = () => drawer.evaluate((el) => el.contains(document.activeElement));
    await expect.poll(focusInDrawer).toBe(true);
    for (let i = 0; i < 12; i++) {
      await page.keyboard.press("Tab");
      // Never on the page behind the drawer (Base UI's focus guards at the edges send focus straight back in).
      const leaked = await page.evaluate(() => !!document.activeElement?.closest("main, header, aside"));
      expect(leaked).toBe(false);
    }

    await page.keyboard.press("Escape");
    await expect(drawer).toBeHidden();

    await menu.click();
    await page.getByRole("dialog").getByRole("button", { name: "Profile and jobs" }).click();
    await page.getByRole("dialog").getByRole("link", { name: /My CVs/ }).click();
    await expect(page).toHaveURL(/\/app\/talent\/cvs$/);
    await expect(page.getByRole("dialog")).toBeHidden();
    await expect(page.getByRole("heading", { level: 1, name: "My CVs" })).toBeVisible();

    const width = await page.evaluate(() => document.documentElement.scrollWidth);
    expect(width).toBeLessThanOrEqual(390); // no horizontal overflow
    await page.screenshot({ path: path.join(EVIDENCE, "5-mobile-cvs.png"), fullPage: true });
  });

  test("users without the Talent workspace get Access denied on every Talent route", async ({ page }) => {
    await login(page, client.email, client.password);
    await expect(page).toHaveURL(/\/app\/client$/);

    for (const s of sections) {
      if ("leaves" in s) {
        // M8.5 (B1, X1): the Learning Centre is for every account, so a client opens it.
        await page.goto(s.href);
        await expect(page.getByRole("heading", { level: 1, name: s.heading })).toBeVisible();
        continue;
      }
      await page.goto(s.href);
      await expect(page.getByRole("alert").filter({ hasText: "You do not have access" })).toBeVisible();
      await expect(page.getByRole("navigation", { name: "Talent workspace" })).toHaveCount(0);
    }
    await page.screenshot({ path: path.join(EVIDENCE, "6-client-access-denied.png") });

    // Every workspace has its own sidebar since U2 (D-211); the client never sees the Talent one.
    await page.goto("/app/client");
    await expect(page.getByRole("heading", { name: "Client workspace" })).toBeVisible();
    await expect(page.getByRole("complementary").getByRole("navigation", { name: "Client workspace" })).toBeVisible();
    await expect(page.getByRole("navigation", { name: "Talent workspace" })).toHaveCount(0);
  });

  test("guests are sent to log in from any Talent route", async ({ page }) => {
    await page.goto("/app/talent/marketplace");
    await expect(page).toHaveURL(/\/login\?next=%2Fapp%2Ftalent%2Fmarketplace$/);
  });
});
