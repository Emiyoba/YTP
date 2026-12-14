import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.2 acceptance in the browser (M7_1_DESIGN §9, D-146), on the isolated database. A person given the
 * Mentor role confirms they are 18 or over, fills in their mentor profile (about, expertise and topics,
 * weekly availability), publishes it, previews it (no email address or times shown) and pauses it; they
 * change their time zone in account settings. A person without the Mentor role cannot open the
 * workspace. Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-2-mentor-profile");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };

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
  return page.getByRole("main").evaluate((main) =>
    Array.from(main.querySelectorAll<HTMLElement>("button, select, textarea, input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=file])"))
      .filter((el) => el.offsetParent !== null)
      .map((el) => ({ el, h: el.getBoundingClientRect().height }))
      .filter(({ h }) => h > 0 && h < 44)
      .map(({ el, h }) => `${el.tagName.toLowerCase()} "${(el.getAttribute("aria-label") ?? el.textContent ?? el.id).trim().slice(0, 40)}" ${Math.round(h)}px`),
  );
}

async function signedIn(browser: Browser, user: Account): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\//);
  return page;
}

async function apiCall(page: Page, method: "GET" | "PUT", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

test.describe.serial("M7.2: mentor profiles", () => {
  let mentor: Account;
  let other: Account;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(180_000);
    const made: Record<string, Account> = {};
    for (const label of ["mentorone", "notmentor"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ mentorone: mentor, notmentor: other } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] })).status()).toBe(200);
    await su.context().close();
  });

  test("a mentor declares, fills in, publishes, previews and pauses a profile", async ({ browser }) => {
    test.setTimeout(180_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/profile");
    await expect(m.getByRole("heading", { name: "Mentor profile", level: 1 })).toBeVisible();
    await expect(m.getByText("You have not started your mentor profile yet.", { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentor workspace (new)");
    expect(await smallTargets(m)).toEqual([]);

    const declaration = m.getByRole("form", { name: "Adult declaration" });
    await declaration.getByRole("checkbox", { name: "I confirm that I am 18 or over." }).check();
    await declaration.getByRole("button", { name: "Confirm" }).click();
    await expect(m.getByText("Thank you. Your confirmation has been recorded.")).toBeVisible();

    const about = m.getByRole("form", { name: "About you as a mentor" });
    await about.getByRole("textbox", { name: "Headline", exact: true }).fill("Accountant helping graduates start in finance");
    await about.getByRole("textbox", { name: "Your experience", exact: true }).fill("Twelve years in audit and finance in Lusaka and Kitwe. I mentor graduates on first jobs, CVs and exams.");
    await about.getByRole("combobox", { name: "Years of experience" }).selectOption("over_10");
    await about.getByRole("spinbutton", { name: "Most mentees at once" }).fill("2");
    await about.getByRole("checkbox", { name: /Let signed-in YTP users find/ }).check();
    await about.getByRole("button", { name: "Save profile" }).click();
    await expect(m.getByText("Your profile has been saved.")).toBeVisible();
    await expect(m.getByText("Draft (not visible to anyone)")).toBeVisible();

    const expertise = m.getByRole("form", { name: "Expertise and topics" });
    await expertise.getByRole("checkbox", { name: "Career planning" }).check();
    await expertise.getByRole("group", { name: "Languages you mentor in" }).getByRole("checkbox").first().check();
    await expertise.getByRole("button", { name: "Save expertise" }).click();
    await expect(m.getByText("Your expertise has been saved.")).toBeVisible();

    const availability = m.getByRole("form", { name: "Weekly availability" });
    await expect(m.getByText(/in your time zone \(Africa\/Lusaka\)/)).toBeVisible();
    await availability.getByRole("button", { name: "Add a weekly time" }).click();
    await availability.getByRole("combobox", { name: "Day 1" }).selectOption("2");
    await availability.getByRole("button", { name: "Save availability" }).click();
    await expect(m.getByText("Your availability has been saved.")).toBeVisible();

    await expect(m.getByText("Your profile has everything it needs.")).toBeVisible();
    await expectNoSeriousA11yIssues(m, "mentor workspace (filled in)");
    expect(await smallTargets(m)).toEqual([]);
    await m.getByRole("button", { name: "Publish profile" }).click();
    await expect(m.getByText("Your profile is published.")).toBeVisible();
    await expect(m.getByText("Published", { exact: true })).toBeVisible();

    await m.getByRole("button", { name: "Show preview" }).click();
    const preview = m.getByRole("article", { name: "Profile preview" });
    await expect(preview.getByText("Accountant helping graduates start in finance")).toBeVisible();
    await expect(preview.getByText("Career planning")).toBeVisible();
    await expect(preview.getByText("Tuesday")).toBeVisible();
    await expect(preview).not.toContainText(mentor.email);
    await expect(preview).not.toContainText("17:00");
    await m.screenshot({ path: path.join(EVIDENCE, "1-published-390.png"), fullPage: true });

    await m.getByRole("button", { name: "Pause profile" }).click();
    await expect(m.getByText("Your profile is paused.")).toBeVisible();
    await m.reload();
    await expect(m.getByText("Paused (not visible)")).toBeVisible();
    await expect(m.getByRole("form", { name: "Adult declaration" })).toHaveCount(0);
  });

  test("a person changes their time zone in account settings", async ({ browser }) => {
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/account");
    const form = m.getByRole("form", { name: "Time zone setting" });
    await expect(form.getByRole("combobox", { name: "Your time zone" })).toHaveValue("Africa/Lusaka");
    await form.getByRole("combobox", { name: "Your time zone" }).selectOption("Africa/Harare");
    await form.getByRole("button", { name: "Save time zone" }).click();
    await expect(m.getByText("Your time zone has been saved.")).toBeVisible();
    await expectNoSeriousA11yIssues(m, "account settings");
    await m.goto("/app/mentor/profile");
    await expect(m.getByText(/in your time zone \(Africa\/Harare\)/)).toBeVisible();
  });

  test("a person without the Mentor role cannot open the workspace or the API", async ({ browser }) => {
    const o = await signedIn(browser, other);
    await o.goto("/app/mentor");
    await expect(o.getByRole("alert").filter({ hasText: "You do not have access" })).toBeVisible();
    const res = await o.request.get(`${API}/mentorship/mentor-profile`, { headers: SPA });
    expect(res.status()).toBe(403);
  });
});
