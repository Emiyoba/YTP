import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.8 acceptance in the browser (M8_8_PLAN §4.5, D-253), group G8b: a learner who passed the final quiz gets a
 * certificate on a phone, downloads the PDF and adds it to their profile; a visitor checks it by its address and by
 * typing the reference; an administrator revokes it, the learner appeals and a second administrator restores it; a
 * reissue shows "Replaced" on the old reference; the provider sees "Certificate issued". Axe at 1,280 and 390 px.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-8");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const COURSES = `${API}/learning/authoring/courses`;
const CHECKLIST = { accurate: true, safe: true, no_collection: true, fits: true, summaries: true, rights: true };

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
  expect(res.status(), `${method} ${url}`).toBeLessThan(300);
  return res.json();
}

test.describe.serial("M8.8: certificates and verification", () => {
  let trainer: Account;
  let reviewer: Account;
  let learner: Account;
  let admin2: Account;
  let courseId = "";
  let enrolmentId = "";
  let reference = "";
  let certificateId = "";
  const stamp = Date.now().toString(36);
  const title = `Keeping a cash book ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["m88trainer", ["client"]], ["m88reviewer", ["client"]], ["m88learner", ["youth"]], ["m88admin", ["client"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ m88trainer: trainer, m88reviewer: reviewer, m88learner: learner, m88admin: admin2 } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [reviewer, ["client", "learning_reviewer"]],
      [admin2, ["client", "iaz_admin"]],
    ] as const) {
      const list = await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`);
      await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles });
    }
    await su.context().close();

    // A course that issues a certificate: one reading and a final quiz with one true-or-false question.
    const t = await signedIn(browser, trainer, /\/app\//);
    await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Cash Book Trainers ${stamp}` });
    const options = (await apiCall(t, "GET", `${API}/learning/authoring/options`)).data;
    const course = (await apiCall(t, "POST", COURSES, { provider_id: (await apiCall(t, "GET", COURSES)).providers[0].id, title })).data;
    courseId = course.id;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/draft`, {
      revision: 1, summary: "Write down every kwacha that comes in and goes out.", objectives: ["Keep a cash book"],
      category_id: options.categories[0].id, level: "beginner", estimated_hours: 1, issues: "certificate",
    });
    const moduleId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules`, { title: "The cash book" })).data.modules[0].id;
    const lessonId = (await apiCall(t, "POST", `${COURSES}/${courseId}/modules/${moduleId}/lessons`, { title: "Every day" })).data.modules[0].lessons[0].id;
    await apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "text", title: "Write it down", body: "Write each sale and cost the day it happens.", required: true });
    const items = (await apiCall(t, "POST", `${COURSES}/${courseId}/lessons/${lessonId}/items`, { kind: "quiz", title: "Final check", required: true, is_final: true, pass_mark: 70 })).data.modules[0].lessons[0].items;
    const quizId = items.find((i: { kind: string }) => i.kind === "quiz").id;
    await apiCall(t, "POST", `${COURSES}/${courseId}/items/${quizId}/questions`, { kind: "true_false", text: "A cash book records money in and out.", options: [{ is_correct: true }, { is_correct: false }] });
    let revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    await apiCall(t, "PUT", `${COURSES}/${courseId}/rights`, { revision, confirmed: true });
    revision = (await apiCall(t, "GET", `${COURSES}/${courseId}`)).data.version.revision;
    const version = (await apiCall(t, "POST", `${COURSES}/${courseId}/submit`, { revision })).data.version.id;
    await t.context().close();
    const r = await signedIn(browser, reviewer, /\/app\//);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/claim`);
    await apiCall(r, "POST", `${API}/admin/learning/reviews/${version}/approve`, { checklist: CHECKLIST });
    await r.context().close();

    // The learner enrols and completes it through the API (M8.6 and M8.7 have their own browser tests).
    const l = await signedIn(browser, learner, /\/app\/talent$/);
    enrolmentId = (await apiCall(l, "POST", `${API}/learning/courses/${course.slug}/enrol`)).data.id;
    const view = (await apiCall(l, "GET", `${API}/learning/enrolments/${enrolmentId}`)).data;
    for (const item of view.modules[0].lessons[0].items) {
      if (item.kind === "text") await apiCall(l, "POST", `${API}/learning/enrolments/${enrolmentId}/items/${item.id}/complete`);
      else {
        const attempt = (await apiCall(l, "POST", `${API}/learning/enrolments/${enrolmentId}/items/${item.id}/attempts`)).data;
        const q = attempt.questions[0];
        await apiCall(l, "PUT", `${API}/learning/enrolments/${enrolmentId}/attempts/${attempt.id}/answers/${q.id}`, { option_ids: [q.options.find((o: { text: string }) => o.text === "True").id] });
        await apiCall(l, "POST", `${API}/learning/enrolments/${enrolmentId}/attempts/${attempt.id}/submit`);
      }
    }
    await l.context().close();
  });

  test("the learner gets the certificate on a phone, downloads it and adds it to their profile", async ({ browser }) => {
    test.setTimeout(180_000);
    const page = await signedIn(browser, learner, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    await page.goto(`/app/learning/my/${enrolmentId}`);
    await expect(page.getByText("2 of 2 required items done (100%). You completed this course.")).toBeVisible();
    const form = page.getByRole("form", { name: "Get your certificate" });
    await expect(form.getByLabel("Name to print")).toHaveValue("M88learner E2E");
    await form.getByLabel("Name to print").fill("Chanda Mwale");
    await form.getByRole("button", { name: "Get your certificate" }).click();
    await expect(page.getByRole("alertdialog")).toContainText("Print “Chanda Mwale” on your certificate?");
    await checkPhone(page, "Certificate name");
    await page.setViewportSize(MOBILE);
    await page.getByRole("button", { name: "Yes, issue it" }).click();
    const card = page.getByRole("region", { name: `Certificate of completion: ${title}` });
    await expect(card).toContainText("Chanda Mwale");
    reference = ((await card.locator("dd.font-mono").textContent()) ?? "").trim();
    expect(reference).toMatch(/^YTP-[2-9A-HJ-NP-Z]{4}(-[2-9A-HJ-NP-Z]{4}){3}$/);
    await checkPhone(page, "Certificate");

    const download = page.waitForEvent("download");
    await card.getByRole("button", { name: `Download the PDF: ${title}` }).click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^ytp-certificate-[a-z2-9]{4}\.pdf$/);
    await file.saveAs(path.join(EVIDENCE, "certificate.pdf"));

    await card.getByRole("button", { name: `Add to my profile: ${title}` }).click();
    await expect(page.getByRole("region", { name: `Certificate of completion: ${title}` })).toContainText("On your profile");
    certificateId = (await apiCall(page, "GET", `${API}/learning/certificates`)).data[0].id;
    await page.goto("/app/talent/profile/certifications");
    const row = page.getByRole("list", { name: "Your certifications" }).getByRole("listitem").filter({ hasText: title });
    await expect(row).toContainText("Issued through YTP, verifiable");
    await expect(row.getByRole("button", { name: /^Edit / })).toHaveCount(0);
    await expect(row.getByRole("link", { name: /Check it on the verification page/ })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Profile certifications");
    await page.goto("/app/learning/my");
    await expect(page.getByRole("region", { name: "Certificates and records" })).toContainText(reference);
    await page.context().close();
  });

  test("a visitor checks the certificate by its address and by typing the reference", async ({ browser }) => {
    test.setTimeout(120_000);
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
    await page.goto(`/certificates/verify/${reference}`);
    const result = page.getByRole("region", { name: "Certificate of completion" });
    await expect(result).toContainText("Valid");
    await expect(result).toContainText("Chanda Mwale");
    await expect(result).toContainText(title);
    await expect(result).toContainText("This is not an accreditation, licence or recognised qualification.");
    await expectNoSeriousA11yIssues(page, "Certificate check");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-certificate-check.png"), fullPage: true });
    await checkPhone(page, "Certificate check");

    await page.goto("/certificates/verify");
    await page.getByRole("form", { name: "Check a certificate" }).getByLabel("Reference").fill(reference.toLowerCase().replaceAll("-", " "));
    await page.getByRole("button", { name: "Check it" }).click();
    await expect(page.getByRole("region", { name: "Certificate of completion" })).toContainText("Chanda Mwale");
    await page.goto("/certificates/verify/YTP-2222-2222-2222-2222");
    await expect(page.getByRole("heading", { name: "We can't confirm this reference" })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Certificate check, unknown");
    await page.context().close();
  });

  test("an administrator revokes it, the learner appeals and a second administrator restores it", async ({ browser }) => {
    test.setTimeout(240_000);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto("/app/admin/learning/certificates");
    await su.getByRole("form", { name: "Find a certificate" }).getByLabel("Reference").fill(reference);
    await su.getByRole("button", { name: "Find" }).click();
    await su.getByRole("list", { name: "Search result" }).getByRole("link", { name: `Open ${reference}` }).click();
    await su.getByRole("button", { name: "Revoke" }).click();
    await su.getByRole("form", { name: "Revoke this certificate" }).getByLabel("Reason (the holder sees it)").fill("The quiz answers were shared in a group chat.");
    await su.getByRole("button", { name: "Revoke it" }).click();
    await expect(su.getByRole("region", { name: "Certificate of completion" })).toContainText("Revoked");
    await expectNoSeriousA11yIssues(su, "Admin certificate");
    await su.context().close();

    const l = await signedIn(browser, learner, /\/app\/talent$/);
    await l.goto(`/app/learning/my/${enrolmentId}`);
    const card = l.getByRole("region", { name: `Certificate of completion: ${title}` });
    await expect(card).toContainText("Reason: The quiz answers were shared in a group chat.");
    await expect(card.getByRole("button", { name: /Download the PDF/ })).toHaveCount(0);
    await card.getByRole("button", { name: "Appeal this decision" }).click();
    await l.getByRole("form", { name: `Appeal against the revocation of ${title}` }).getByLabel("Why the decision should change").fill("I answered the quiz on my own, at home.");
    await l.getByRole("button", { name: "Send the appeal" }).click();
    await expect(l.getByRole("region", { name: `Certificate of completion: ${title}` })).toContainText("You appealed. A different YTP administrator will decide.");
    await checkPhone(l, "Revoked certificate");
    await l.context().close();

    const a = await signedIn(browser, admin2, /\/app\//);
    await a.goto("/app/admin/learning/certificates");
    await a.getByRole("list", { name: "Appeals waiting for a decision" }).getByRole("link", { name: `Open ${reference}` }).click();
    await a.getByRole("button", { name: "Decide the appeal" }).click();
    const decide = a.getByRole("form", { name: "Decision on the appeal" });
    await decide.getByLabel(/Restore it/).check();
    await decide.getByLabel("Reason (the holder sees it)").fill("The answers were the learner's own work.");
    await decide.getByRole("button", { name: "Save the decision" }).click();
    await expect(a.getByRole("region", { name: "Certificate of completion" })).toContainText("Valid");
    await a.context().close();

    const v = await (await browser.newContext()).newPage();
    await v.goto(`/certificates/verify/${reference}`);
    await expect(v.getByRole("region", { name: "Certificate of completion" })).toContainText("Valid");
    await v.context().close();
  });

  test("a reissue shows Replaced on the old reference; the provider sees Certificate issued", async ({ browser }) => {
    test.setTimeout(180_000);
    const a = await signedIn(browser, admin2, /\/app\//);
    await a.goto(`/app/admin/learning/certificates/${certificateId}`);
    await a.getByRole("button", { name: "Reissue with a correction" }).click();
    const form = a.getByRole("form", { name: "Reissue this certificate" });
    await form.getByLabel("Corrected name to print").fill("Chanda Mwale-Banda");
    await form.getByLabel("What was corrected").fill("The holder asked for the full surname.");
    await form.getByRole("button", { name: "Reissue it" }).click();
    await expect(a.getByRole("heading", { level: 1 })).not.toHaveText(reference);
    const replacement = ((await a.getByRole("heading", { level: 1 }).textContent()) ?? "").trim();
    await a.context().close();

    const v = await (await browser.newContext()).newPage();
    await v.goto(`/certificates/verify/${reference}`);
    await expect(v.getByText("Replaced by a newer reference")).toBeVisible();
    await v.getByRole("link", { name: replacement }).click();
    await expect(v.getByRole("region", { name: "Certificate of completion" })).toContainText("Chanda Mwale-Banda");
    await v.context().close();

    const p = await signedIn(browser, trainer, /\/app\//);
    await p.goto(`/app/partner/courses/${courseId}?tab=learners`);
    await expect(p.getByText("1 learner has received a certificate or record.")).toBeVisible();
    const row = p.getByRole("row", { name: /M88learner/ });
    await expect(row).toContainText("Certificate issued");
    await expect(p.getByRole("main")).not.toContainText(replacement);
    await p.context().close();
  });
});
