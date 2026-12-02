import { execFileSync } from "node:child_process";
import { mkdirSync, readFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Browser, type Locator, type Page } from "@playwright/test";

import { API, artisan, login, registerVerifiedUser } from "./support";

/**
 * M2 Stage 6 acceptance in the browser (M2_PLAN §1e, D-038 to D-040, D-088):
 * real uploads through nginx to the API, the private bucket (ytp-private-e2e),
 * the queue worker and ClamAV. Nothing is usable until clean; owner-only access;
 * evidence links; deletion; a scanner outage fails closed; account deletion.
 */
const EVIDENCE = path.join(tmpdir(), "ytp-e2e-evidence", "m2-stage6");
mkdirSync(EVIDENCE, { recursive: true });
const REPO_ROOT = path.resolve(__dirname, "../../..");
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const CHECK_TIMEOUT = 150_000; // queue pick-up plus ClamAV

const pdf = (text: string) =>
  Buffer.from(`%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% ${text}\ntrailer<</Root 1 0 R>>\n%%EOF\n`);
const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==", "base64");
const JPG = Buffer.from(
  "/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=",
  "base64",
);
/** The EICAR test string inside a PDF object, assembled in memory so no file on disk trips host antivirus. */
const eicarPdf = () => {
  const eicar = ["X5O!P%@AP[4\\PZX54(P^)7CC)7}$", "EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*"].join("");
  return Buffer.from(`%PDF-1.4\n1 0 obj\n<< /Length 68 >>\nstream\n${eicar}\nendstream\nendobj\n%%EOF\n`);
};

async function expectNoSeriousA11yIssues(page: Page, name: string) {
  const results = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]).analyze();
  const serious = results.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(
    serious.map((v) => `${v.id} (${v.impact}): ${v.help} → ${v.nodes.map((n) => n.target.join(" ")).join(" | ")}`),
    `Accessibility problems on ${name}`,
  ).toEqual([]);
}

async function upload(page: Page, name: string, buffer: Buffer, mimeType = "application/octet-stream") {
  // The page is server-rendered first: wait until its scripts have loaded and attached their handlers,
  // or a file chosen too early is ignored (a test timing race, not a product behaviour).
  await page.waitForLoadState("networkidle");
  await page.locator("#document-file").setInputFiles({ name, mimeType, buffer });
}

function card(page: Page, name: string): Locator {
  return page.getByRole("list", { name: "Your documents" }).getByRole("listitem").filter({ hasText: name });
}

/** The signed-in user's documents, read through the API with the page's session. */
async function documentsOf(page: Page): Promise<{ id: string; name: string; status: string }[]> {
  const res = await page.request.get(`${API}/me/documents`, { headers: SPA });
  expect(res.status()).toBe(200);
  return ((await res.json()) as { data: { id: string; name: string; status: string }[] }).data;
}

async function xsrf(page: Page): Promise<Record<string, string>> {
  const token = (await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "";
  return { ...SPA, "X-XSRF-TOKEN": decodeURIComponent(token) };
}

function compose(args: string[]): string {
  return execFileSync("docker", ["compose", ...args], { cwd: REPO_ROOT, encoding: "utf8", stdio: ["pipe", "pipe", "pipe"] });
}

async function waitForClamav() {
  const deadline = Date.now() + 240_000;
  while (Date.now() < deadline) {
    if (compose(["ps", "--format", "{{.Service}}|{{.Health}}"]).includes("clamav|healthy")) return;
    await new Promise((r) => setTimeout(r, 5000));
  }
  throw new Error("ClamAV did not become healthy within 4 minutes");
}

/** Signs in and waits until the workspace has loaded. */
async function signIn(page: Page, user: { email: string; password: string }) {
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\/talent$/);
}

async function newSignedIn(browser: Browser, user: { email: string; password: string }): Promise<Page> {
  const page = await (await browser.newContext()).newPage();
  await login(page, user.email, user.password);
  await expect(page).toHaveURL(/\/app\/talent$/);
  return page;
}

