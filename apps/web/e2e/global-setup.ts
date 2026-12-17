import { randomBytes } from "node:crypto";

import { API, artisan, E2E_DOMAIN, saveState } from "./support";

const WEB = process.env.E2E_BASE_URL ?? "http://localhost:3000";

/** Checks the stack is up and creates a run-specific super administrator. */
export default async function globalSetup() {
  const health = await fetch(`${API}/health`).catch(() => null);
  if (!health || health.status !== 200) {
    throw new Error(`The API is not healthy at ${API}/health. Start the stack: docker compose up -d`);
  }

  // Never against the development database (D-082): only the isolated run
  // (infrastructure/scripts/run-e2e-isolated.ps1) sets E2E_EXPECT_DATABASE.
  const expected = process.env.E2E_EXPECT_DATABASE;
  const connected = /db=([a-z0-9_]+)/.exec(artisan(["tinker", "--execute", 'echo "db=".DB::connection()->getDatabaseName().PHP_EOL;']))?.[1];
  if (!expected || expected === "ytp" || connected !== expected) {
    throw new Error(
      `End-to-end tests run only against an isolated database (connected: "${connected ?? "unknown"}"). ` +
        "Use infrastructure/scripts/run-e2e-isolated.ps1.",
    );
  }

  const runId = `${Date.now().toString(36)}${randomBytes(2).toString("hex")}`;
  const admin = { email: `admin-${runId}@${E2E_DOMAIN}`, password: `e2e-${randomBytes(12).toString("hex")}` };

  // The real, interactive command, answered through stdin (no test backdoor).
  artisan(["ytp:create-super-admin"], ["E2E", "Administrator", admin.email, admin.password, admin.password, ""].join("\n"));

  saveState({ runId, admin });

  // Warm up the dev server so first-visit compilation does not eat test time.
  // A placeholder cookie gets past proxy.ts; the server then rejects it.
  const pages = ["/", "/login", "/register", "/forgot-password", "/reset-password", "/verify-email", "/verify-email/confirm",
    "/app", "/app/talent", "/app/employer", "/app/client", "/app/mentor", "/app/account", "/app/admin", "/app/admin/users",
    "/app/admin/users/00000000-0000-0000-0000-000000000000", "/app/admin/audit",
    // M8.2: the learning provider pages.
    "/app/partner", "/app/admin/learning/providers", "/app/admin/learning/categories",
    // M8.3: course authoring.
    "/app/partner/courses", "/app/partner/courses/00000000-0000-0000-0000-000000000000", "/app/admin/learning/video-hosts",
    // M8.4: course reviews.
    "/app/admin/learning/reviews", "/app/admin/learning/reviews/00000000-0000-0000-0000-000000000000",
    // M8.5: the Learning Centre catalogue.
    "/learning", "/learning/warm-up-course", "/app/learning", "/app/learning/warm-up-course",
    // M8.6: My learning and the learning view.
    "/app/learning/my", "/app/learning/my/00000000-0000-0000-0000-000000000000",
    // M8.7: the quiz page.
    "/app/learning/my/00000000-0000-0000-0000-000000000000/quiz/00000000-0000-0000-0000-000000000000",
    // U5: the Mentor workspace pages, so their first visit in a test is not a compile.
    "/app/mentor/requests", "/app/mentor/programmes", "/app/mentor/sessions", "/app/mentor/library", "/app/mentor/modules",
    "/app/mentor/profile", "/app/mentor/booking", "/app/mentor/organisations", "/app/mentor/feedback",
    // U6a: the mentee pages, in the Talent workspace and the mentorship area.
    ...["", "/find", "/organisations", "/requests", "/mentorships", "/privacy"].flatMap((p) => [`/app/talent/mentorship${p}`, `/app/mentorship${p}`])];
  for (const page of pages) {
    await fetch(`${WEB}${page}`, { headers: { Cookie: "ytp_session=warm-up" }, redirect: "manual" }).catch(() => null);
  }
}
