import { describe, expect, it } from "vitest";

import type { SessionUser } from "@/lib/auth/types";
import { bigChangeWarning, describePriceRequest, formatMinor, maySeePrices, outsideLimits, toMinor, type PriceLimits, type PriceRequest } from "@/lib/finance";

const limits: PriceLimits = { ZMW: { min: 100, max: 10000000, display: "K1.00 to K100,000.00" }, USD: { min: 50, max: 500000, display: "US$0.50 to US$5,000.00" } };

describe("packages and prices (M4.8, D-124)", () => {
  it("reads typed amounts into minor units without floating point", () => {
    expect(toMinor("60")).toBe(6000);
    expect(toMinor("60.5")).toBe(6050);
    expect(toMinor(" 1,250.05 ")).toBe(125005);
    expect(toMinor("0.29")).toBe(29);
    for (const bad of ["", "abc", "-5", "1.234", "1e3", "12.", ".5"]) expect(toMinor(bad)).toBeNull();
  });

  it("formats minor units in kwacha and dollars", () => {
    expect(formatMinor(6000, "ZMW")).toBe("K60.00");
    expect(formatMinor(10000000, "ZMW")).toBe("K100,000.00");
    expect(formatMinor(5, "USD")).toBe("US$0.05");
  });

  it("checks the everyday limits (P4)", () => {
    expect(outsideLimits(99, "ZMW", limits)).toBe(true);
    expect(outsideLimits(100, "ZMW", limits)).toBe(false);
    expect(outsideLimits(500000, "USD", limits)).toBe(false);
    expect(outsideLimits(500001, "USD", limits)).toBe(true);
  });

  it("warns only when a price moves by more than half", () => {
    expect(bigChangeWarning(5000, 7500)).toBeNull();
    expect(bigChangeWarning(5000, 2500)).toBeNull();
    expect(bigChangeWarning(5000, 7600)).toContain("52% higher");
    expect(bigChangeWarning(5000, 2400)).toContain("52% lower");
    expect(bigChangeWarning(null, 100000)).toBeNull();
  });

  it("describes a request as old → new in plain words", () => {
    const base = { id: "1", status: "requested", note: "", requested_by: null, decided_by: null, decided_at: null, decision_note: null, created_at: "" } as const;
    const change: PriceRequest = {
      ...base, kind: "change", package: { id: "p", code: "test-50", name: "Test pack", credits: 50, on_sale: false }, code: "test-50", credits: 50,
      name: null, put_on_sale: true, zmw: { amount: 6000, display: "K60.00" }, usd: null, was: { zmw: { amount: 5000, display: "K50.00" }, usd: { amount: 300, display: "US$3.00" } },
    };
    expect(describePriceRequest(change)).toEqual(["Kwacha price: K50.00 → K60.00", "Put back on sale"]);
    const created: PriceRequest = { ...base, kind: "new_package", package: null, code: "starter-30", credits: 30, name: "Starter", put_on_sale: false, zmw: { amount: 3500, display: "K35.00" }, usd: { amount: 200, display: "US$2.00" }, was: null };
    expect(describePriceRequest(created)).toEqual(["New package starter-30: Starter, 30 credits", "Kwacha price K35.00", "Dollar price US$2.00", "Starts off sale"]);
  });

  it("shows the price screen to holders of either permission", () => {
    const user = (permissions: string[]) => ({ permissions }) as unknown as SessionUser;
    expect(maySeePrices(user(["credits.prices.manage"]))).toBe(true);
    expect(maySeePrices(user(["credits.view_all"]))).toBe(true);
    expect(maySeePrices(user(["payments.view_all"]))).toBe(false);
  });
});
