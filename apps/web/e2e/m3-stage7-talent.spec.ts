import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M3.7 acceptance in the browser (M3_PLAN §M3.7, D-112): a young person agrees to the current
 * employer-discovery statement; a member of a verified organisation finds the profile by a skill,
 * opens it (self-declared, no contact details) and invites the person to apply; the young person sees
 * the organisation that viewed the profile and the invitation, and declines it; after withdrawing,
 * the profile is no longer found. Organisation, verification, posting and profile are prepared
 * through the API (evidence checked by the real ClamAV).
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m3-stage7");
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

test.describe.serial("M3 Stage 7: talent discovery", () => {
  let owner: Account;
  let youth: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Kitwe Kilns ${stamp}`;
  const postingTitle = `Kiln assistant ${stamp}`;
  // A skill only this run's young person has, so earlier runs' profiles in ytp_e2e never match.
  const skill = `Kiln firing ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const [label, roles] of [["talentowner", ["client"]], ["talentreviewer", ["client"]], ["talentyouth", ["youth"]]] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, [...roles]);
      await page.context().close();
    }
    ({ talentowner: owner, talentyouth: youth } = made);
    const reviewer = made.talentreviewer;
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [[owner, ["client", "employer"]], [reviewer, ["client", "iaz_staff"]]] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }
    await su.context().close();

    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email })).json()).data.id;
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
      representative_name: "Talentowner Test", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const created = await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings`, {
      type: "job", title: postingTitle, description: "Fire and unload kilns.", responsibilities: "Load kilns.", requirements: "Grade 12.",
      experience_level: "entry", work_arrangement: "remote", employment_type: "full_time", openings: 1, closing_date: lusakaDate(20),
    });
    const postingId = (await created.json()).data.id;
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/postings/${postingId}/publish`, { confirm_no_fees: true })).status()).toBe(200);
    await o.context().close();

    const y = await signedIn(browser, youth, /\/app\/talent$/);
    const provinces = (await (await apiCall(y, "GET", `${API}/reference/provinces`)).json()).data as { id: string; name: string }[];
    expect((await apiCall(y, "PUT", `${API}/me/talent-profile`, {
      category: "graduate", headline: "Ceramics graduate", bio: "I fire and glaze clay products.", province_id: provinces.find((p) => p.name === "Copperbelt")?.id,
      town: "Kitwe", availability: "immediately", availability_note: null, open_to: ["jobs"], industries: [], career_interests: ["Ceramics"],
    })).ok()).toBe(true);
    expect((await apiCall(y, "POST", `${API}/me/talent/skills`, { custom_name: skill, proficiency: "advanced" })).status()).toBe(201);
    await y.context().close();
  });

  test("the young person agrees to the current statement on Privacy", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/talent/profile/privacy");
    await expect(page.getByText("Nothing. Your profile is private.", { exact: true })).toBeVisible();
    await expect(page.getByText("Statement version 2")).toBeVisible();
    await page.getByRole("checkbox", { name: /I have read this statement/ }).check();
    await page.getByRole("button", { name: "Record my agreement" }).click();
    await expect(page.getByText("Your agreement has been recorded.")).toBeVisible();
    await expect(page.getByText("Your profile.", { exact: true })).toBeVisible();
    await expect(page.getByText("No organisation has opened your profile.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "privacy (discoverable)");
    expect(await smallTargets(page)).toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "1-privacy-agreed-390.png"), fullPage: true });
    await page.context().close();
  });

  test("a member of the verified organisation finds the profile, opens it and invites", async ({ browser }) => {
    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/talent`);
    const search = page.getByRole("search", { name: "Talent search" });
    await search.getByRole("searchbox", { name: "Skill" }).fill(skill);
    await search.getByRole("button", { name: "Search" }).click();
    const results = page.getByRole("list", { name: "Profiles" });
    await expect(results.getByRole("listitem")).toHaveCount(1);
    await expect(results).toContainText("Ceramics graduate");
    await expectNoSeriousA11yIssues(page, "talent search");
    await page.screenshot({ path: path.join(EVIDENCE, "2-talent-search.png"), fullPage: true });

    await results.getByRole("link").click();
    await expect(page.getByText("Self-declared. Employers make their own assessment.")).toBeVisible();
    await expect(page.getByText(skill)).toBeVisible();
    await expect(page.getByRole("main")).not.toContainText(youth.email);
    const form = page.getByRole("form", { name: /^Invitation for / });
    await form.getByRole("combobox", { name: "Opportunity" }).selectOption({ label: postingTitle });
    await form.getByRole("textbox", { name: "Message (optional)" }).fill("We liked your kiln work. Please apply.");
    await form.getByRole("button", { name: "Send invitation" }).click();
    await expect(page.getByText(/Invitation sent/)).toBeVisible();
    await expect(page.getByRole("list", { name: "Invitations sent to this person" })).toContainText("Waiting for an answer");
    await page.setViewportSize(MOBILE);
    await expectNoSeriousA11yIssues(page, "talent profile");
    expect(await smallTargets(page)).toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "3-talent-profile-invited-390.png"), fullPage: true });
    await page.context().close();
  });

  test("the young person sees who viewed the profile and the invitation, and declines it", async ({ browser }) => {
    const page = await signedIn(browser, youth, /\/app\/talent$/);
    await page.setViewportSize(MOBILE);
    await page.goto("/app/talent/profile/privacy");
    await expect(page.getByRole("list", { name: "Profile views" })).toContainText(`${orgName} viewed your profile`);
    await expect(page.getByRole("list", { name: "Profile views" })).not.toContainText(owner.email);

    await page.goto("/app/talent/jobs");
    const invitations = page.getByRole("list", { name: "Invitations to apply" });
    await expect(invitations).toContainText(postingTitle);
    await expect(invitations).toContainText("We liked your kiln work. Please apply.");
    await expect(invitations.getByRole("link", { name: "View the opportunity" })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "invitations");
    expect(await smallTargets(page)).toEqual([]);
    await page.screenshot({ path: path.join(EVIDENCE, "4-invitation-390.png"), fullPage: true });
    await invitations.getByRole("button", { name: "Decline" }).click();
    await expect(page.getByText(/Invitation declined/)).toBeVisible();
    await expect(invitations).toContainText("Declined");
    await page.context().close();
  });

  test("after withdrawing, the profile is no longer found", async ({ browser }) => {
    const y = await signedIn(browser, youth, /\/app\/talent$/);
    await y.goto("/app/talent/profile/privacy");
    await y.getByRole("button", { name: "Withdraw and make my profile private" }).click();
    await expect(y.getByText(/Your profile is private. Your withdrawal has been recorded./)).toBeVisible();
    await y.context().close();

    const page = await signedIn(browser, owner, /\/app\//);
    await page.goto(`/app/employer/organisations/${orgId}/talent?q=${encodeURIComponent(skill)}`);
    await expect(page.getByText("No profiles match")).toBeVisible();
    await page.context().close();
  });
});
