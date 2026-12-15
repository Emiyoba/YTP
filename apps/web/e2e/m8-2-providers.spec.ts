import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, openOrganisationSection, registerVerifiedUser } from "./support";

/**
 * M8.2 acceptance in the browser (M8_1_DESIGN §11.3, D-214), group G8: a Training Partner creates their
 * provider record; an organisation owner takes the Learning manager permission and asks YTP; staff approve it;
 * staff add a course category. Axe at 1,280 and 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-2");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);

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

async function checkPhone(page: Page, name: string) {
  await page.setViewportSize(MOBILE);
  expect(await smallTargets(page), `Touch targets on ${name}`).toEqual([]);
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth), `No sideways scrolling on ${name}`).toBe(true);
  await expectNoSeriousA11yIssues(page, `${name} (phone)`);
  await page.screenshot({ path: path.join(EVIDENCE, `390-${name.toLowerCase().replace(/\W+/g, "-")}.png`), fullPage: true });
  await page.setViewportSize({ width: 1280, height: 800 });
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

test.describe.serial("M8.2: learning providers, keys and categories", () => {
  let trainer: Account;
  let owner: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Mansa Skills Centre ${stamp}`;
  const providerName = `Mansa Skills Academy ${stamp}`;
  const trainerName = `Natasha Banda Training ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m82trainer", "m82owner", "m82reviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    trainer = made.m82trainer;
    owner = made.m82owner;
    const reviewer = made.m82reviewer;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[trainer, ["client", "training_partner"]], [owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    // A verified organisation (documents checked by the real ClamAV).
    const o = await signedIn(browser, owner, /\/app\//);
    const created = await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email, town: "Mansa" });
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
      representative_name: "M82 Owner", representative_position: "Director", declaration: true,
    });
    const requestId = (await submitted.json()).data.request.id;
    await o.context().close();
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();
  });

  test("a Training Partner creates their provider record, approved at once", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, trainer, /\/app\//);
    await page.goto("/app/partner");
    await expect(page.getByRole("heading", { name: "Your provider record" })).toBeVisible();
    const form = page.getByRole("form", { name: "Create your provider record" });
    await form.getByRole("textbox", { name: "Name shown to learners" }).fill(trainerName);
    await form.getByRole("textbox", { name: "About (optional)" }).fill("Bookkeeping and spreadsheet skills for school leavers.");
    await expectNoSeriousA11yIssues(page, "Partner workspace (new record)");
    await form.getByRole("button", { name: "Create my provider record" }).click();
    await expect(page.getByText("Your provider record is active.")).toBeVisible();
    await expect(page.getByText("Approved", { exact: true })).toBeVisible();
    await expect(page.getByRole("form", { name: "Change your provider record" })).toBeVisible();
    await page.reload();
    await expect(page.getByRole("form", { name: "Change your provider record" }).getByRole("textbox", { name: "Name shown to learners" })).toHaveValue(trainerName);
    await expectNoSeriousA11yIssues(page, "Partner workspace (approved)");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-partner.png"), fullPage: true });
    await checkPhone(page, "Partner workspace");
    await page.context().close();
  });

  test("an owner takes the Learning manager permission and asks YTP", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}`);
    await openOrganisationSection(page, "Learning");
    await expect(page).toHaveURL(new RegExp(`/organisations/${orgId}/learning$`));
    await expect(page.getByRole("heading", { level: 1, name: `Learning: ${orgName}` })).toBeVisible();

    // Owners may ask even before taking a key; giving it to yourself is still allowed for owners.
    const keys = page.getByRole("form", { name: /^Learning permissions of M82owner/ });
    await keys.getByRole("checkbox", { name: /^Learning manager/ }).check();
    await keys.getByRole("button", { name: /^Save learning permissions of/ }).click();
    await expect(keys.getByText("Learning permissions saved.")).toBeVisible();

    const request = page.getByRole("form", { name: "Ask YTP to approve this organisation as a learning provider" });
    await request.getByRole("textbox", { name: "Name shown to learners" }).fill(providerName);
    await request.getByRole("button", { name: "Send the request to YTP" }).click();
    await expect(page.getByText("Your request is waiting for YTP.", { exact: false })).toBeVisible();
    await expect(page.getByText("Waiting for YTP", { exact: true })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Organisation learning (requested)");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-organisation-learning.png"), fullPage: true });
    await checkPhone(page, "Organisation learning");
    await page.context().close();
  });

  test("staff approve the organisation; the owner sees it approved", async ({ browser }) => {
    test.setTimeout(120_000);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto("/app/admin/learning/providers");
    await expect(su.getByRole("heading", { level: 1, name: "Learning providers" })).toBeVisible();
    const card = su.getByRole("article", { name: `Provider: ${providerName}` });
    await expect(card).toContainText(orgName);
    await expectNoSeriousA11yIssues(su, "Learning providers (staff)");
    await su.screenshot({ path: path.join(EVIDENCE, "1280-admin-providers.png"), fullPage: true });
    await card.getByRole("button", { name: `Approve ${providerName}` }).click();
    await expect(card.getByText("Approved.", { exact: true })).toBeVisible();
    await checkPhone(su, "Learning providers");
    await su.context().close();

    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/learning`);
    await expect(page.getByText("Approved", { exact: true })).toBeVisible();
    await expect(page.getByRole("form", { name: "Change the organisation's provider details" })).toBeVisible();
    await page.context().close();
  });

  test("staff add a course category", async ({ browser }) => {
    test.setTimeout(120_000);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto("/app/admin/learning/categories");
    const list = su.getByRole("list", { name: "Course categories" });
    await expect(list.getByText("Digital skills", { exact: true })).toBeVisible();
    const name = `Agriculture ${stamp}`;
    const add = su.getByRole("form", { name: "Add a course category" });
    await add.getByRole("textbox", { name: "New category name" }).fill(name);
    await add.getByRole("button", { name: "Add category" }).click();
    await expect(list.getByText(name, { exact: true })).toBeVisible();
    await su.getByRole("button", { name: `Switch off ${name}` }).click();
    await expect(su.getByRole("button", { name: `Switch on ${name}` })).toBeVisible();
    await expectNoSeriousA11yIssues(su, "Course categories");
    await checkPhone(su, "Course categories");
    await su.context().close();
  });
});
