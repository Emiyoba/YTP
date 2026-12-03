import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { crc32 } from "node:zlib";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Page } from "@playwright/test";

import { API, login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 7 acceptance in the browser (M2_PLAN §1f, D-033, D-041, D-090, D-094): a youth builds a CV
 * from their profile, previews it, saves versions, downloads the PDF, edits the profile and saves again,
 * and the earlier version stays exactly as it was; an uploaded DOCX becomes a version only after the
 * real ClamAV check; macro documents are refused; nobody else can reach a CV.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage7");
mkdirSync(EVIDENCE, { recursive: true });
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const CHECK_TIMEOUT = 150_000;

/** A minimal Word document built in memory (stored zip entries). `macro` adds a VBA project entry. */
function docx(macro = false): Buffer {
  const entries: [string, string][] = [
    ["[Content_Types].xml", '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>'],
    ["_rels/.rels", '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>'],
    ["word/document.xml", '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Chanda Mwale CV</w:t></w:r></w:p></w:body></w:document>'],
  ];
  if (macro) entries.push(["word/vbaProject.bin", "not a real macro"]);
  const locals: Buffer[] = [];
  const centrals: Buffer[] = [];
  let offset = 0;
  for (const [name, text] of entries) {
    const data = Buffer.from(text);
    const fileName = Buffer.from(name);
    const crc = crc32(data);
    const local = Buffer.alloc(30);
    local.writeUInt32LE(0x04034b50, 0);
    local.writeUInt16LE(20, 4);
    local.writeUInt32LE(crc, 14);
    local.writeUInt32LE(data.length, 18);
    local.writeUInt32LE(data.length, 22);
    local.writeUInt16LE(fileName.length, 26);
    const central = Buffer.alloc(46);
    central.writeUInt32LE(0x02014b50, 0);
    central.writeUInt16LE(20, 4);
    central.writeUInt16LE(20, 6);
    central.writeUInt32LE(crc, 16);
    central.writeUInt32LE(data.length, 20);
    central.writeUInt32LE(data.length, 24);
    central.writeUInt16LE(fileName.length, 28);
    central.writeUInt32LE(offset, 42);
    locals.push(local, fileName, data);
    centrals.push(central, fileName);
    offset += local.length + fileName.length + data.length;
  }
  const centralDir = Buffer.concat(centrals);
  const end = Buffer.alloc(22);
  end.writeUInt32LE(0x06054b50, 0);
  end.writeUInt16LE(entries.length, 8);
  end.writeUInt16LE(entries.length, 10);
  end.writeUInt32LE(centralDir.length, 12);
  end.writeUInt32LE(offset, 16);
  return Buffer.concat([...locals, centralDir, end]);
}

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

async function signIn(page: Page, user: { email: string; password: string }) {
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\/talent$/);
}

async function xsrf(page: Page): Promise<Record<string, string>> {
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

async function newSignedIn(browser: Browser, user: { email: string; password: string }): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await signIn(page, user);
  return page;
}

