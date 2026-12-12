import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.8a acceptance in the browser (M7_8_PLAN §4.1 to §4.5, D-189), on the isolated database. A mentor
 * accepts a mentee's request; the mentee's bell on the mentorship pages counts the notice, the mentorship
 * list shows it and leads into YTP, and the mentee turns off email for one group, which is kept. The
 * mentor's Mentor workspace bell also opens the mentorship list. Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-8a-notices");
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

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

test.describe.serial("M7.8a: mentorship notices and email choices", () => {
  let mentee: Account;
  let mentor: Account;
  const stamp = Date.now().toString(36);

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["m78mentee", "m78mentor"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m78mentee: mentee, m78mentor: mentor } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] })).status()).toBe(200);
    await su.context().close();

    // A published mentor and a request (covered by the M7.2 and M7.4 specs); accepting it sends the notice.
    const m = await signedIn(browser, mentor);
    expect((await apiCall(m, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const topics = (await (await apiCall(m, "GET", `${API}/mentorship/topics`)).json()).data;
    const languages = (await (await apiCall(m, "GET", `${API}/reference/languages`)).json()).data;
    expect(
      (
        await apiCall(m, "PUT", `${API}/mentorship/mentor-profile`, {
          headline: `Engineer mentoring graduates ${stamp}`,
          bio: "Ten years in civil engineering in Kitwe. I mentor graduates looking for their first job.",
          topics: [topics[0].id],
          languages: [languages[0].id],
          discoverable: true,
        })
      ).status(),
    ).toBe(200);
    expect((await apiCall(m, "POST", `${API}/mentorship/mentor-profile/publish`)).status()).toBe(200);
    const profileId = (await (await apiCall(m, "GET", `${API}/mentorship/mentor-profile`)).json()).data?.profile?.id;

    const y = await signedIn(browser, mentee);
    expect((await apiCall(y, "POST", `${API}/mentorship/adult-declaration`, { confirm: true })).status()).toBe(200);
    const sent = await apiCall(y, "POST", `${API}/mentorship/requests`, {
      mentor_profile_id: profileId,
      objectives: "I want help preparing for my first engineering job.",
      frequency: "fortnightly",
      duration_months: 3,
      topics: [topics[0].id],
    });
    expect(sent.status(), await sent.text()).toBe(201);
    expect((await apiCall(m, "POST", `${API}/mentorship/requests/${(await sent.json()).data.id}/accept`)).status()).toBe(201);
    await y.context().close();
    await m.context().close();
  });

  test("the mentee sees the notice in the mentorship list and turns off one email group", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto("/app/mentorship");
    const bell = y.getByRole("link", { name: "Notifications, 1 unread" });
    await expect(bell).toHaveAttribute("href", "/app/mentorship/notifications");
    await bell.click();
    await expect(y).toHaveURL(/\/app\/mentorship\/notifications$/);

    const list = y.getByRole("list", { name: "Notifications" });
    await expect(list.getByRole("link", { name: "Your mentorship request was accepted" })).toBeVisible();
    await expect(list.getByText(/has accepted your mentorship request/)).toBeVisible();

    const emails = y.getByRole("region", { name: "Emails about mentorship" });
    await expect(emails.getByText(/Session reminders, and notices that a mentorship/)).toBeVisible();
    const work = emails.getByRole("checkbox", { name: "Agreements, milestones and action items" });
    await expect(work).toBeChecked();
    await expectNoSeriousA11yIssues(y, "mentorship notifications");
    expect(await smallTargets(y)).toEqual([]);
    await work.uncheck();
    await emails.getByRole("button", { name: "Save email choices" }).click();
    await expect(emails.getByText("Your email choices are saved.")).toBeVisible();
    await y.screenshot({ path: path.join(EVIDENCE, "1-mentee-notifications.png"), fullPage: true });

    await y.reload();
    await expect(y.getByRole("region", { name: "Emails about mentorship" }).getByRole("checkbox", { name: "Agreements, milestones and action items" })).not.toBeChecked();
    await expect(y.getByRole("region", { name: "Emails about mentorship" }).getByRole("checkbox", { name: "Requests, offers and affiliations" })).toBeChecked();

    // Following the notice leads into YTP and marks it read.
    await y.getByRole("list", { name: "Notifications" }).getByRole("link", { name: "Your mentorship request was accepted" }).click();
    await expect(y).toHaveURL(/\/app\/mentorship$/);
    await expect(y.getByRole("link", { name: "Notifications, none unread" })).toBeVisible();
    await y.context().close();
  });

  test("the mentor's bell in the Mentor workspace opens the mentorship list", async ({ browser }) => {
    test.setTimeout(120_000);
    const m = await signedIn(browser, mentor);
    await m.goto("/app/mentor");
    await expect(m.getByRole("link", { name: /^Notifications, / })).toHaveAttribute("href", "/app/mentorship/notifications");
    await m.goto("/app/mentorship/notifications");
    await expect(m.getByRole("heading", { name: "Notifications", level: 1 })).toBeVisible();
    await expect(m.getByRole("region", { name: "Emails about mentorship" })).toBeVisible();
    await m.screenshot({ path: path.join(EVIDENCE, "2-mentor-notifications.png"), fullPage: true });
    await m.context().close();
  });
});
