import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { loadState, login, registerVerifiedUser } from "./support";

/**
 * Checkpoint 4.3 P8 (M2_PLAN §1c, D-082): the browser journey for custom-entry
 * moderation — restrict, owner notice, review request, exception, edit ends
 * the exception — plus two-person redaction, owner and moderator screens on
 * desktop and mobile with axe. Runs only on the isolated database (global setup).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage4-3");
mkdirSync(EVIDENCE, { recursive: true });
const API = "http://localhost:8000/api/v1";
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const DESKTOP = { width: 1280, height: 900 };
const MOBILE = { width: 390, height: 844 };

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

async function expectNoHorizontalOverflow(page: Page, name: string) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow, `Horizontal overflow on ${name}`).toBeLessThanOrEqual(0);
}

/** Calls the API with the page's session and a CSRF token. */
async function apiCall(page: Page, method: "GET" | "POST" | "PUT" | "PATCH", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

async function signedIn(browser: Browser, who: { email: string; password: string }, landing: RegExp): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, who.email, who.password);
  await expect(page).toHaveURL(landing);
  return page;
}

test.describe.serial("Checkpoint 4.3 P8: moderation journey", () => {
  let youth: { email: string; password: string };
  let moderator: { email: string; password: string };
  let term: string;
  let skillId: string;

  test.beforeAll(async ({ browser }) => {
    const { runId, admin } = loadState();
    term = `e2e wording ${runId}`;

    const page = await (await browser.newContext()).newPage();
    youth = await registerVerifiedUser(page, "modyouth", ["youth"]);
    await page.context().close();

    // A second moderator (iaz_admin) for the two-person redaction step.
    const p2 = await (await browser.newContext()).newPage();
    moderator = await registerVerifiedUser(p2, "moderator", ["client"]);
    await p2.context().close();
    const su = await signedIn(browser, admin, /\/app\/admin$/);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(moderator.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["iaz_admin"] })).status()).toBe(200);
    await su.context().close();
  });

  test("the owner adds a custom skill in their own words", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto("/app/talent/profile/skills");
    await page.getByRole("combobox", { name: "Add a skill" }).fill(term);
    await page.getByRole("option", { name: `Add “${term}” as your own skill` }).click();
    const form = page.getByRole("form", { name: `Add ${term}` });
    await form.getByRole("radio", { name: /Intermediate/ }).check();
    await form.getByRole("button", { name: "Save skill" }).click();
    await expect(page.getByRole("list", { name: "Your skills" }).getByText(term)).toBeVisible();
    const skills = await (await apiCall(page, "GET", `${API}/me/talent/skills`)).json();
    skillId = skills.data.find((s: { name: string }) => s.name === term).id;
    await page.context().close();
  });

  test("a moderator restricts the exact wording through the moderation screens", async ({ browser }) => {
    const page = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await page.setViewportSize(DESKTOP);
    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /Content moderation/ }).click();
    await expect(page).toHaveURL(/\/app\/admin\/moderation$/);
    await expectNoSeriousA11yIssues(page, "Moderation: restrictions");

    await page.getByRole("button", { name: "Restrict a wording" }).click();
    const form = page.getByRole("form", { name: "Restrict a wording" });
    await form.getByLabel("Applies to").selectOption("skill");
    await form.getByLabel("Exact wording").fill(term);
    await form.getByLabel("Reason").selectOption("abusive");
    await form.getByRole("button", { name: "Restrict wording" }).click();
    await expect(page.getByText("Restriction saved.")).toBeVisible();
    await expect(page.getByRole("list", { name: "Active restrictions" }).getByText(`“${term}”`)).toBeVisible();
    // Listings never show usage (rule 10): the restriction entry carries no counts or user references.
    await expect(page.getByRole("list", { name: "Active restrictions" })).not.toContainText(/usage|buse[sd]?b|busers?b|people/i);
    await page.screenshot({ path: path.join(EVIDENCE, "restrictions-desktop.png"), fullPage: true });
    await page.context().close();
  });

  test("the owner sees the neutral notice and requests a review", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/talent/profile/skills");
    await expect(page.getByText("This skill is hidden from other users because it may not comply with YTP's content guidelines. You can edit it or request a review.")).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText(/abusive/i); // the reason is never shown to the owner
    await expectNoSeriousA11yIssues(page, "Skills with a hidden entry (mobile)");
    await expectNoHorizontalOverflow(page, "Skills (mobile)");

    await page.getByRole("button", { name: `Request a review of ${term}` }).click();
    const form = page.getByRole("form", { name: `Request a review of ${term}` });
    await form.getByLabel("Message for the reviewer (optional)").fill("This is the name of my tailoring cooperative.");
    await form.getByRole("button", { name: "Send review request" }).click();
    await expect(page.getByText("Review requested.").first()).toBeVisible();
    await page.context().close();
  });

  test("the review queue is pseudonymous and the moderator grants an exception", async ({ browser }) => {
    const page = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [size, label] of [[MOBILE, "mobile"], [DESKTOP, "desktop"]] as const) {
      await page.setViewportSize(size);
      await page.goto("/app/admin/moderation/reviews");
      const card = page.getByRole("list", { name: "Review requests" }).getByRole("listitem").filter({ hasText: term });
      await expect(card).toBeVisible();
      await expect(card).toContainText("This is the name of my tailoring cooperative.");
      await expect(card).not.toContainText(youth.email);
      await expect(card).not.toContainText("Modyouth");
      await expectNoSeriousA11yIssues(page, `Moderation: review requests (${label})`);
      if (label === "mobile") await expectNoHorizontalOverflow(page, "Review requests (mobile)");
    }

    const card = page.getByRole("list", { name: "Review requests" }).getByRole("listitem").filter({ hasText: term });
    const reference = ((await card.getByText(/^Case /).textContent()) ?? "").replace("Case ", "").trim();
    await card.getByRole("button", { name: `Grant exception for case ${reference}` }).click();
    const form = page.getByRole("form", { name: "Grant an exception" });
    await expect(form.getByText("Visible to the user. Do not include internal discussion, personal information or security details.")).toBeVisible();
    await form.getByLabel(/Rationale/).fill("A legitimate business name.");
    await form.getByLabel(/Note for the user/).fill("Your entry is visible again.");
    await form.getByRole("button", { name: "Grant exception" }).click();
    await expect(page.getByText(`Case ${reference}: exception granted.`)).toBeVisible();
    await page.screenshot({ path: path.join(EVIDENCE, "reviews-desktop.png"), fullPage: true });
    await page.context().close();
  });

  test("the owner sees the decision, the Reviews tab and the Overview indicator", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.setViewportSize(DESKTOP);
    await expect(page.getByRole("link", { name: "View your reviews" })).toBeVisible();
    // Closes the D-087 exception (Stage 8, D-098): the Overview is scanned with the unread-review indicator showing.
    await expectNoSeriousA11yIssues(page, "Overview (unread-review indicator visible)");
    await page.setViewportSize(MOBILE);
    await expect(page.getByRole("link", { name: "View your reviews" })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Overview (unread-review indicator visible, mobile)");
    await page.setViewportSize(DESKTOP);
    await page.goto("/app/talent/profile/skills");
    await expect(page.getByText(/This entry was reviewed and approved for visibility/)).toBeVisible();

    await page.goto("/app/talent/profile/reviews");
    await expect(page.getByText("Approved for visibility").first()).toBeVisible();
    await expect(page.getByText("Your entry is visible again.")).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText("A legitimate business name."); // internal rationale
    await expectNoSeriousA11yIssues(page, "Reviews (owner)");
    await page.setViewportSize(MOBILE);
    await expectNoSeriousA11yIssues(page, "Reviews (owner, mobile)");
    await expectNoHorizontalOverflow(page, "Reviews (mobile)");
    await page.context().close();
  });

  test("changing the wording ends the exception; the new wording is checked afresh", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    expect((await apiCall(page, "PATCH", `${API}/me/talent/skills/${skillId}`, { custom_name: `${term} cooperative` })).status()).toBe(200);
    await page.goto("/app/talent/profile/skills");
    await expect(page.getByText(`${term} cooperative`)).toBeVisible();
    await expect(page.getByText(/This entry was reviewed and approved for visibility/)).toHaveCount(0);
    await expect(page.getByText(/is hidden from other users/)).toHaveCount(0); // a different wording is not restricted

    // Back to the restricted wording: hidden again, and the earlier exception does not return.
    expect((await apiCall(page, "PATCH", `${API}/me/talent/skills/${skillId}`, { custom_name: term })).status()).toBe(200);
    await page.goto("/app/talent/profile/skills");
    await expect(page.getByText(/This skill is hidden from other users/)).toBeVisible();
    await page.context().close();
  });

  test("redaction needs two people: requested by one moderator, approved by a different super administrator", async ({ browser }) => {
    const mod = await signedIn(browser, moderator, /\/app\/admin$/);
    await mod.setViewportSize(DESKTOP);
    // Granted reviews are listed oldest first, 25 a page; earlier runs leave them in ytp_e2e, so this run's
    // case is on the last page (found 2026-12-07, D-125, when the list passed 25 cases).
    const grantedLastPage = async (p: Page) =>
      (await (await apiCall(p, "GET", `${API}/admin/moderation/appeals?status=exception_granted`)).json()).meta.last_page as number;
    await mod.goto(`/app/admin/moderation/reviews?status=exception_granted&page=${await grantedLastPage(mod)}`);
    const card = mod.getByRole("list", { name: "Review requests" }).getByRole("listitem").filter({ hasText: term });
    const reference = ((await card.getByText(/^Case /).textContent()) ?? "").replace("Case ", "").trim();
    await card.getByRole("button", { name: `Request redaction for case ${reference}` }).click();
    const form = mod.getByRole("form", { name: "Request redaction of the wording" });
    await form.getByLabel("Reason").selectOption("operational_requirement");
    await form.getByLabel(/Rationale/).fill("Operational test of two-person redaction.");
    await form.getByRole("button", { name: "Send request" }).click();
    await expect(mod.getByText(`Case ${reference}: redaction requested.`)).toBeVisible();

    // The requester cannot approve their own request. Waiting requests are listed oldest first, so the
    // new one is on the last page (earlier runs leave waiting requests in ytp_e2e).
    const lastPage = async (p: Page) =>
      (await (await apiCall(p, "GET", `${API}/admin/moderation/redaction-requests?status=pending`)).json()).meta.last_page as number;
    await mod.goto(`/app/admin/moderation/redactions?page=${await lastPage(mod)}`);
    const own = mod.getByRole("list", { name: "Redaction requests" }).getByRole("listitem").filter({ hasText: reference });
    await expect(own.getByRole("button", { name: /Approve redaction/ })).toHaveCount(0);
    await expectNoSeriousA11yIssues(mod, "Moderation: redaction requests");
    await mod.context().close();

    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto(`/app/admin/moderation/redactions?page=${await lastPage(su)}`);
    const pending = su.getByRole("list", { name: "Redaction requests" }).getByRole("listitem").filter({ hasText: reference });
    await pending.getByRole("button", { name: `Approve redaction for case ${reference}` }).click();
    const decide = su.getByRole("form", { name: "Approve the redaction" });
    await decide.getByLabel(/Rationale/).fill("Approved by a second person.");
    await decide.getByRole("button", { name: "Approve and redact" }).click();
    await expect(su.getByText("Redaction approved.")).toBeVisible();

    await su.goto(`/app/admin/moderation/reviews?status=exception_granted&page=${await grantedLastPage(su)}`);
    const redacted = su.getByRole("list", { name: "Review requests" }).getByRole("listitem").filter({ hasText: reference });
    await expect(redacted).toContainText("Wording redacted from this review");
    await expect(redacted).not.toContainText(`“${term}”`);
    await su.context().close();
  });

  test("identity notices screen is accessible and lists no identity", async ({ browser }) => {
    const page = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await page.goto("/app/admin/moderation/identity-notices?status=sent");
    await expect(page.getByRole("heading", { name: "Identity notices" })).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText(youth.email);
    await expectNoSeriousA11yIssues(page, "Moderation: identity notices");
    await page.context().close();
  });

  test("people without content.moderate cannot open the moderation screens", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.goto("/app/admin/moderation");
    await expect(page.getByRole("heading", { name: /You do not have access/ })).toBeVisible();
    expect((await page.request.get(`${API}/admin/moderation/restrictions`, { headers: SPA })).status()).toBe(403);
    await page.context().close();
  });
});