test.describe.serial("M2 Stage 7: CVs", () => {
  let youth: { email: string; password: string };
  let other: { email: string; password: string };
  let cvPath = "";

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(180_000);
    for (const label of ["cvyouth", "cvother"] as const) {
      const page = await (await browser.newContext()).newPage();
      const user = await registerVerifiedUser(page, label, ["youth"]);
      if (label === "cvyouth") youth = user;
      else other = user;
      await page.context().close();
    }
  });

  test("build a CV from the profile, preview it, save it and download the PDF", async ({ page }) => {
    test.setTimeout(180_000);
    await signIn(page, youth);
    // A small profile: two experience records.
    await page.goto("/app/talent/profile/experience");
    for (const [title, organisation, start] of [["IT intern", "ZESCO", "2024-01"], ["Network assistant", "Airtel", "2024-07"]]) {
      const res = await page.request.post(`${API}/me/talent/experiences`, {
        headers: await xsrf(page),
        data: { type: "internship", title, organisation, start_date: start, end_date: "2024-12", is_current: false },
      });
      expect(res.status()).toBe(201);
    }

    await page.goto("/app/talent/cvs");
    await expect(page.getByRole("heading", { level: 1, name: "My CVs" })).toBeVisible();
    await expect(page.getByText("No CVs yet")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "My CVs (empty)");
    await page.getByRole("button", { name: "Create a CV from my profile" }).click();
    await page.getByLabel("Title").fill("Network jobs");
    await page.getByRole("radio", { name: /Modern/ }).check();
    await page.getByRole("button", { name: "Create CV" }).click();
    await expect(page).toHaveURL(/\/app\/talent\/cvs\/[0-9a-f-]{36}$/);
    cvPath = new URL(page.url()).pathname;

    const preview = page.getByRole("article", { name: "CV preview" });
    await expect(preview.getByText("IT intern, ZESCO")).toBeVisible();
    await expect(preview.getByText("Network assistant, Airtel")).toBeVisible();
    await page.getByRole("checkbox", { name: "Show my email address" }).check();
    await page.getByLabel(/Phone number/).fill("+260 97 1234567");
    await page.getByRole("button", { name: "Save changes" }).click();
    await expect(preview.getByText(youth.email, { exact: false })).toBeVisible();
    await expectNoSeriousA11yIssues(page, "CV editor");

    await page.getByRole("button", { name: "Save as new version" }).click();
    await expect(page.getByText("Version 1 saved. It will not change when you edit your profile.")).toBeVisible();
    await page.getByRole("button", { name: "Make version 1 my primary CV" }).click();
    await expect(page.getByText("Version 1 is now your primary CV.")).toBeVisible();

    const downloading = page.waitForEvent("download");
    await page.getByRole("button", { name: "Download version 1" }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toBe("Network jobs (version 1).pdf");
    expect(readFileSync(await download.path()).subarray(0, 5).toString()).toBe("%PDF-");
    await page.screenshot({ path: path.join(EVIDENCE, "cv-editor.png"), fullPage: true });
  });

  test("editing the profile and saving again leaves version 1 exactly as it was", async ({ page }) => {
    await signIn(page, youth);
    const cvId = cvPath.split("/").pop()!;
    const before = await page.request.get(`${API}/me/cvs/${cvId}/versions/1`, { headers: SPA });
    expect(before.status()).toBe(200);
    const v1 = ((await before.json()) as { data: { content: unknown } }).data.content;

    const list = (await (await page.request.get(`${API}/me/talent/experiences`, { headers: SPA })).json()) as { data: { id: string; title: string }[] };
    const intern = list.data.find((e) => e.title === "IT intern")!;
    const patch = await page.request.patch(`${API}/me/talent/experiences/${intern.id}`, {
      headers: await xsrf(page),
      data: { type: "internship", title: "Senior IT intern", organisation: "ZESCO", start_date: "2024-01", end_date: "2024-12", is_current: false },
    });
    expect(patch.status()).toBe(200);

    await page.goto(cvPath);
    await expect(page.getByRole("article", { name: "CV preview" }).getByText("Senior IT intern, ZESCO")).toBeVisible();
    await page.waitForLoadState("networkidle"); // the editor's scripts must be ready before the click
    await page.getByRole("button", { name: "Save as new version" }).click();
    await expect(page.getByText("Version 2 saved. It will not change when you edit your profile.")).toBeVisible();

    const after = (await (await page.request.get(`${API}/me/cvs/${cvId}/versions/1`, { headers: SPA })).json()) as { data: { content: unknown } };
    expect(after.data.content).toEqual(v1);
    expect(JSON.stringify(v1)).toContain("IT intern");
    expect(JSON.stringify(v1)).not.toContain("Senior IT intern");
    const v2 = (await (await page.request.get(`${API}/me/cvs/${cvId}/versions/2`, { headers: SPA })).json()) as { data: { content: unknown } };
    expect(JSON.stringify(v2.data.content)).toContain("Senior IT intern");
  });

  test("referees are optional: added with permission, shown on the CV or as available on request", async ({ page }) => {
    await signIn(page, youth);
    await page.goto("/app/talent/profile/referees");
    await expect(page.getByText("No referees added")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Referees (empty)");
    await page.getByRole("button", { name: "Add referee" }).click();
    await page.getByLabel("Full name").fill("Mrs Mutale Banda");
    await page.getByLabel("Job title (optional)").fill("Head of IT");
    await page.getByLabel("Organisation (optional)").fill("ZESCO");
    await page.getByLabel("Email address").fill("m.banda@example.org");
    await page.getByRole("button", { name: "Save referee" }).click();
    await expect(page.getByText("Confirm that this person agreed to be your referee and to their details being shared.")).toBeVisible();
    await page.getByRole("checkbox", { name: /agreed to be my referee/ }).check();
    await page.getByRole("button", { name: "Save referee" }).click();
    await expect(page.getByRole("list", { name: "Your referees" }).getByText("Mrs Mutale Banda")).toBeVisible();

    await page.goto(cvPath);
    const preview = page.getByRole("article", { name: "CV preview" });
    await expect(preview.getByText("Mrs Mutale Banda")).toBeVisible();
    await page.getByRole("checkbox", { name: /References available on request/ }).check();
    await page.getByRole("button", { name: "Save changes" }).click();
    await expect(preview.getByText("References available on request.")).toBeVisible();
    await expect(preview.getByText("Mrs Mutale Banda")).toHaveCount(0);
  });

  test("an uploaded Word CV becomes a version after its check; a macro document is refused", async ({ page }) => {
    test.setTimeout(240_000);
    await signIn(page, youth);
    await page.goto("/app/talent/cvs");
    await page.getByRole("button", { name: "Upload a CV" }).click();
    await page.getByLabel("Title").fill("Macro test");
    await page.getByLabel(/File \(PDF or Word DOCX/).setInputFiles({ name: "macro.docx", mimeType: "application/octet-stream", buffer: docx(true) });
    await page.getByRole("button", { name: "Upload CV" }).click();
    await expect(page.getByText("Choose a PDF or Word (DOCX) file without macros. The file's contents must match its type.")).toBeVisible();

    await page.getByLabel(/File \(PDF or Word DOCX/).setInputFiles({ name: "Chanda CV.docx", mimeType: "application/octet-stream", buffer: docx() });
    await page.getByLabel("Title").fill("My Word CV");
    await page.getByRole("button", { name: "Upload CV" }).click();
    await expect(page.getByText(/My Word CV was uploaded/)).toBeVisible();
    await page.getByRole("button", { name: "Open My Word CV" }).click();
    await expect(page.getByText("Version 1")).toBeVisible({ timeout: CHECK_TIMEOUT });

    const downloading = page.waitForEvent("download");
    await page.getByRole("button", { name: "Download version 1" }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toBe("Chanda CV.docx");
    expect(readFileSync(await download.path()).equals(docx())).toBe(true);
  });

  test("another user cannot see, download or change the CV", async ({ page, browser }) => {
    await signIn(page, youth);
    const cvId = cvPath.split("/").pop()!;
    const link = await page.request.post(`${API}/me/cvs/${cvId}/versions/1/download`, { headers: await xsrf(page) });
    const { url } = ((await link.json()) as { data: { url: string } }).data;

    const intruder = await newSignedIn(browser, other);
    expect((await intruder.request.get(`${API}/me/cvs/${cvId}`, { headers: SPA })).status()).toBe(404);
    expect((await intruder.request.get(url, { headers: SPA })).status()).toBe(404);
    expect((await intruder.request.delete(`${API}/me/cvs/${cvId}`, { headers: await xsrf(intruder) })).status()).toBe(404);
    await intruder.goto(cvPath);
    await expect(intruder.getByRole("heading", { name: /not found|could not be found/i })).toBeVisible();
    await intruder.context().close();
  });

  test("My CVs works at 390 px without horizontal scrolling", async ({ page }) => {
    await signIn(page, youth);
    await page.setViewportSize({ width: 390, height: 844 });
    for (const target of ["/app/talent/cvs", cvPath]) {
      await page.goto(target);
      await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    }
    const save = page.getByRole("button", { name: "Save as new version" });
    await expect(save).toBeVisible(); // the editor streams in after the heading
    // Measured again until stable: the editor can re-render just after it appears.
    await expect.poll(async () => (await save.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    await page.screenshot({ path: path.join(EVIDENCE, "cv-editor-390.png"), fullPage: true });
  });
});
