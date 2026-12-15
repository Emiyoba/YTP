import { expect, test } from "@playwright/test";

import { email, linkFromEmail, loadState, login, logout } from "./support";

/**
 * The agreed M1 journey, in a real browser against the real stack:
 * entry page → register (Youth now, Mentor applied for) → confirm email (via
 * Mailpit) → Talent workspace only while the application is pending → IAZ
 * approves → switch workspace → blocked from admin → IAZ admin manages the
 * account → suspension takes effect → password reset.
 */
test.describe.serial("M1 user journey", () => {
  const youth = { email: "", password: "correct horse battery staple" };

  test.beforeAll(() => {
    youth.email = email("youth");
  });

  test("home page offers a job search, the site links and a way in (U8)", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByRole("heading", { level: 1 })).toHaveText("Your Talent. Your Opportunities. Your Future.");
    await expect(page.getByRole("main").getByRole("link", { name: "Log in" })).toBeVisible();
    await expect(page.getByRole("main").getByRole("link", { name: "Create an account" })).toBeVisible();
    await expect(page.getByRole("search", { name: "Find opportunities" })).toBeVisible();
    await expect(page.getByRole("banner").getByRole("navigation", { name: "Site" }).getByRole("link", { name: "Opportunities" })).toBeVisible();
  });

  test("protected pages send guests to log in", async ({ page }) => {
    await page.goto("/app/talent");
    await expect(page).toHaveURL(/\/login\?next=%2Fapp%2Ftalent$/);
  });

  test("register as Youth and apply for Mentor, confirm the email, land in the Talent workspace", async ({ page }) => {
    await page.goto("/register");
    await page.getByLabel("First name").fill("Chanda");
    await page.getByLabel("Last name").fill("E2E");
    await page.getByLabel("Email address").fill(youth.email);
    await page.getByLabel("Password", { exact: true }).fill(youth.password);
    await page.getByLabel("Confirm password").fill(youth.password);
    await page.getByLabel(/^Mentor/).check(); // an application, not access
    await page.getByRole("button", { name: "Create account" }).click();

    await expect(page).toHaveURL(/\/verify-email$/);
    await expect(page.getByText(youth.email)).toBeVisible();

    // Unverified: workspaces stay closed.
    await page.goto("/app/talent");
    await expect(page).toHaveURL(/\/verify-email$/);

    const link = await linkFromEmail(youth.email, /Confirm your Youth Talent Portal email/, "/verify-email/confirm?");
    await page.goto(link);
    await expect(page.getByText("Your email address is confirmed.")).toBeVisible();
    await page.getByRole("link", { name: "Continue" }).click();

    await expect(page).toHaveURL(/\/app\/talent$/);
    await expect(page.getByRole("heading", { name: "Talent workspace" })).toBeVisible();
    await expect(page.getByText("Welcome, Chanda.", { exact: false })).toBeVisible();
  });

  test("a pending Mentor application grants nothing", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await expect(page.getByRole("button", { name: /^Switch workspace/ })).toHaveCount(0); // one workspace only

    await page.goto("/app/mentor");
    await expect(page.getByRole("alert").filter({ hasText: "You do not have access" })).toBeVisible();

    const me = await page.request.get("http://localhost:8000/api/v1/me", {
      headers: { Accept: "application/json", Referer: "http://localhost:3000/" },
    });
    const body = (await me.json()) as { user: { permissions: string[]; workspaces: { slug: string }[] } };
    expect(body.user.permissions).toEqual(["talent.profile.manage", "workspace.talent.access"]); // no mentor permission
    expect(body.user.workspaces.map((w) => w.slug)).toEqual(["talent"]);

    await page.goto("/app/account");
    await expect(page.getByText("Mentor", { exact: true })).toBeVisible();
    await expect(page.getByText("Waiting for YTP review")).toBeVisible();
  });

  test("a YTP super admin approves the Mentor application", async ({ page }) => {
    const { admin } = loadState();
    await login(page, admin.email, admin.password);
    await expect(page).toHaveURL(/\/app\/admin$/);
    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /^Role applications/ }).click();

    const review = page.getByRole("form", { name: "Review Mentor request from Chanda E2E" });
    await review.getByLabel(/Note to the applicant/).fill("Experience confirmed");
    await review.getByRole("button", { name: "Approve" }).click();
    await expect(page.getByText("Approved. The role is now active.")).toBeVisible();

    await page.goto("/app/admin/audit?action=admin.role_request");
    await expect(page.getByRole("cell", { name: "admin.role_request_approved" }).first()).toBeVisible();
  });

  test("switches between authorised workspaces and remembers the choice", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/talent$/);

    await page.getByRole("button", { name: "Switch workspace, now Talent" }).click(); // a menu since U2
    await expect(page.getByRole("menu").getByRole("menuitemradio")).toHaveText(["Talent", "Mentor"]);
    await page.getByRole("menuitemradio", { name: "Mentor" }).click();
    await expect(page).toHaveURL(/\/app\/mentor$/);
    await expect(page.getByRole("heading", { name: "Mentor workspace" })).toBeVisible();

    await logout(page);
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\/mentor$/); // remembered server-side
  });

  test("cannot open workspaces or admin data it has no role for", async ({ page }) => {
    await login(page, youth.email, youth.password);
    await expect(page).toHaveURL(/\/app\//);

    for (const path of ["/app/admin", "/app/admin/users", "/app/employer"]) {
      await page.goto(path);
      await expect(page.getByRole("alert").filter({ hasText: "You do not have access" })).toBeVisible();
    }

    // The API itself refuses, whatever the UI does.
    const res = await page.request.get("http://localhost:8000/api/v1/admin/users", {
      headers: { Accept: "application/json", Referer: "http://localhost:3000/" },
    });
    expect(res.status()).toBe(403);
  });

  test("YTP super admin grants a role, suspends and reactivates the account", async ({ page, browser }) => {
    const { admin } = loadState();
    await login(page, admin.email, admin.password);
    await expect(page).toHaveURL(/\/app\/admin$/);

    await page.getByRole("region", { name: "Administration tools" }).getByRole("link", { name: /^Users/ }).click();
    await page.getByLabel("Name or email").fill(youth.email);
    await page.getByRole("button", { name: "Search" }).click();
    await page.getByRole("link", { name: "Chanda E2E" }).click();

    // Grant Employer.
    await page.getByRole("checkbox", { name: /Employer/ }).check();
    await page.getByRole("button", { name: "Save roles" }).click();
    await expect(page.getByText("Roles updated.")).toBeVisible();
    await expect(page.getByRole("checkbox", { name: /Employer/ })).toBeChecked();

    // The youth, signed in elsewhere, is suspended and loses access immediately.
    const other = await browser.newContext();
    const youthPage = await other.newPage();
    // The header's unread count loads once the page is interactive. Let it finish first: the API tells
    // only the first request after a suspension why (M3.10 header; the count would get the reason).
    const unreadLoaded = youthPage.waitForResponse((r) => r.url().includes("/me/notifications/unread"));
    await login(youthPage, youth.email, youth.password);
    await expect(youthPage).toHaveURL(/\/app\//);
    await unreadLoaded;

    await page.getByLabel(/Reason/).fill("E2E suspension check");
    await page.getByRole("button", { name: "Suspend account" }).click();
    await expect(page.getByText(/The account is suspended/)).toBeVisible();

    await youthPage.goto("/app/talent");
    await expect(youthPage).toHaveURL(/\/login\?reason=suspended$/);
    await login(youthPage, youth.email, youth.password);
    await expect(youthPage.getByRole("alert").filter({ hasText: "This account is suspended" })).toBeVisible();

    await page.getByRole("button", { name: "Reactivate account" }).click();
    await expect(page.getByText("The account is active again.")).toBeVisible();
    await login(youthPage, youth.email, youth.password);
    await expect(youthPage).toHaveURL(/\/app\//);
    await youthPage.getByRole("button", { name: /^Switch workspace/ }).click();
    await expect(youthPage.getByRole("menu").getByRole("menuitemradio")).toHaveText([
      "Talent",
      "Employer",
      "Mentor",
    ]);
    await other.close();

    // Everything above is in the audit log.
    await page.goto("/app/admin/audit?action=admin.");
    for (const action of ["admin.user_reactivated", "admin.user_suspended", "admin.roles_changed"]) {
      await expect(page.getByRole("cell", { name: action }).first()).toBeVisible();
    }
  });

  test("resets a forgotten password through the emailed link", async ({ page }) => {
    await page.goto("/forgot-password");
    await page.getByLabel("Email address").fill(youth.email);
    await page.getByRole("button", { name: "Send reset link" }).click();
    await expect(page.getByText(/If an account exists for that email address/)).toBeVisible();

    const link = await linkFromEmail(youth.email, /Reset your Youth Talent Portal password/, "/reset-password?");
    await page.goto(link);
    const newPassword = "a completely new passphrase";
    await page.getByLabel("New password", { exact: true }).fill(newPassword);
    await page.getByLabel("Confirm new password").fill(newPassword);
    await page.getByRole("button", { name: "Save new password" }).click();
    await expect(page).toHaveURL(/\/login\?reset=1$/);

    await login(page, youth.email, youth.password);
    await expect(page.getByRole("alert").filter({ hasText: "These credentials do not match our records." })).toBeVisible();
    await login(page, youth.email, newPassword);
    await expect(page).toHaveURL(/\/app\//);
  });
});
