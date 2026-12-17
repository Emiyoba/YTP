import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.9 acceptance in the browser (M8_9_PLAN §4.5, D-258), group G8b: an organisation's Learning manager creates a
 * sponsored cohort on a phone, opens it, turns on the link and invites a learner; the learner reads what is shared
 * and joins from My learning; a second learner joins by the link; the manager sees first names and progress, and a
 * counts-only report with small numbers suppressed; finance staff see the agreement's counts. Axe at 1,280 and 390 px.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-9");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const COURSES = `${API}/learning/authoring/courses`;
const CHECKLIST = { accurate: true, safe: true, no_collection: true, fits: true, summaries: true, rights: true };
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
    Array.from(main.querySelectorAll<HTMLElement>("button, select, input:not([type=hidden]):not([type=checkbox]):not([type=radio])"))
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
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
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
  const res = await page.request.fetch(url, { method, headers: await xsrf(page), data });
  expect(res.status(), `${method} ${url}: ${res.status() >= 300 ? await res.text() : ""}`).toBeLessThan(300);
  return res.json();
}

function lusakaDay(days: number): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka" }).format(new Date(Date.now() + days * 86_400_000));
}

test.describe.serial("M8.9: cohorts and sponsored learning", () => {
  let owner: Account;
  let officer: Account;
  let learner: Account;
  let linkLearner: Account;
  let orgId = "";
  let agreementId = "";
  let joinPath = "";
  const stamp = Date.now().toString(36);
  const orgName = `Kasama Traders Hub ${stamp}`;
  const partner = `Northern Youth Fund ${stamp}`;
  const courseTitle = `Pricing for market traders ${stamp}`;
  const cohortName = `Kasama traders ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(420_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [
      ["m89owner", ["client"]],
      ["m89staff", ["client"]],
      ["m89officer", ["client"]],
      ["m89second", ["client"]],
      ["m89learner", ["youth"]],
      ["m89linker", ["youth"]],
    ] as const) {
      // Registration allows 5 a minute from one address: wait before the sixth.
      if (Object.keys(made).length === 5) await new Promise((r) => setTimeout(r, 62_000));
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m89owner: owner, m89officer: officer, m89learner: learner, m89linker: linkLearner } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [owner, ["client", "employer"]],
      [made.m89staff, ["client", "iaz_staff", "learning_reviewer"]],
      [officer, ["client", "finance_officer"]],
      [made.m89second, ["client", "finance_officer"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }

    // A verified organisation (documents checked by the real ClamAV), approved as a learning provider.
    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email, town: "Kasama" })).data.id;
    for (const kind of ["pacra_certificate", "zra_tpin"]) {
      const res = await o.request.fetch(`${API}/employer/organisations/${orgId}/verification/evidence`, {
        method: "POST", headers: await xsrf(o), multipart: { kind, file: { name: `${kind}.pdf`, mimeType: "application/pdf", buffer: pdf(kind) } },
      });
      expect(res.status()).toBe(201);
    }
    await expect(async () => {
      const data = (await apiCall(o, "GET", `${API}/employer/organisations/${orgId}/verification`)).data;
      expect(data.evidence.map((e: { status: string }) => e.status)).toEqual(["clean", "clean"]);
    }).toPass({ timeout: 150_000, intervals: [3_000] });
    const requestId = (await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/verification`, {
      representative_name: "M89 Owner", representative_position: "Director", declaration: true,
    })).data.request.id;
    const staff = await signedIn(browser, made.m89staff, /\/app\//);
    await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, { request_id: requestId, decision: "verified", reason: "Documents match the registers." });
    await staff.context().close();

    const learning = `${API}/employer/organisations/${orgId}/learning`;
    const ownerMember = ((await apiCall(o, "GET", `${learning}/keys`)).data as { member_id: string; email: string }[]).find((m) => m.email === owner.email)!.member_id;
    await apiCall(o, "PUT", `${learning}/keys/${ownerMember}`, { keys: ["learning.manager"] });
    await apiCall(o, "POST", `${learning}/provider-request`, { public_name: `Kasama Skills Academy ${stamp}` });
    const providerId = (await apiCall(o, "GET", learning)).data.provider.id;
    await apiCall(su, "POST", `${API}/admin/learning/providers/${providerId}/approve`);
    await su.context().close();

    // A published course of the organisation, only through a cohort (S3).
    const options = (await apiCall(o, "GET", `${API}/learning/authoring/options`)).data;
    const courseId = (await apiCall(o, "POST", COURSES, { provider_id: providerId, title: courseTitle })).data.id;
    await apiCall(o, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Set prices that cover costs and still sell.", objectives: ["Work out a fair price"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 1, access: "cohort",
    });
    const moduleId = (await apiCall(o, "POST", `${COURSES}/${courseId}/modules`, { title: "Costs first" })).data.modules[0].id;
    const lessonId = (await apiCall(o, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "What it costs" })).data.modules[0].lessons[0].id;
    await apiCall(o, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "text", title: "Add it up", body: "List every cost before you set a price.", required: true });
    let revision = (await apiCall(o, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    await apiCall(o, "PUT", `${COURSES}/${courseId}/rights`, { revision, confirmed: true });
    revision = (await apiCall(o, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    const version = (await apiCall(o, "POST", `${COURSES}/${courseId}/submit`, { revision })).data.version.id;
    await o.context().close();
    const r = await signedIn(browser, made.m89staff, /\/app\//);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();

    // A partner agreement covering the organisation (M5a: one officer asks, a second approves).
    const a = await signedIn(browser, officer, /\/app\//);
    agreementId = (await apiCall(a, "POST", `${API}/admin/entitlements/agreements`, {
      reference: `M89-${stamp}`, partner_name: partner, starts_on: lusakaDay(0), ends_on: lusakaDay(180), max_organisations: 2,
      contact_name: "Programme lead", contact_email: "programme@example.org", notes: "Sponsored learning for market traders.",
      terms: [{ feature: "employer.invitations", value: 60 }],
    })).data.id;
    const b = await signedIn(browser, made.m89second, /\/app\//);
    await apiCall(b, "POST", `${API}/admin/entitlements/agreements/${agreementId}/approve`, { note: "Signed copy checked." });
    await b.context().close();
    await apiCall(a, "POST", `${API}/admin/entitlements/agreements/${agreementId}/organisations`, { organisation_ids: [orgId], reason: "Member of the traders programme." });
    await a.context().close();
  });

  test("the Learning manager creates a sponsored cohort on a phone, opens it and invites a learner", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/learning`);
    await page.getByRole("link", { name: "Run cohorts" }).click();
    await expect(page.getByRole("heading", { level: 1, name: "Cohorts" })).toBeVisible();
    await checkPhone(page, "cohorts");
    await expectNoSeriousA11yIssues(page, "cohorts");

    const form = page.getByRole("form", { name: "Create a cohort" });
    await form.getByLabel("Cohort name").fill(cohortName);
    await form.getByLabel("Places").fill("10");
    await form.getByRole("checkbox", { name: new RegExp(courseTitle) }).check();
    const sponsor = await form.locator("#cohort-agreement option", { hasText: partner }).getAttribute("value");
    await form.getByLabel("Sponsor (optional)").selectOption(sponsor!);
    await form.getByRole("button", { name: "Create the cohort" }).click();
    await expect(page.getByRole("heading", { level: 1, name: cohortName })).toBeVisible();
    await expect(page.getByText("Not open yet: invitations and the link don't work.")).toBeVisible();

    page.once("dialog", (d) => void d.accept());
    await page.getByRole("button", { name: "Open the cohort" }).click();
    await expect(page.getByText("The cohort is open.")).toBeVisible();
    await page.getByRole("button", { name: "Turn the link on" }).click();
    const link = page.getByText(/\/app\/learning\/join\/[2-9A-HJ-NP-Za-km-z]{24}$/);
    await expect(link).toBeVisible();
    joinPath = new URL((await link.textContent())!.trim()).pathname;

    const invite = page.getByRole("form", { name: "Send cohort invitations" });
    await invite.getByLabel("Email addresses").fill(`${learner.email.toUpperCase()}\n`);
    await invite.getByRole("button", { name: "Send the invitations" }).click();
    await expect(invite.getByText("1 invitation sent.")).toBeVisible();
    await expect(page.getByText(learner.email.toLowerCase(), { exact: true })).toBeVisible();
    await checkPhone(page, "cohort");
    await expectNoSeriousA11yIssues(page, "cohort");
    await page.context().close();
  });

  test("the learner reads what is shared and joins from My learning; another joins by the link", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/learning/my");
    await expect(page.getByRole("heading", { name: "Cohort invitations" })).toBeVisible();
    await expect(page.getByText(`${orgName} will see your first name and your progress in these courses.`)).toBeVisible();
    await expect(page.getByText(`This cohort is supported by ${partner}. They see only totals, never your name.`)).toBeVisible();
    await checkPhone(page, "my-learning-invitation");
    await page.setViewportSize(MOBILE);
    await page.getByRole("button", { name: new RegExp(`^Join the cohort ?: ${cohortName}$`) }).click();
    await expect(page.getByText(`You joined ${cohortName}.`, { exact: false })).toBeVisible();
    await expect(page.getByRole("heading", { name: "My cohorts" })).toBeVisible();
    await expect(page.getByText(courseTitle).first()).toBeVisible();
    await page.context().close();

    const other = await signedIn(browser, linkLearner, /\/app\/talent$/);
    await other.goto(joinPath);
    await expect(other.getByRole("heading", { level: 2, name: cohortName })).toBeVisible();
    await checkPhone(other, "join-by-link");
    await expectNoSeriousA11yIssues(other, "join-by-link");
    await other.getByRole("button", { name: "Join the cohort" }).click();
    await expect(other.getByText("You joined the cohort. Its courses are in My learning.")).toBeVisible();
    // S3: the course offers no open enrolment, but a cohort member carries on.
    await other.getByRole("link", { name: "Go to My learning" }).click();
    await expect(other.getByText(courseTitle).first()).toBeVisible();
    await other.goto("/app/learning/join/ABCDEFGHJKLMNPQRSTUVWXYZ");
    await expect(other.getByText("This cohort link doesn't work. Ask the organisation for a new one.")).toBeVisible();
    await other.context().close();
  });

  test("the manager sees first names and counts only; finance staff see the agreement's counts", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/learning/cohorts`);
    await page.getByRole("link", { name: cohortName }).click();
    const members = page.getByRole("table", { name: `Learners in ${cohortName}` });
    await expect(members.getByRole("row")).toHaveCount(3);
    await expect(members).not.toContainText(learner.email);
    await expect(page.getByText("Joined · ", { exact: false }).first()).toBeVisible();

    await page.goto(`/app/employer/organisations/${orgId}/learning`);
    await page.getByRole("link", { name: "Cohort reports" }).click();
    const byCohort = page.getByRole("table", { name: "By cohort" });
    await expect(byCohort.getByRole("row", { name: new RegExp(cohortName) })).toContainText("Fewer than 5");
    await expect(byCohort).toContainText("Sponsored");
    await checkPhone(page, "cohort-reports");
    await expectNoSeriousA11yIssues(page, "cohort-reports");
    await page.context().close();

    const finance = await signedIn(browser, officer, /\/app\//);
    await finance.goto(`/app/admin/finance/entitlements/agreements/${agreementId}`);
    await expect(finance.getByRole("heading", { name: "Sponsored learning" })).toBeVisible();
    const report = finance.getByRole("table", { name: "By cohort" });
    await expect(report).toContainText(cohortName);
    await expect(report).toContainText(orgName);
    await expect(report).toContainText("Fewer than 5");
    await expectNoSeriousA11yIssues(finance, "agreement-learning");
    await finance.context().close();
  });
});
