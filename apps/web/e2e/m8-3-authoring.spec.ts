import { mkdirSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, loadState, login, registerVerifiedUser } from "./support";

/**
 * M8.3 acceptance in the browser (M8_3_PLAN §4.5, D-228), group G8: a Training Partner writes a course (page
 * fields, a module, a lesson, one item of each kind with the file scanned by the real ClamAV), reorders and
 * previews it; an organisation's Learning manager writes a course and assigns an instructor, who reads it only;
 * staff add a video host. Axe at 1,280 and 390 px, 44 px targets and no sideways scrolling.
 */
const EVIDENCE = process.env.E2E_EVIDENCE_DIR ?? path.join(tmpdir(), "ytp-e2e-evidence", "m8-3");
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

test.describe.serial("M8.3: course authoring", () => {
  let trainer: Account;
  let owner: Account;
  let instructor: Account;
  let orgId = "";
  const stamp = Date.now().toString(36);
  const orgName = `Chipata Skills Hub ${stamp}`;
  const courseTitle = `Bookkeeping for market traders ${stamp}`;
  const orgCourseTitle = `Customer care basics ${stamp}`;

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(360_000);
    const made: Record<string, Account> = {};
    for (const label of ["m83trainer", "m83owner", "m83instructor", "m83reviewer"]) {
      const page = await (await browser.newContext()).newPage();
      made[label] = await registerVerifiedUser(page, label, ["client"]);
      await page.context().close();
    }
    ({ m83trainer: trainer, m83owner: owner, m83instructor: instructor } = made);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    for (const [account, roles] of [
      [trainer, ["client", "training_partner"]],
      [owner, ["client", "employer"]],
      [instructor, ["client", "employer"]],
      [made.m83reviewer, ["client", "iaz_staff"]],
    ] as const) {
      const list = await (await apiCall(su, "GET", `${API}/admin/users?search=${encodeURIComponent(account.email)}`)).json();
      expect((await apiCall(su, "PUT", `${API}/admin/users/${list.data[0].id}/roles`, { roles })).status()).toBe(200);
    }

    const t = await signedIn(browser, trainer, /\/app\//);
    expect((await apiCall(t, "POST", `${API}/learning/provider`, { public_name: `Banda Training ${stamp}` })).status()).toBe(201);
    await t.context().close();

    // A verified organisation (documents checked by the real ClamAV), approved as a learning provider.
    const o = await signedIn(browser, owner, /\/app\//);
    orgId = (await (await apiCall(o, "POST", `${API}/employer/organisations`, { name: orgName, type: "company", contact_email: owner.email, town: "Chipata" })).json()).data.id;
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
      representative_name: "M83 Owner", representative_position: "Director", declaration: true,
    })).json()).data.request.id;
    const staff = await signedIn(browser, made.m83reviewer, /\/app\//);
    expect((await apiCall(staff, "POST", `${API}/admin/organisations/${orgId}/verification/decision`, {
      request_id: requestId, decision: "verified", reason: "Documents match the registers.",
    })).status()).toBe(200);
    await staff.context().close();

    const learning = `${API}/employer/organisations/${orgId}/learning`;
    const members = async () => (await (await apiCall(o, "GET", `${learning}/keys`)).json()).data as { member_id: string; email: string }[];
    const ownerMember = (await members()).find((m) => m.email === owner.email)!.member_id;
    expect((await apiCall(o, "PUT", `${learning}/keys/${ownerMember}`, { keys: ["learning.manager"] })).status()).toBe(200);
    expect((await apiCall(o, "POST", `${learning}/provider-request`, { public_name: `Chipata Skills Academy ${stamp}` })).status()).toBe(200);
    const providerId = (await (await apiCall(o, "GET", learning)).json()).data.provider.id;
    expect((await apiCall(su, "POST", `${API}/admin/learning/providers/${providerId}/approve`)).status()).toBe(200);
    await su.context().close();

    // A colleague joins and gets the Instructor permission.
    expect((await apiCall(o, "POST", `${API}/employer/organisations/${orgId}/invitations`, { email: instructor.email, role: "recruiter" })).status()).toBeLessThan(300);
    const i = await signedIn(browser, instructor, /\/app\//);
    const invitation = (await (await apiCall(i, "GET", `${API}/me/organisation-invitations`)).json()).data[0].id;
    expect((await apiCall(i, "POST", `${API}/me/organisation-invitations/${invitation}/accept`)).status()).toBeLessThan(300);
    await i.context().close();
    const instructorMember = (await members()).find((m) => m.email === instructor.email)!.member_id;
    expect((await apiCall(o, "PUT", `${learning}/keys/${instructorMember}`, { keys: ["learning.instructor"] })).status()).toBe(200);
    await o.context().close();
  });

  test("a trainer writes a course: page, structure, every kind of item, order and preview", async ({ browser }) => {
    test.setTimeout(240_000);
    const page = await signedIn(browser, trainer, /\/app\//);
    await page.goto("/app/partner");
    await page.getByRole("navigation", { name: /Training Partner workspace/ }).filter({ visible: true }).getByRole("link", { name: "Courses" }).click();
    await expect(page.getByRole("heading", { level: 1, name: "Courses" })).toBeVisible();
    const start = page.getByRole("form", { name: "Start a new course" });
    await start.getByRole("textbox", { name: "Course title" }).fill(courseTitle);
    await start.getByRole("button", { name: "Create the course" }).click();
    await expect(page.getByRole("heading", { level: 1, name: courseTitle })).toBeVisible();
    const base = page.url().split("?")[0];

    // The course page.
    const details = page.getByRole("form", { name: "Course page details" });
    await details.getByRole("textbox", { name: "Summary" }).fill("Keep simple books for a market stall and see your profit each month.");
    await details.getByRole("textbox", { name: "What learners will learn" }).fill("Record sales and costs\nWork out monthly profit");
    await details.getByRole("combobox", { name: "Category" }).selectOption({ label: "Finance basics" });
    await details.getByRole("combobox", { name: "Level" }).selectOption("beginner");
    await details.getByRole("combobox", { name: "Language" }).selectOption("nya");
    await details.getByRole("spinbutton", { name: "Estimated hours" }).fill("2.5");
    await details.getByRole("radio", { name: "Record of completion" }).check();
    // M8.8 (L2): "Certificate of completion" is open; it needs a final quiz before the course can be sent.
    await expect(details.getByRole("radio", { name: "Certificate of completion (needs a final quiz)" })).toBeEnabled();
    await details.getByRole("button", { name: "Save course page" }).click();
    await expect(details.getByText("Course page saved.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Course page");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-course-page.png"), fullPage: true });
    await checkPhone(page, "Course page");

    // The structure.
    await page.getByRole("navigation", { name: "Parts of this course" }).getByRole("link", { name: "Structure" }).click();
    await page.getByRole("button", { name: "Add a module" }).click();
    let form = page.getByRole("form", { name: "New module" });
    await form.getByRole("textbox", { name: "Title" }).fill("Getting started");
    await form.getByRole("button", { name: "Add module" }).click();
    await page.getByRole("button", { name: "Add a lesson to Getting started" }).click();
    form = page.getByRole("form", { name: "New lesson in Getting started" });
    await form.getByRole("textbox", { name: "Title" }).fill("Why keep books");
    await form.getByRole("button", { name: "Add lesson" }).click();
    await expect(page.getByRole("heading", { name: "Lesson 1: Why keep books" })).toBeVisible();

    const addItem = async (kind: string, fill: (f: ReturnType<Page["getByRole"]>) => Promise<void>) => {
      await page.getByRole("combobox", { name: "Add an item to Why keep books" }).selectOption({ label: kind });
      const f = page.getByRole("form", { name: `New ${kind.toLowerCase()} in Why keep books` });
      await fill(f);
      await f.getByRole("button", { name: "Add item" }).click();
      await expect(f).toHaveCount(0);
    };
    await addItem("Text", async (f) => {
      await f.getByRole("textbox", { name: "Item title" }).fill("Welcome");
      await f.getByRole("textbox", { name: "Text" }).fill("Books show where money goes.\n\n- Keep every receipt\n- Write sales daily");
    });
    await addItem("File", async (f) => {
      await f.getByRole("textbox", { name: "Item title" }).fill("Cash book template");
      await f.getByLabel("File", { exact: true }).setInputFiles({ name: "cash-book.pdf", mimeType: "application/pdf", buffer: pdf("cash book") });
      await f.getByRole("radio", { name: "Downloadable" }).check();
    });
    await addItem("Video link", async (f) => {
      await f.getByRole("textbox", { name: "Item title" }).fill("A cash book tour");
      await f.getByRole("textbox", { name: "Video address" }).fill("https://www.youtube.com/watch?v=dQw4w9WgXcQ");
      await f.getByRole("textbox", { name: "Summary of the video" }).fill("A five-minute tour of a simple cash book, page by page.");
    });
    await addItem("Website link", async (f) => {
      await f.getByRole("textbox", { name: "Item title" }).fill("Turnover tax");
      await f.getByRole("textbox", { name: "Website address" }).fill("https://www.zra.org.zm/");
      await f.getByRole("checkbox", { name: "Learners must complete this item" }).uncheck();
    });
    const items = page.getByRole("list", { name: "Items of Why keep books" });
    await expect(items.getByRole("article")).toHaveCount(4);
    await expect(items.getByRole("link", { name: "Watch on YouTube (opens another website)" })).toHaveAttribute("href", "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ");

    // The real ClamAV clears the file; then it opens.
    await expect(async () => {
      await page.reload();
      await expect(page.getByRole("button", { name: "Open cash-book.pdf" })).toBeVisible({ timeout: 2_000 });
    }).toPass({ timeout: 120_000, intervals: [3_000] });

    // Reorder: the link moves above the video.
    await page.getByRole("button", { name: "Move item Turnover tax up" }).click();
    await expect(page.getByText("Order saved.")).toBeVisible();
    await expect(page.getByRole("list", { name: "Items of Why keep books" }).getByRole("article").nth(2)).toHaveAccessibleName("Website link: Turnover tax");
    await expectNoSeriousA11yIssues(page, "Course structure");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-course-structure.png"), fullPage: true });
    await checkPhone(page, "Course structure");

    // Rights and preview.
    await page.goto(`${base}?tab=rights`);
    const rights = page.getByRole("form", { name: "Rights declaration" });
    await rights.getByRole("checkbox", { name: /material is ours/ }).check();
    await rights.getByRole("button", { name: "Save the declaration" }).click();
    await expect(rights.getByText("Rights declaration saved.")).toBeVisible();
    await page.goto(`${base}?tab=preview`);
    await expect(page.getByText("Preview: learners can't see this yet.", { exact: false })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Module 1: Getting started" })).toBeVisible();
    await expect(page.getByText("Keep every receipt")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Course preview");
    await page.screenshot({ path: path.join(EVIDENCE, "1280-course-preview.png"), fullPage: true });
    await checkPhone(page, "Course preview");
    await page.context().close();
  });

  test("an organisation's Learning manager writes a course and assigns an instructor, who only reads it", async ({ browser }) => {
    test.setTimeout(180_000);
    const o = await signedIn(browser, owner, /\/app\//);
    await o.goto(`/app/employer/organisations/${orgId}/learning`);
    await o.getByRole("link", { name: "Open the organisation's courses" }).click();
    const start = o.getByRole("form", { name: "Start a new course" });
    await start.getByRole("textbox", { name: "Course title" }).fill(orgCourseTitle);
    await start.getByRole("button", { name: "Create the course" }).click();
    await expect(o.getByRole("heading", { level: 1, name: orgCourseTitle })).toBeVisible();
    const base = o.url().split("?")[0];
    await o.getByRole("navigation", { name: "Parts of this course" }).getByRole("link", { name: "Instructors" }).click();
    const instructors = o.getByRole("form", { name: "Course instructors" });
    await instructors.getByRole("checkbox", { name: /^M83instructor/ }).check();
    await instructors.getByRole("button", { name: "Save instructors" }).click();
    await expect(o.getByText("Instructors saved.")).toBeVisible();
    await expectNoSeriousA11yIssues(o, "Course instructors");
    await checkPhone(o, "Course instructors");
    await o.context().close();

    const i = await signedIn(browser, instructor, /\/app\//);
    await i.goto(base);
    await expect(i.getByText("You can read this course because you are one of its instructors.")).toBeVisible();
    await expect(i.getByRole("form", { name: "Course page details" }).getByRole("textbox", { name: "Course title" })).toBeDisabled();
    await expect(i.getByRole("button", { name: "Save course page" })).toHaveCount(0);
    await i.goto(`${base}?tab=instructors`);
    await i.getByRole("button", { name: "Show my name" }).click();
    await expect(i.getByText("Your name is shown as an instructor.")).toBeVisible();
    await i.context().close();
  });

  test("staff add a video host", async ({ browser }) => {
    test.setTimeout(120_000);
    const su = await signedIn(browser, loadState().admin, /\/app\/admin$/);
    await su.goto("/app/admin/learning/video-hosts");
    const list = su.getByRole("list", { name: "Video hosts" });
    await expect(list.getByText("YouTube", { exact: true })).toBeVisible();
    const add = su.getByRole("form", { name: "Add a video host" });
    await add.getByRole("textbox", { name: "Site name" }).fill(`Zambia Learning TV ${stamp}`);
    await add.getByRole("textbox", { name: "Web addresses it uses" }).fill(`tv-${stamp}.example.org`);
    await add.getByRole("button", { name: "Add the host" }).click();
    await expect(list.getByText(`Zambia Learning TV ${stamp}`, { exact: true })).toBeVisible();
    await su.getByRole("button", { name: `Switch off Zambia Learning TV ${stamp}` }).click();
    await expect(su.getByRole("button", { name: `Switch on Zambia Learning TV ${stamp}` })).toBeVisible();
    await expectNoSeriousA11yIssues(su, "Video hosts");
    await checkPhone(su, "Video hosts");
    await su.context().close();
  });
});
