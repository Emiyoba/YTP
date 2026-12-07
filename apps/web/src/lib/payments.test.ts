import { describe, expect, it } from "vitest";

import type { SessionUser } from "@/lib/auth/types";
import { CREDIT_TYPE_LABELS, STATUS_LABELS, newIdempotencyKey, paymentsEnabled, signedCredits, statusTone, walletPath } from "@/lib/payments";
import { talentNav, talentNavFor } from "@/lib/talent-nav";

const user = (features?: { payments: boolean }) => ({ features }) as unknown as SessionUser;

describe("payments (M4.6, D-122)", () => {
  it("shows the wallet only when the API says the payment features are on", () => {
    expect(paymentsEnabled(user({ payments: true }))).toBe(true);
    expect(paymentsEnabled(user({ payments: false }))).toBe(false);
    expect(paymentsEnabled(user())).toBe(false);
  });

  it("adds Credits and payments just before Account Settings, only when on", () => {
    expect(talentNavFor(false)).toBe(talentNav);
    const on = talentNavFor(true).map((i) => i.label);
    expect(on).toHaveLength(talentNav.length + 1);
    expect(on.slice(-2)).toEqual(["Credits and payments", "Account Settings"]);
  });

  it("labels every status and credit type in plain words, success only for a confirmed payment", () => {
    expect(STATUS_LABELS.pending).toBe("Being verified");
    expect(STATUS_LABELS.succeeded).toBe("Successful");
    expect(statusTone("succeeded")).toBe("success");
    expect(statusTone("pending")).toBe("info");
    for (const s of ["failed", "cancelled", "expired"] as const) expect(statusTone(s)).toBe("error");
    expect(Object.keys(CREDIT_TYPE_LABELS).sort()).toEqual(["adjustment", "award", "purchase", "refund", "reversal", "use"]);
  });

  it("shows credits with a sign and makes a fresh request key each time", () => {
    expect(signedCredits(50)).toBe("+50");
    expect(signedCredits(-10)).toBe("−10");
    const a = newIdempotencyKey();
    expect(a).toMatch(/^buy-[0-9a-f]{32}$/);
    expect(newIdempotencyKey()).not.toBe(a);
    expect(walletPath("employer")).toBe("/app/employer/wallet");
  });
});
