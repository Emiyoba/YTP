import { execFileSync } from "node:child_process";
import { readFileSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";

import { expect, type Page } from "@playwright/test";

export const API = process.env.E2E_API_URL ?? "http://localhost:8000/api/v1";
export const MAILPIT = process.env.E2E_MAILPIT_URL ?? "http://localhost:8025";
export const E2E_DOMAIN = "e2e.ytp.test";
const REPO_ROOT = path.resolve(__dirname, "../../..");
const STATE_FILE = path.join(tmpdir(), "ytp-e2e-state.json");

export type E2EState = { runId: string; admin: { email: string; password: string } };

export function saveState(state: E2EState) {
  writeFileSync(STATE_FILE, JSON.stringify(state));
}

export function loadState(): E2EState {
  return JSON.parse(readFileSync(STATE_FILE, "utf8")) as E2EState;
}

export function email(label: string): string {
  return `${label}-${loadState().runId}@${E2E_DOMAIN}`;
}

/** Runs `php artisan ...` in the api container (stdin optional). */
export function artisan(args: string[], input?: string): string {
  return execFileSync("docker", ["compose", "exec", "-T", "api", "php", "artisan", ...args], {
    cwd: REPO_ROOT,
    input,
    encoding: "utf8",
    stdio: ["pipe", "pipe", "pipe"],
  });
}

type MailSummary = { ID: string; Subject: string };

/** Waits for the newest email to `to` whose subject matches, returns its first link to the web app. */
export async function linkFromEmail(to: string, subject: RegExp, path: string): Promise<string> {
  const deadline = Date.now() + 30_000;
  while (Date.now() < deadline) {
    const search = await fetch(`${MAILPIT}/api/v1/search?query=${encodeURIComponent(`to:"${to}"`)}`);
    const { messages } = (await search.json()) as { messages: MailSummary[] };
    const message = messages.find((m) => subject.test(m.Subject));
    if (message) {
      const full = (await (await fetch(`${MAILPIT}/api/v1/message/${message.ID}`)).json()) as { Text: string };
      const match = full.Text.match(new RegExp(`http://localhost:3000${path.replace(/[/?]/g, "\\$&")}[^\\s)\\]]+`));
      if (match) return match[0];
    }
    await new Promise((r) => setTimeout(r, 1000));
  }
  throw new Error(`No email "${subject}" for ${to} within 30s (is the queue worker running?)`);
}

export async function login(page: Page, address: string, password: string) {
  await page.goto("/login");
  await page.getByLabel("Email address").fill(address);
  await page.getByLabel("Password").fill(password);
  await page.getByRole("button", { name: "Log in" }).click();
}

export async function logout(page: Page) {
  await page.getByRole("button", { name: "Log out" }).click();
  await expect(page).toHaveURL(/\/login$/);
}
