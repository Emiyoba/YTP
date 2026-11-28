import { artisan, E2E_DOMAIN } from "./support";

/** Deletes every account created by end-to-end runs (reserved test domain only). */
export default async function globalTeardown() {
  const out = artisan([
    "tinker",
    "--execute",
    `$n = \\App\\Models\\User::where('email', 'like', '%@${E2E_DOMAIN}')->get()->each->delete()->count(); echo "deleted {$n}\\n";`,
  ]);
  console.log(`[e2e teardown] ${out.trim().split("\n").pop()}`);
}
