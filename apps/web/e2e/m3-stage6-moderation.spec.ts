import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.6 acceptance in the browser (M3_PLAN §M3.6, D-110): a young person reports a posting; a YTP
 * Administrator hides it with a reason and it leaves public view; the owner reads the notice and asks
 * for a review; the super administrator (a different moderator) overturns it and the posting is
 * public again. Organisation, verification and posting are prepared through the API (documents
 * checked by the real ClamAV).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage6");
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
  return page.getByRole("main").evaluate((main) =>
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

test.describe.serial("M3 Stage 6: moderation", () => {
  let owner: Account;
  let moderator: Account;
  let youth: Account;
  let orgId = "";
  let postingId = "";
  const stamp = Date.now().toString(36);
  const title = `Warehouse assistant ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["oppmodowner", ["client"]], ["oppmodreviewer", ["client"]], ["oppmodadmin", ["client"]], ["oppmodyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ oppmodowner: owner, oppmodadmin: moderator, oppmodyouth: youth } = made);
    const reviewer = made.oppmodreviewer;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]], [moderator, ["client", "iaz_admin"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: `Ndola Stores ${stamp}`, type: "company", contact_email: owner.email })).json()).data.id;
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
    const requestId = (await (await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "Modowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title, description: "Pack and dispatch orders.", responsibilities: "Pack orders.", requirements: "Grade 12.",
      experience_level: "entry", work_arrangement: "remote", employment_type: "full_time", openings: 2, closing_date: lusakaDate(20),
    });
    postingId = (await created.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();
  });

  test("a young person reports the posting", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto(`/opportunities/${postingId}`);
    await page.getByRole("button", { name: "Report this opportunity" }).click();
    const form = page.getByRole("form", { name: "Report this opportunity" });
    await form.getByLabel("What is wrong?").selectOption("misleading");
    await form.getByLabel(/Details/).fill("The job is not remote; they asked me to come to Ndola.");
    await form.getByRole("button", { name: "Send report" }).click();
    await expect(page.getByText(/Thank you. The YTP team will look at your report/)).toBeVisible();
    await page.context().close();
  });

  test("a YTP Administrator hides the posting with a reason; it leaves public view", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, moderator, /\/app\//);
    await page.goto("/app/admin");
    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Opportunity moderation/ }).click();
    await page.getByRole("link", { name: new RegExp(title) }).click();
    await expect(page.getByText("The job is not remote; they asked me to come to Ndola.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Moderation target");
    const form = page.getByRole("form", { name: "Take an action" });
    await form.getByLabel(/Hide the posting/).check();
    await form.getByLabel(/Reason/).fill("The posting says remote but the work is on site in Ndola.");
    await form.getByRole("button", { name: "Record the action" }).click();
    await expect(page.getByText("Action recorded. The organisation sees it with your reason.")).toBeVisible();
    await page.setViewportSize(MOBILE);
    expect(await smallTargets(page), "Touch targets on the moderation page").toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "moderation-390.png"), fullPage: true });
    await page.context().close();

    const visitor = await (await browser.newContext()).newPage();
    await visitor.goto(`/opportunities/${postingId}`);
    await expect(visitor.getByRole("heading", { name: "Page not found" })).toBeVisible();
    await visitor.context().close();
  });

  test("the owner reads the notice and asks for a review", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/postings/${postingId}`);
    await expect(page.getByText(/YTP has hidden this posting/)).toBeVisible();
    await page.getByRole("link", { name: "See the reason and ask for a review" }).click();
    await expect(page.getByText("The posting says remote but the work is on site in Ndola.")).toBeVisible();
    await expect(page.getByText(/oppmodyouth/i)).toHaveCount(0);
    await page.getByRole("textbox", { name: /Ask for a review/ }).fill("The role is remote; the Ndola visit was a one-off induction day. We have added this to the description.");
    await page.getByRole("button", { name: "Ask for a review" }).click();
    await expect(page.getByText("Review requested. Another member of the YTP team will decide.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "YTP notices");
    await page.context().close();
  });

  test("a different moderator overturns the decision and the posting is public again", async ({ browser }) => {
    test.setTimeout(120_000);
    const first = await signedIn(browser, moderator, /\/app\//);
    await first.goto("/app/admin/opportunity-moderation?tab=appeals");
    await expect(first.getByText(/another moderator must decide/)).toBeVisible();
    await first.context().close();

    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto("/app/admin/opportunity-moderation?tab=appeals");
    const form = su.getByRole("form", { name: new RegExp(`Decide the review for Ndola Stores ${stamp}`) });
    await form.getByRole("textbox").fill("The induction visit is explained; the role is remote.");
    await form.getByRole("button", { name: /Overturn/ }).click();
    await expect(su.getByText("Decision recorded.")).toBeVisible();
    await su.context().close();

    const visitor = await (await browser.newContext()).newPage();
    await visitor.goto(`/opportunities/${postingId}`);
    await expect(visitor.getByRole("heading", { level: 1, name: title })).toBeVisible();
    await visitor.context().close();
  });
});
