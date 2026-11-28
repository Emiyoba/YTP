import { tmpdir } from "node:os";
import path from "node:path";

import { defineConfig, devices } from "@playwright/test";

// Chromium is installed inside node_modules (on the project drive), not in the
// user profile: PLAYWRIGHT_BROWSERS_PATH=0 npx playwright install chromium
process.env.PLAYWRIGHT_BROWSERS_PATH ??= "0";

/**
 * End-to-end tests against the running local Docker stack
 * (`docker compose up -d`). They use real email delivery through Mailpit.
 *
 * Accounts created here use the reserved domain e2e.ytp.test and are deleted
 * in global teardown (their audit-log entries remain: the log is append-only).
 *
 *   npm run e2e          (from apps/web, stack running)
 */
export default defineConfig({
  testDir: "./e2e",
  // Outside apps/web: the dev server watches that folder and would recompile.
  outputDir: path.join(tmpdir(), "ytp-e2e-results"),
  fullyParallel: false,
  workers: 1, // shared accounts and API rate limits: run in order
  retries: 0,
  timeout: 60_000,
  expect: { timeout: 30_000 }, // the dev server compiles pages on first visit
  reporter: [["list"]],
  globalSetup: "./e2e/global-setup.ts",
  globalTeardown: "./e2e/global-teardown.ts",
  use: {
    baseURL: process.env.E2E_BASE_URL ?? "http://localhost:3000",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  projects: [{ name: "chromium", use: { ...devices["Desktop Chrome"] } }],
});
