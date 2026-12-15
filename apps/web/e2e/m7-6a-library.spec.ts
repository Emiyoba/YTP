import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M7.6a acceptance in the browser (M7_6_PLAN §4.7, D-170), on the isolated database with the real queue and
 * ClamAV. A mentor uploads a PDF and adds a link, shares both with their mentee, then replaces the PDF. The
 * mentee downloads the current version and marks it done; the mentor sees opened and done. The mentee adds
 * evidence to a milestone and the mentor sees it. The mentor withdraws a share and the mentee loses access.
 * Accessibility: axe and 44 px targets at 390 px.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m7-6a-library");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const MOBILE = { width: 390, height: 844 };
const CHECK_TIMEOUT = 150_000; // queue pick-up plus ClamAV

type Account = { email: string; password: string };

const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);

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
  const page = await (await browser.newContext({ acceptDownloads: true })).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\//);
  return page;
}

async function apiCall(page: Page, method: "GET" | "PUT" | "POST" | "DELETE", url: string, data?: unknown) {
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return page.request.fetch(url, { method, headers: { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(xsrf) }, data });
}

type LibraryItem = { id: string; title: string; version: number; file: { status: string } | null };

/** The mentor's library through the API, waiting until the named file's current version is clean. */
async function waitUntilClean(page: Page, title: string, version: number): Promise<LibraryItem> {
  const deadline = Date.now() + CHECK_TIMEOUT;
  for (;;) {
    const items: LibraryItem[] = (await (await apiCall(page, "GET", `${API}/mentorship/library`)).json()).data;
    const item = items.find((i) => i.title === title);
    if (item && item.version === version && item.file?.status === "clean") return item;
    expect(item?.file?.status, `${title} failed its check`).not.toMatch(/infected|failed/);
    if (Date.now() > deadline) throw new Error(`${title} version ${version} was not checked in time`);
    await page.waitForTimeout(3_000);
  }
}

