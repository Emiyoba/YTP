import { expect, test } from "@playwright/test";

import { login, registerVerifiedUser } from "./support";

/**
 * The signed-in state shows everywhere and changes cleanly (owner's report, 2026-12-03): public
 * pages show the same account details as the app; signing out and back in within one tab never
 * brings back a page rendered for the previous state.
 */
test.describe.serial("Session header", () => {
  let user: { email: string; password: string };

  test.beforeAll(async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    user = await registerVerifiedUser(page, "sessionyouth", ["youth"]);
    await page.context().close();
  });

  test("public pages show the signed-in person, and Log in only to visitors", async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    await page.goto("/opportunities");
    const account = page.getByRole("banner").getByRole("navigation", { name: "Account" });
    await expect(account.getByRole("link", { name: "Log in" })).toBeVisible();

    await login(page, user.email, user.password);
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.goto("/opportunities");
    await expect(account.getByRole("link", { name: "My workspace" })).toBeVisible();
    await expect(account.getByRole("button", { name: "Log out" })).toBeEnabled();
    await expect(account.getByRole("link", { name: "Log in" })).toHaveCount(0);
    await account.getByRole("link", { name: "My workspace" }).click();
    await expect(page).toHaveURL(/\/app\/talent$/);
    await page.context().close();
  });

  test("signing out and back in within one tab shows the right state each time", async ({ browser }) => {
    const page = await (await browser.newContext()).newPage();
    await login(page, user.email, user.password);
    await expect(page).toHaveURL(/\/app\/talent$/);

    await page.getByRole("banner").getByRole("button", { name: "Log out" }).click();
    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole("button", { name: "Log in" })).toBeEnabled();
    await expect(page.getByRole("banner").getByRole("link", { name: "Log in" })).toBeVisible();

    // Same tab, no manual refresh: the form is ready and the app opens signed in.
    await page.getByLabel("Email address").fill(user.email);
    await page.getByLabel("Password").fill(user.password);
    await page.getByRole("button", { name: "Log in" }).click();
    await expect(page).toHaveURL(/\/app\/talent$/);
    await expect(page.getByRole("banner").getByRole("button", { name: "Log out" })).toBeEnabled();
    await page.goto("/opportunities");
    await expect(page.getByRole("banner").getByRole("link", { name: "My workspace" })).toBeVisible();

    await page.getByRole("banner").getByRole("button", { name: "Log out" }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.goto("/opportunities");
    await expect(page.getByRole("banner").getByRole("link", { name: "Log in" })).toBeVisible();
    await page.context().close();
  });
});
