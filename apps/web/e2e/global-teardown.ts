import { artisan, E2E_DOMAIN, loadState } from "./support";

/**
 * Deletes every account created by end-to-end runs (reserved test domain
 * "@e2e.ytp.test" only) through the account deletion service
 * (`ytp:delete-e2e-accounts`, D-078/D-080), then the catalogue rows THIS run
 * created (Stage 4.2). Those rows are named "E2E … <runId>"; matching the
 * unique run id as well means existing catalogue entries (for example a real
 * "E2E testing" skill) are never touched.
 */
export default async function globalTeardown() {
  if (E2E_DOMAIN !== "e2e.ytp.test") throw new Error(`Unexpected E2E domain "${E2E_DOMAIN}"; account cleanup skipped.`);
  const out = artisan(["ytp:delete-e2e-accounts"]);
  console.log(`[e2e teardown] ${out.trim().split("\n").pop()}`);

  const { runId } = loadState();
  if (!/^[a-z0-9]{8,}$/.test(runId)) throw new Error(`Unexpected run id "${runId}"; catalogue cleanup skipped.`);
  const marker = `'E2E %${runId}%'`;
  const catalogue = artisan([
    "tinker",
    "--execute",
    [
      `$t = \\App\\Modules\\Talent\\Models\\CatalogueTerm::where('sample', 'like', ${marker})->delete();`,
      `$a = \\App\\Modules\\Talent\\Models\\SkillAlias::where('alias', 'like', ${marker})->delete();`,
      `$s = \\App\\Modules\\Talent\\Models\\Skill::where('name', 'like', ${marker})->whereDoesntHave('aliases')->get()->each->delete()->count();`,
      'echo "catalogue rows removed: {$t} terms, {$a} aliases, {$s} skills\\n";',
    ].join(" "),
  ]);
  console.log(`[e2e teardown] ${catalogue.trim().split("\n").pop()}`);
}