test.describe.serial("M7.6a: personal library", () => {
  let mentor: Account;
  let mentee: Account;
  let mentorName = "";
  let menteeName = "";
  let mentorship = "";
  let milestoneTitle = "";
  const stamp = Date.now().toString(36);
  const guide = `CV guide ${stamp}`;
  const video = `Interview video ${stamp}`;
  const second = pdf(`CV guide second version ${stamp}`);
  const evidence = `Application to Acme ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(300_000);
    const made: Record<string, Account> = {};
    for (const label of ["m76amentor", "m76amentee"] as const) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m76amentor: mentor, m76amentee: mentee } = made);
    const su = await signedIn(browser, loadState().admin);
    const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(mentor.email)}`)).json();
    expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles: ["client", "mentor"] })).status()).toBe(200);
    await su.context().close();

    // A published mentor and an accepted request (covered by the M7.2 and M7.4 specs).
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
      objectives: "I want help finding my first engineering job.",
      frequency: "fortnightly",
      duration_months: 3,
      topics: [topics[0].id],
    });
    expect(sent.status(), await sent.text()).toBe(201);
    expect((await apiCall(m, "POST", `${API}/mentorship/requests/${(await sent.json()).data.id}/accept`)).status()).toBe(201);
    const mine = (await (await apiCall(y, "GET", `${API}/mentorship/mentorships`)).json()).data[0];
    mentorship = mine.id;
    mentorName = mine.other;
    menteeName = (await (await apiCall(m, "GET", `${API}/mentorship/mentorships?as=mentor`)).json()).data[0].other;

    // An accepted agreement with one goal and a milestone (covered by the M7.5a spec).
    const proposed = await apiCall(m, "POST", `${API}/mentorship/mentorships/${mentorship}/agreements`, {
      frequency: "fortnightly",
      expected_months: 3,
      communication: "Messages in YTP between sessions.",
      ground_rules: (await (await apiCall(m, "GET", `${API}/mentorship/mentorships/${mentorship}`)).json()).data.default_ground_rules,
      goals: [{ title: `First engineering job ${stamp}` }],
    });
    expect(proposed.status(), await proposed.text()).toBe(201);
    expect((await apiCall(y, "POST", `${API}/mentorship/agreements/${(await proposed.json()).data.proposal.id}/accept`)).status()).toBe(200);
    const goal = (await (await apiCall(m, "GET", `${API}/mentorship/mentorships/${mentorship}`)).json()).data.goals[0].id;
    milestoneTitle = `Send five applications ${stamp}`;
    const ms = await apiCall(m, "POST", `${API}/mentorship/goals/${goal}/milestones`, { title: milestoneTitle, done_means: "Five sent" });
    expect(ms.status(), await ms.text()).toBe(201);
    await y.context().close();
    await m.context().close();
  });

  test("a mentor adds a PDF and a link, shares both, then replaces the PDF", async ({ browser }) => {
    test.setTimeout(420_000);
    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto("/app/mentor/library");
    await m.waitForLoadState("networkidle");
    const library = m.getByRole("region", { name: "My library" });
    const add = library.getByRole("form", { name: "Add to your library" });

    await add.locator("#library-file").setInputFiles({ name: "cv-guide.pdf", mimeType: "application/pdf", buffer: pdf(`CV guide ${stamp}`) });
    await add.getByRole("textbox", { name: "Title" }).fill(guide);
    await add.getByRole("button", { name: "Add to library" }).click();
    await expect(m.getByText("Added. The file is being checked for security; you can share it once it is ready.")).toBeVisible();

    await add.getByRole("radio", { name: "A web link" }).check();
    await add.getByRole("textbox", { name: "Link (starting with https://)" }).fill("https://videos.example.org/interviews");
    await add.getByRole("textbox", { name: "Title" }).fill(video);
    await add.getByRole("radio", { name: "It has an open licence" }).check();
    await add.getByRole("textbox", { name: "Licence (for example CC BY 4.0)" }).fill("CC BY 4.0");
    await add.getByRole("button", { name: "Add to library" }).click();
    await expect(m.getByText("Link added.")).toBeVisible();

    await waitUntilClean(m, guide, 1);
    await m.reload();
    await m.waitForLoadState("networkidle");
    for (const title of [guide, video]) {
      await library.getByRole("button", { name: `Share: ${title}` }).click();
      const share = library.getByRole("form", { name: `Share ${title}` });
      await share.getByRole("checkbox", { name: menteeName }).check();
      await share.getByRole("button", { name: "Share now" }).click();
      await expect(library.getByText("Shared. Your mentee has been told by email.")).toBeVisible();
    }
    await expectNoSeriousA11yIssues(m, "mentor workspace (library)");
    expect(await smallTargets(m)).toEqual([]);

    await library.getByRole("button", { name: `Replace: ${guide}` }).click();
    const replace = library.getByRole("form", { name: `Replace ${guide}` });
    await replace.locator('input[type="file"]').setInputFiles({ name: "cv-guide-2.pdf", mimeType: "application/pdf", buffer: second });
    await replace.getByRole("textbox", { name: "What changed (optional)" }).fill("Updated examples");
    await replace.getByRole("button", { name: "Save new version" }).click();
    await expect(library.getByText("New version saved. Your mentees now see this version.")).toBeVisible();
    await waitUntilClean(m, guide, 2);
    await m.screenshot({ path: path.join(EVIDENCE, "mentor-library.png"), fullPage: true });
    await m.context().close();
  });

  test("the mentee downloads the current version and marks it done; the mentor sees it", async ({ browser }) => {
    test.setTimeout(180_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    const materials = y.getByRole("region", { name: "Materials" });
    await expect(materials).toContainText("Your mentor can see when you open and complete materials.");
    await expect(materials).toContainText(guide);
    await expect(materials).toContainText(video);

    const downloading = y.waitForEvent("download");
    await materials.getByRole("button", { name: `Open: ${guide}` }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toBe("cv-guide-2.pdf");
    expect(readFileSync(await download.path()).equals(second)).toBe(true);

    await y.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    await materials.getByRole("button", { name: `Mark done: ${guide}` }).click();
    await expect(materials.getByText("Marked done.")).toBeVisible();
    await expect(materials.getByRole("button", { name: `Not done yet: ${guide}` })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship page (mentee, materials)");
    expect(await smallTargets(y)).toEqual([]);
    await y.context().close();

    const m = await signedIn(browser, mentor);
    await m.setViewportSize(MOBILE);
    await m.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    const shared = m.getByRole("region", { name: "Materials" }).getByRole("listitem").filter({ hasText: guide });
    await expect(shared).toContainText(/Done /);
    await expect(m.getByRole("region", { name: "Materials" }).getByRole("listitem").filter({ hasText: video })).toContainText("Not opened yet");
    await expectNoSeriousA11yIssues(m, "mentorship page (mentor, materials)");
    expect(await smallTargets(m)).toEqual([]);
    await m.screenshot({ path: path.join(EVIDENCE, "mentor-materials.png"), fullPage: true });
    await m.context().close();
  });

  test("the mentee adds evidence to a milestone and the mentor sees it", async ({ browser }) => {
    test.setTimeout(120_000);
    const y = await signedIn(browser, mentee);
    await y.setViewportSize(MOBILE);
    await y.goto(`/app/mentorship/m/${mentorship}`);
    await y.waitForLoadState("networkidle");
    await y.getByRole("button", { name: `Add evidence: ${milestoneTitle}` }).click();
    const form = y.getByRole("form", { name: `Add evidence to ${milestoneTitle}` });
    await form.getByRole("radio", { name: "A web link" }).check();
    await form.getByRole("textbox", { name: "Label" }).fill(evidence);
    await form.getByRole("textbox", { name: "Link (starting with https://)" }).fill("https://jobs.example.org/acme");
    await form.getByRole("button", { name: "Save evidence" }).click();
    await expect(y.getByText("Evidence added.")).toBeVisible();
    await expect(y.getByRole("button", { name: `Remove evidence: ${evidence}` })).toBeVisible();
    await expectNoSeriousA11yIssues(y, "mentorship page (mentee, evidence)");
    expect(await smallTargets(y)).toEqual([]);
    await y.context().close();

    const m = await signedIn(browser, mentor);
    await m.goto(`/app/mentorship/m/${mentorship}`);
    await expect(m.getByText(`${evidence} · Link · added by the mentee`)).toBeVisible();
    await expect(m.getByRole("button", { name: `Open evidence: ${evidence}` })).toBeVisible();
    await expect(m.getByRole("button", { name: `Remove evidence: ${evidence}` })).toHaveCount(0);
    await m.context().close();
  });

  test("the mentor withdraws a share and the mentee loses access", async ({ browser }) => {
    test.setTimeout(120_000);
    const m = await signedIn(browser, mentor);
    await m.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    const materials = m.getByRole("region", { name: "Materials" });
    await materials.getByRole("button", { name: `Withdraw: ${guide}` }).click();
    await expect(materials.getByText("Share withdrawn.")).toBeVisible();
    await m.context().close();

    const y = await signedIn(browser, mentee);
    await y.goto(`/app/mentorship/m/${mentorship}?tab=materials`);
    const row = y.getByRole("region", { name: "Materials" }).getByRole("listitem").filter({ hasText: guide });
    await expect(row).toContainText("No longer available");
    await expect(row.getByRole("button")).toHaveCount(0);
    const work = (await (await apiCall(y, "GET", `${API}/mentorship/mentorships/${mentorship}`)).json()).data;
    const share = work.materials.find((s: { title: string }) => s.title === guide).id;
    expect((await apiCall(y, "POST", `${API}/mentorship/material-shares/${share}/download`)).status()).toBe(404);
    await y.screenshot({ path: path.join(EVIDENCE, "mentee-withdrawn.png"), fullPage: true });
    expect(mentorName).not.toBe("");
    await y.context().close();
  });
});
