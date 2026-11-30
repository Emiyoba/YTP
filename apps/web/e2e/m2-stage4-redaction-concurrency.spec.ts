import { randomBytes } from "node:crypto";

import { expect, test, type APIResponse, type Browser, type Page } from "@playwright/test";

import { artisan, E2E_DOMAIN, loadState, login } from "./support";

/**
 * Checkpoint 4.3 P8 concurrency harness for two-person redaction (D-081 item
 * 12). Genuine simultaneous requests from separately signed-in sessions go
 * through nginx and separate PHP-FPM workers, so each request holds its own
 * PostgreSQL connection. Every race must resolve to exactly one winner, with
 * the loser refused (409), no server error and consistent final state.
 *
 * Fixtures are built with the moderation services in the isolated database
 * only (global setup refuses any other database); redaction requests cannot
 * be deleted, which is why this never runs on ytp or ytp_test.
 */
const API = "http://localhost:8000/api/v1";
const SPA = { Accept: "application/json", Referer: "http://localhost:3000/" };
const ROUNDS = 3;

type Session = { page: Page; xsrf: string };
type Person = { email: string; password: string };

async function session(browser: Browser, who: Person): Promise<Session> {
  const page = await (await browser.newContext()).newPage();
  await login(page, who.email, who.password);
  await expect(page).toHaveURL(/\/app\/admin$/);
  await page.request.get("http://localhost:8000/sanctum/csrf-cookie", { headers: SPA });
  const xsrf = decodeURIComponent((await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "");
  return { page, xsrf };
}

const post = (s: Session, path: string, data: unknown): Promise<APIResponse> =>
  s.page.request.post(`${API}${path}`, { headers: { ...SPA, "X-XSRF-TOKEN": s.xsrf }, data });

/** Fires both requests at the same moment and returns their statuses, sorted. */
async function race(a: () => Promise<APIResponse>, b: () => Promise<APIResponse>): Promise<number[]> {
  const [ra, rb] = await Promise.all([a(), b()]);
  return [ra.status(), rb.status()].sort();
}

function tinker(code: string): string {
  return artisan(["tinker", "--execute", code]);
}

function superAdmin(label: string): Person {
  const person = { email: `${label}-${loadState().runId}@${E2E_DOMAIN}`, password: `e2e-${randomBytes(12).toString("hex")}` };
  artisan(["ytp:create-super-admin"], ["E2E", label, person.email, person.password, person.password, ""].join("\n"));
  return person;
}

test.describe.serial("Checkpoint 4.3 P8: redaction under genuine concurrency", () => {
  let requester: Session; // iaz_admin: requests and cancels
  let second: Session; // super_admin: competing requester
  let approverC: Session; // super_admin
  let approverD: Session; // super_admin
  let fixtureActorEmail: string;
  let counter = 0;
  const appeals: string[] = [];

  /** A decided (upheld) appeal from a fresh test youth, ready for redaction. */
  function decidedAppeal(): string {
    const { runId } = loadState();
    counter += 1;
    const term = `e2e race ${runId} ${counter}`;
    const youth = `raceyouth${counter}-${runId}@${E2E_DOMAIN}`;
    const out = tinker(
      [
        `$actor = \\App\\Models\\User::where('email', '${fixtureActorEmail}')->firstOrFail();`,
        `app(\\App\\Modules\\Talent\\Moderation\\Services\\ContentRestrictions::class)->restrict($actor, 'skill', '${term}', 'abusive', null, false);`,
        `$u = \\App\\Models\\User::factory()->withRoles('youth')->create(['email' => '${youth}', 'first_name' => 'Race', 'last_name' => 'Youth']);`,
        `$s = new \\App\\Modules\\Talent\\Models\\TalentSkill(['custom_name' => '${term}', 'proficiency' => 'advanced']); $s->forceFill(['user_id' => $u->id])->save();`,
        `$svc = app(\\App\\Modules\\Talent\\Moderation\\Services\\ModerationAppeals::class);`,
        `$a = $svc->submit($u, $s, null); $svc->uphold($actor, $a, null, null);`,
        `echo 'appeal='.$a->id.PHP_EOL;`,
      ].join(" "),
    );
    const id = /appeal=([0-9a-f-]{36})/.exec(out)?.[1];
    if (!id) throw new Error(`Fixture failed: ${out}`);
    appeals.push(id);
    return id;
  }

  async function pendingRequest(appeal: string): Promise<string> {
    const res = await post(requester, `/admin/moderation/appeals/${appeal}/redaction-requests`, {
      redaction_reason: "operational_requirement",
      request_rationale: "Concurrency harness request.",
    });
    expect(res.status()).toBe(201);
    return (await res.json()).data.id as string;
  }

  test.beforeAll(async ({ browser }) => {
    const { runId } = loadState();
    const b = superAdmin("racesecond");
    const c = superAdmin("raceapproverc");
    const d = superAdmin("raceapproverd");
    fixtureActorEmail = b.email;
    const mod: Person = { email: `racemoderator-${runId}@${E2E_DOMAIN}`, password: `e2e-${randomBytes(12).toString("hex")}` };
    tinker(
      `\\App\\Models\\User::factory()->withRoles('iaz_admin')->create(['email' => '${mod.email}', 'first_name' => 'Race', 'last_name' => 'Moderator', 'password' => \\Illuminate\\Support\\Facades\\Hash::make('${mod.password}')]);`,
    );
    requester = await session(browser, mod);
    second = await session(browser, b);
    approverC = await session(browser, c);
    approverD = await session(browser, d);
  });

  test.afterAll(async () => {
    for (const s of [requester, second, approverC, approverD]) await s?.page.context().close();
  });

  test("two moderators request redaction of the same review at once: exactly one request", async () => {
    for (let i = 0; i < ROUNDS; i++) {
      const appeal = decidedAppeal();
      const body = { redaction_reason: "legal_requirement", request_rationale: "Concurrent request in the harness." };
      const statuses = await race(
        () => post(requester, `/admin/moderation/appeals/${appeal}/redaction-requests`, body),
        () => post(second, `/admin/moderation/appeals/${appeal}/redaction-requests`, body),
      );
      expect(statuses, `round ${i + 1}`).toEqual([201, 409]);
    }
  });

  test("approve and reject race: exactly one decision", async () => {
    for (let i = 0; i < ROUNDS; i++) {
      const id = await pendingRequest(decidedAppeal());
      const statuses = await race(
        () => post(approverC, `/admin/moderation/redaction-requests/${id}/approve`, { rationale: "Approved in the concurrency harness." }),
        () => post(approverD, `/admin/moderation/redaction-requests/${id}/reject`, { rationale: "Rejected in the concurrency harness." }),
      );
      expect(statuses, `round ${i + 1}`).toEqual([200, 409]);
    }
  });

  test("two approvers at once: exactly one approval", async () => {
    for (let i = 0; i < ROUNDS; i++) {
      const id = await pendingRequest(decidedAppeal());
      const statuses = await race(
        () => post(approverC, `/admin/moderation/redaction-requests/${id}/approve`, { rationale: "First approver in the harness." }),
        () => post(approverD, `/admin/moderation/redaction-requests/${id}/approve`, { rationale: "Second approver in the harness." }),
      );
      expect(statuses, `round ${i + 1}`).toEqual([200, 409]);
    }
  });

  test("the requester cancels while an approver approves: exactly one outcome", async () => {
    for (let i = 0; i < ROUNDS; i++) {
      const id = await pendingRequest(decidedAppeal());
      const statuses = await race(
        () => post(requester, `/admin/moderation/redaction-requests/${id}/cancel`, {}),
        () => post(approverC, `/admin/moderation/redaction-requests/${id}/approve`, { rationale: "Approving while it is cancelled." }),
      );
      expect(statuses, `round ${i + 1}`).toEqual([200, 409]);
    }
  });

  test("final state is consistent for every review the harness touched", async () => {
    const list = appeals.map((id) => `'${id}'`).join(",");
    const out = tinker(
      [
        `$ids = [${list}];`,
        `$bad = [];`,
        `foreach ($ids as $id) {`,
        `  $a = \\App\\Modules\\Talent\\Moderation\\Models\\ModerationAppeal::findOrFail($id);`,
        `  $r = \\App\\Modules\\Talent\\Moderation\\Models\\ModerationRedactionRequest::where('appeal_id', $id)->get();`,
        `  $approved = $r->where('status', 'approved')->count();`,
        `  if ($r->where('status', 'pending')->count() > 1) $bad[] = "$id: more than one pending";`,
        `  if ($approved > 1) $bad[] = "$id: more than one approval";`,
        `  if (($approved === 1) !== ($a->redacted_at !== null)) $bad[] = "$id: redaction state does not match the approval";`,
        `  if (($a->redacted_at !== null) && $a->wording !== null) $bad[] = "$id: wording kept after redaction";`,
        `  foreach ($r as $x) if ($x->decided_by !== null && $x->decided_by === $x->requested_by) $bad[] = "$id: decided by the requester";`,
        `}`,
        `echo 'checked='.count($ids).' problems='.json_encode($bad).PHP_EOL;`,
      ].join(" "),
    );
    expect(out).toContain(`checked=${ROUNDS * 4} problems=[]`);
  });
});