test.describe.serial("M2 Stage 6: private documents", () => {
  let youth: { email: string; password: string };
  let other: { email: string; password: string };

  test.beforeAll(async ({ browser }) => {
    test.setTimeout(180_000);
    // A fresh browser per account: registering signs the new user in.
    for (const label of ["docyouth", "docother"] as const) {
      const page = await (await browser.newContext()).newPage();
      const user = await registerVerifiedUser(page, label, ["youth"]);
      if (label === "docyouth") youth = user;
      else other = user;
      await page.context().close();
    }
  });

  test("the Documents tab is private, accessible and usable at 390 px", async ({ page }) => {
    await signIn(page, youth);
    await page.goto("/app/talent/profile/documents");
    await expect(page.getByRole("heading", { name: "Documents", level: 2 })).toBeVisible();
    await expect(page.getByText("No documents yet")).toBeVisible();
    await expect(page.getByText("Your documents are private. Only you can see or download them.")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Documents (empty)");

    await page.setViewportSize({ width: 390, height: 844 });
    const button = page.getByRole("button", { name: "Choose a file to upload" });
    await expect(button).toBeVisible();
    const box = await button.boundingBox();
    expect(box?.height ?? 0).toBeGreaterThanOrEqual(44);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "documents-empty-390.png"), fullPage: true });
  });

  test("clean PDF, JPG and PNG files are checked, then downloadable by the owner", async ({ page }) => {
    test.setTimeout(300_000);
    await signIn(page, youth);
    await page.goto("/app/talent/profile/documents");

    const content = pdf("Grade 12 certificate");
    await upload(page, "Grade 12 certificate.pdf", content);
    await expect(page.getByText("Grade 12 certificate.pdf was uploaded. It is being checked for security.")).toBeVisible();
    await expect(card(page, "Grade 12 certificate.pdf").getByText("Checking for security…")).toBeVisible();
    await expect(card(page, "Grade 12 certificate.pdf").getByRole("button", { name: /Download/ })).toHaveCount(0);
    await upload(page, "photo.png", PNG);
    await upload(page, "scan.jpg", JPG);

    for (const name of ["Grade 12 certificate.pdf", "photo.png", "scan.jpg"]) {
      await expect(card(page, name).getByText("Ready", { exact: true })).toBeVisible({ timeout: CHECK_TIMEOUT });
    }
    await expect(page.getByRole("status", { name: "Document status updates" })).toContainText("Ready");
    await expectNoSeriousA11yIssues(page, "Documents (with files)");

    const downloading = page.waitForEvent("download");
    await card(page, "Grade 12 certificate.pdf").getByRole("button", { name: "Download Grade 12 certificate.pdf" }).click();
    const download = await downloading;
    expect(download.suggestedFilename()).toBe("Grade 12 certificate.pdf");
    expect(readFileSync(await download.path()).equals(content)).toBe(true);
    await page.screenshot({ path: path.join(EVIDENCE, "documents-ready.png"), fullPage: true });
  });

  test("unsupported, disguised and oversized files are refused", async ({ page }) => {
    await signIn(page, youth);
    await page.goto("/app/talent/profile/documents");

    await upload(page, "letter.docx", Buffer.from("PK\u0003\u0004 not a pdf"));
    await expect(page.getByText("Choose a PDF, JPG or PNG file.", { exact: true })).toBeVisible();
    await upload(page, "setup.pdf", Buffer.concat([Buffer.from("MZ\u0090\u0000"), Buffer.alloc(60), Buffer.from("This program cannot be run in DOS mode.")]));
    await expect(page.getByText("Choose a PDF, JPG or PNG file. The file's contents must match its type.")).toBeVisible();
    await upload(page, "big.pdf", Buffer.concat([pdf("big"), Buffer.alloc(5 * 1024 * 1024)]));
    await expect(page.getByText("The file must be 5 MB or smaller.")).toBeVisible();
    await expect(card(page, "setup.pdf")).toHaveCount(0);

    // nginx refuses large bodies on the upload route before the API sees them.
    const res = await page.request.post(`${API}/me/documents`, {
      headers: await xsrf(page),
      multipart: { file: { name: "huge.pdf", mimeType: "application/pdf", buffer: Buffer.alloc(7 * 1024 * 1024) } },
    });
    expect(res.status()).toBe(413);
  });

  test("an infected file is removed and never downloadable", async ({ page }) => {
    test.setTimeout(240_000);
    await signIn(page, youth);
    await page.goto("/app/talent/profile/documents");
    await upload(page, "eicar.pdf", eicarPdf());
    await expect(card(page, "eicar.pdf").getByText("Removed", { exact: true })).toBeVisible({ timeout: CHECK_TIMEOUT });
    await expect(card(page, "eicar.pdf").getByText("This file failed the security check and was removed.")).toBeVisible();
    await expect(card(page, "eicar.pdf").getByRole("button", { name: /Download/ })).toHaveCount(0);

    const infected = (await documentsOf(page)).find((d) => d.name === "eicar.pdf")!;
    const res = await page.request.post(`${API}/me/documents/${infected.id}/download`, { headers: await xsrf(page) });
    expect(res.status()).toBe(404);
  });

  test("another user can neither download nor see the owner's documents, and links need the session", async ({ page, browser }) => {
    await signIn(page, youth);
    await expect(page).toHaveURL(/\/app\/talent$/);
    const mine = (await documentsOf(page)).find((d) => d.name === "Grade 12 certificate.pdf")!;
    const link = await page.request.post(`${API}/me/documents/${mine.id}/download`, { headers: await xsrf(page) });
    expect(link.status()).toBe(200);
    const { url } = ((await link.json()) as { data: { url: string } }).data;

    const intruder = await newSignedIn(browser, other);
    expect((await documentsOf(intruder)).map((d) => d.id)).not.toContain(mine.id);
    expect((await intruder.request.get(url, { headers: SPA })).status()).toBe(404);
    expect((await intruder.request.post(`${API}/me/documents/${mine.id}/download`, { headers: await xsrf(intruder) })).status()).toBe(404);
    expect((await intruder.request.delete(`${API}/me/documents/${mine.id}`, { headers: await xsrf(intruder) })).status()).toBe(404);
    await intruder.context().close();

    // Without any session the link is refused; a tampered link is refused even with the session.
    const anonymous = await (await browser.newContext()).newPage();
    expect((await anonymous.request.get(url, { headers: SPA })).status()).toBe(401);
    await anonymous.context().close();
    expect((await page.request.get(url.replace("signature=", "signature=0"), { headers: SPA })).status()).toBe(403);
  });

  test("a clean document is attached as evidence, cannot be deleted while in use, then is detached and deleted", async ({ page }) => {
    await signIn(page, youth);
    await page.goto("/app/talent/profile/education");
    await page.getByRole("button", { name: "Add education" }).click();
    await page.getByLabel("Level").selectOption({ label: "Bachelor's degree" });
    await page.getByLabel("Qualification or award").fill("BSc Agriculture");
    await page.getByLabel("Institution").fill("University of Zambia");
    await page.getByRole("radio", { name: "Completed" }).check();
    await page.getByLabel("Start month").fill("2019-01");
    await page.getByLabel("End month").fill("2022-12");
    await page.getByRole("button", { name: "Save education" }).click();
    await expect(page.getByRole("heading", { name: /BSc Agriculture/ })).toBeVisible();

    await page.getByRole("button", { name: /Attach a document to/ }).click();
    const select = page.getByLabel("Document to attach");
    await expect(select).toBeVisible();
    await expect(select.locator("option", { hasText: "eicar.pdf" })).toHaveCount(0);
    await select.selectOption({ label: "photo.png" });
    await page.getByRole("button", { name: "Attach", exact: true }).click();
    await expect(page.getByRole("region", { name: /Supporting documents for/ }).getByText("photo.png")).toBeVisible();
    await expectNoSeriousA11yIssues(page, "Education with supporting documents");

    await page.goto("/app/talent/profile/documents");
    await expect(card(page, "photo.png").getByText("Attached to 1 record")).toBeVisible();
    await card(page, "photo.png").getByRole("button", { name: "Delete photo.png" }).click();
    await page.getByRole("group", { name: "Confirm deleting photo.png" }).getByRole("button", { name: "Delete" }).click();
    await expect(card(page, "photo.png").getByText(/Remove it from these records first\. Attached to: Education\./)).toBeVisible();

    await page.goto("/app/talent/profile/education");
    await page.getByRole("button", { name: /^Remove photo\.png from/ }).click();
    await expect(page.getByRole("region", { name: /Supporting documents for/ }).getByText("None attached.")).toBeVisible();
    await page.goto("/app/talent/profile/documents");
    await card(page, "photo.png").getByRole("button", { name: "Delete photo.png" }).click();
    await page.getByRole("group", { name: "Confirm deleting photo.png" }).getByRole("button", { name: "Delete" }).click();
    await expect(page.getByText("photo.png was deleted.")).toBeVisible();
    await expect(card(page, "photo.png")).toHaveCount(0);
  });

  test("with the scanner stopped, an upload stays unusable (fails closed)", async ({ page }) => {
    test.setTimeout(420_000);
    await signIn(page, youth);
    await page.goto("/app/talent/profile/documents");
    compose(["stop", "clamav"]);
    try {
      await upload(page, "while-down.pdf", pdf("scanner stopped"));
      await expect(card(page, "while-down.pdf").getByText("Checking for security…")).toBeVisible();
      // The first attempt fails at once; it is retried later and is never usable meanwhile.
      await page.waitForTimeout(35_000); // past the 30-second scanner-status cache
      await page.reload();
      await expect(page.getByText(/Security checks are delayed/)).toBeVisible();
      await expect(card(page, "while-down.pdf").getByText(/Checking for security…|Could not be checked/)).toBeVisible();
      await expect(card(page, "while-down.pdf").getByRole("button", { name: /Download/ })).toHaveCount(0);
      const doc = (await documentsOf(page)).find((d) => d.name === "while-down.pdf")!;
      expect(doc.status).not.toBe("clean");
      expect((await page.request.post(`${API}/me/documents/${doc.id}/download`, { headers: await xsrf(page) })).status()).toBe(409);
      await page.screenshot({ path: path.join(EVIDENCE, "documents-scanner-down.png"), fullPage: true });
    } finally {
      compose(["start", "clamav"]);
      await waitForClamav();
    }
  });

  test("account deletion keeps tombstones without personal data and removes the stored files", async ({ page }) => {
    await signIn(page, other);
    await page.goto("/app/talent/profile/documents");
    await upload(page, "other-private.pdf", pdf("other"));
    await expect(card(page, "other-private.pdf")).toBeVisible();
    const id = (await documentsOf(page)).find((d) => d.name === "other-private.pdf")!.id;
    await page.context().clearCookies();

    const out = artisan(
      ["tinker", "--execute", [
        `$u = \\App\\Models\\User::where('email', '${other.email}')->firstOrFail();`,
        `$d = \\App\\Modules\\Documents\\Models\\Document::findOrFail('${id}'); $key = $d->storage_key;`,
        "app(\\App\\Modules\\Identity\\Services\\AccountDeletionService::class)->delete($u);",
        `$t = \\App\\Modules\\Documents\\Models\\Document::findOrFail('${id}');`,
        "echo json_encode(['user' => $t->user_id, 'name' => $t->original_name, 'key' => $t->storage_key, 'deleted' => $t->deleted_at !== null, 'file' => \\Illuminate\\Support\\Facades\\Storage::disk(config('documents.disk'))->exists($key), 'bucket' => config('filesystems.disks.s3-private.bucket')]);",
      ].join(" ")],
    );
    const result = JSON.parse(out.trim().split("\n").pop()!) as Record<string, unknown>;
    expect(result).toEqual({ user: null, name: null, key: null, deleted: true, file: false, bucket: "ytp-private-e2e" });
  });
});
