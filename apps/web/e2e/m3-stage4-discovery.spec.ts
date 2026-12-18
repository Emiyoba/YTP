import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, openNavGroups, registerVerifiedUser } from "./support";

/**
 * M3.4 acceptance in the browser (M3_PLAN §M3.4, D-106): a visitor who is not signed in finds a
 * published internship by searching and filtering, opens it and the verified organisation's public
 * page; a young person saves it, sees it in Jobs & Internships, and removes it. The organisation is
 * verified and the posting published through the API (documents checked by the real ClamAV).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage4");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);
const lusakaDate = (days: number) =>
  new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka" }).format(new Date(Date.now() + days * 86_400_000));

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

async function xsrf(page: Page): Promise<Record<string, string>> {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST", url: string, data?: unknown) {
  return page.request.fetch(url, { method, headers: await xsrf(page), data });
}

test.describe.serial("M3 Stage 4: discovery", () => {
  let youth: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Chipata Agrovet ${stamp}`;
  const title = `Veterinary assistant intern ${stamp}`;
  const word = `zambezi${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["discowner", ["client"]], ["discreviewer", ["client"]], ["discyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    const { discowner: owner, discreviewer: reviewer } = made;
    youth = made.discyouth;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    // Organisation verified through the API, then a complete internship published.
    const o = await signedIn(browser, owner, /\/app\//);
    const created = await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email, town: "Chipata" });
    orgId = (await created.json()).data.id;
    for (const kind of ["pacra_certificate", "zra_tpin"]) {
      const res = await o.request.fetch(`${API}/employer/organisations/${orgId}/verification/evidence`, {
        method: "POST", headers: await xsrf(o), multipart: { kind, file: { name: `${kind}.pdf`, mimeType: "application/pdf", buffer: pdf(kind) } },
      });
      expect(res.status()).toBe(201);
    }
    await expect(async () => {
      const data = (await (await apiCall(o, "GET", `${API}/employer/organisations/${orgId}/verification`)).json()).data;
      expect(data.evidence.map((e: { status: string }) => e.status)).toEqual(["clean", "clean"]);
    }).toPass({ timeout: 150_000, intervals: [3_000] });
    const submitted = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "Discowner Test", representative_position: "Director", declaration: true,
    });
    const requestId = (await submitted.json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const provinces = (await (await apiCall(o, "GET", `${API}/opportunities`)).json()).filters.provinces as { id: string; name: string }[];
    const posting = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "internship", title, description: `Assist the vet on farm visits along the ${word} valley.`,
      responsibilities: "Prepare medicines. Record treatments.", requirements: "Studying animal health.",
      experience_level: "entry", work_arrangement: "on_site", employment_type: "full_time", openings: 1,
      province_id: provinces.find((p) => p.name === "Eastern")?.id, town: "Chipata",
      closing_date: lusakaDate(20), duration_weeks: 10, is_paid: false, supervisor_role: "Veterinarian",
      learning_objectives: "Learn basic animal care.", counts_as_attachment: true, skills: [{ custom_name: "Animal handling" }],
    });
    expect(posting.status()).toBe(201);
    const postingId = (await posting.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();
  });

  test("a visitor finds the internship by searching and filtering, without signing in", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext()).newPage();
    await page.goto(`/opportunities?q=${word}`);
    await expect(page.getByRole("heading", { name: "1 opportunity" })).toBeVisible();
    await expect(page.getByRole("link", { name: new RegExp(title) })).toContainText("Unpaid");
    // D-109: when it was posted, the time left and the label for a new posting.
    await expect(page.getByRole("link", { name: new RegExp(title) })).toContainText("Posted today");
    await expect(page.getByRole("link", { name: new RegExp(title) })).toContainText(/Closes in \d+ days/);
    await expect(page.getByRole("link", { name: new RegExp(title) })).toContainText("New");
    await expectNoSeriousA11yIssues(page, "Opportunities (search)");

    await page.goto("/opportunities");
    await page.getByLabel("Search", { exact: true }).fill(word);
    await page.getByLabel("Type").selectOption("internship");
    await page.getByLabel("Paid or unpaid").selectOption("unpaid");
    await page.getByRole("button", { name: "Search" }).click();
    await expect(page).toHaveURL(/type=internship/);
    await expect(page.getByRole("link", { name: new RegExp(title) })).toBeVisible();
    await page.getByLabel("Type").selectOption("job");
    await page.getByRole("button", { name: "Search" }).click();
    await expect(page.getByText("No opportunities found")).toBeVisible();
    await expect(page.getByRole("link", { name: "clear all filters" })).toBeVisible();

    await page.goto(`/opportunities?q=${word}`);
    await page.getByRole("link", { name: new RegExp(title) }).click();
    await expect(page.getByRole("heading", { level: 1, name: title })).toBeVisible();
    await expect(page.getByRole("complementary", { name: "Summary" }).getByRole("definition").filter({ hasText: /^Unpaid$/ })).toBeVisible();
    await expect(page.getByRole("complementary", { name: "Summary" }).getByText(/Closes in \d+ days/)).toBeVisible();
    await expect(page.getByRole("button", { name: /Copy link/ })).toBeVisible();
    await expect(page.getByText(/Verified organisation since/)).toBeVisible();
    await expect(page.getByRole("link", { name: "Log in" }).last()).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Opportunity (visitor)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the opportunity page").toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "opportunity-390.png"), fullPage: true });

    await page.getByRole("link", { name: orgName }).click();
    await expect(page.getByRole("heading", { level: 1, name: orgName })).toBeVisible();
    await expect(page.getByRole("list", { name: `Open opportunities at ${orgName}` }).getByText(title)).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Organisation (public)");
    await page.context().close();
  });

  test("a young person saves the opportunity and finds it in Jobs & Internships", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    const nav = page.getByRole("complementary").getByRole("navigation", { name: "Talent workspace" });
    await openNavGroups(nav);
    await nav.getByRole("link", { name: "Jobs & Internships" }).click();
    await expect(page.getByText("Nothing saved yet")).toBeVisible();
    await page.getByRole("searchbox", { name: "Search opportunities" }).fill(word);
    await page.getByRole("button", { name: "Search" }).click();
    await page.getByRole("link", { name: new RegExp(title) }).click();
    // Wait for the opportunity page: the results page also has "Save this search" (M3.9.1).
    await expect(page).toHaveURL(/\/opportunities\/[0-9a-f-]{36}$/);
    await page.getByRole("button", { name: /^Save(?! this search)/ }).click();
    await expect(page.getByText("Saved to your list. Only you can see it.")).toBeVisible();

    await page.goto("/app/talent/jobs");
    const saved = page.getByRole("list", { name: "Saved opportunities" });
    await expect(saved.getByRole("heading", { name: title })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Jobs & Internships (saved)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on Jobs & Internships").toEqual([]);
    await saved.getByRole("button", { name: /Saved/ }).click();
    await expect(saved.getByRole("button", { name: /^Save / })).toHaveAttribute("aria-pressed", "false");
    await page.reload();
    await expect(page.getByText("Nothing saved yet")).toBeVisible();
    await page.context().close();
  });
});
