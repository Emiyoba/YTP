import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.3 acceptance in the browser (M3_PLAN §M3.3, D-105): an owner of an unverified organisation can
 * only save a draft; once the organisation is verified (through the API here, with the real ClamAV
 * check of its documents), the owner completes an internship posting, declares it paid, confirms
 * that applicants are never asked for money and publishes it; a change to its pay and closing date
 * is recorded; the posting is closed and archived and can no longer be changed.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage3");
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

test.describe.serial("M3 Stage 3: postings", () => {
  let owner: Account;
  let reviewer: Account;
  let orgId = "";
  let postingPath = "";
  const orgName = `Lusaka Agritech ${Date.now().toString(36)}`;
  const title = `Field agronomy intern ${Date.now().toString(36)}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(240_000);
    const made: Record<string, Account> = {};
    for (const label of ["postowner", "postreviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ postowner: owner, postreviewer: reviewer } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const page = await signedIn(browser, owner, /\/app\//);
    const created = await apiCall(page, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email });
    expect(created.status()).toBe(201);
    orgId = (await created.json()).data.id;
    await page.context().close();
  });

  test("an unverified organisation can only save a draft", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/postings`);
    await expect(page.getByText(/Publishing opens once it is verified/)).toBeVisible();
    await expect(page.getByText("No postings yet")).toBeVisible();
    await page.getByRole("link", { name: "New posting" }).click();
    await page.getByLabel("Type", { exact: true }).selectOption("internship");
    await page.getByLabel("Title").fill(title);
    await page.getByRole("button", { name: "Create draft" }).click();
    await expect(page.getByRole("heading", { name: title })).toBeVisible();
    postingPath = new URL(page.url()).pathname;
    await expect(page.getByText(/Only a verified organisation can publish/)).toBeVisible();
    await expect(page.getByText(/Still needed before publishing: Description/)).toBeVisible();
    await expect(page.getByRole("button", { name: "Publish" })).toHaveCount(0);
    await expectNoSeriousA11yIssues(page, "Posting draft (unverified organisation)");
    await page.context().close();
  });

  test("once verified, the owner completes and publishes the internship", async ({ browser }) => {
    test.setTimeout(300_000);
    // Verification through the API: two documents checked by the real ClamAV, submitted, then verified.
    const ownerApi = await signedIn(browser, owner, /\/app\//);
    for (const kind of ["pacra_certificate", "zra_tpin"]) {
      const res = await ownerApi.request.fetch(`${API}/employer/organisations/${orgId}/verification/evidence`, {
        method: "POST",
        headers: await xsrf(ownerApi),
        multipart: { kind, file: { name: `${kind}.pdf`, mimeType: "application/pdf", buffer: pdf(kind) } },
      });
      expect(res.status()).toBe(201);
    }
    await expect(async () => {
      const data = (await (await apiCall(ownerApi, "GET", `${API}/employer/organisations/${orgId}/verification`)).json()).data;
      expect(data.evidence.map((e: { status: string }) => e.status)).toEqual(["clean", "clean"]);
    }).toPass({ timeout: 150_000, intervals: [3_000] });
    const submitted = await apiCall(ownerApi, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "Postowner Test", representative_position: "Director", declaration: true,
    });
    expect(submitted.status()).toBe(201);
    const requestId = (await submitted.json()).data.request.id;
    await ownerApi.context().close();
    const staff = await signedIn(browser, reviewer, /\/app\//);
    const decided = await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    });
    expect(decided.status()).toBe(200);
    await staff.context().close();

    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(postingPath);
    await expect(page.getByRole("button", { name: "Publish" })).toBeVisible();
    const form = page.getByRole("form", { name: "Posting details" });
    await form.getByLabel("Description").fill("Support smallholder farmers with soil testing and crop planning.");
    await form.getByLabel("Responsibilities").fill("Visit farms. Record soil tests. Prepare simple crop plans.");
    await form.getByLabel("Requirements").fill("Studying agriculture or a related field.");
    await form.getByLabel("Experience level").selectOption("entry");
    await form.getByLabel("Work arrangement").selectOption("on_site");
    await form.getByLabel("Employment type").selectOption("full_time");
    await form.getByLabel("Province", { exact: true }).selectOption({ label: "Lusaka" });
    await form.getByLabel("Number of openings").fill("3");
    await form.getByLabel("Closing date").fill(lusakaDate(30));
    await form.getByLabel("Duration in weeks").fill("12");
    await form.getByLabel("Paid or unpaid").selectOption("yes");
    await form.getByLabel("Supervisor (role)").fill("Senior agronomist");
    await form.getByLabel("Counts as an attachment for studies").selectOption("yes");
    await form.getByLabel("Learning objectives").fill("Learn soil testing and crop planning in the field.");
    await form.getByLabel("Amount in ZMW").fill("2500");
    await form.getByLabel("Period").selectOption("month");
    await form.getByRole("button", { name: "Save draft" }).click();
    await expect(page.getByText("Draft saved.")).toBeVisible();
    await page.reload();
    await expect(page.getByText(/Still needed before publishing/)).toHaveCount(0);

    await page.getByLabel(/applicants are never asked to pay/).check();
    await page.getByRole("button", { name: "Publish" }).click();
    await expect(page.getByText("Published.")).toBeVisible();
    await page.reload();
    await expect(page.getByText(/Accepting applications until the end of/)).toBeVisible();
    await expect(page.getByLabel("Type", { exact: true })).toBeDisabled();
    await expectNoSeriousA11yIssues(page, "Posting (published)");
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the posting page").toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "posting-published-390.png"), fullPage: true });
    await page.context().close();
  });

  test("a change to the terms is recorded; closing freezes the posting", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(postingPath);
    const form = page.getByRole("form", { name: "Posting details" });
    await form.getByLabel("Amount in ZMW").fill("3000");
    await form.getByLabel("Closing date").fill(lusakaDate(40));
    await form.getByRole("button", { name: "Save changes" }).click();
    await expect(page.getByText("Changes saved.")).toBeVisible();
    await page.reload();
    await expect(page.getByText("Changes to the terms after publication")).toBeVisible();
    await expect(page.getByText(/pay, closing date|closing date, pay/)).toBeVisible();

    await page.getByRole("button", { name: "Close now" }).click();
    await expect(page.getByText("Posting closed.")).toBeVisible();
    await page.reload();
    await expect(page.getByText(/A closed posting cannot be changed/)).toBeVisible();
    await expect(page.getByRole("form", { name: "Posting details" })).toHaveCount(0);
    await page.getByRole("button", { name: "Archive" }).click();
    await expect(page.getByText("Posting archived.")).toBeVisible();
    await page.goto(`/app/employer/organisations/${orgId}/postings`);
    await expect(page.getByRole("link", { name: new RegExp(title) })).toContainText("Archived");
    await page.context().close();
  });
});
