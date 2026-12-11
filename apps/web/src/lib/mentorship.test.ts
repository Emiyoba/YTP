import { describe, expect, it } from "vitest";

import { EXPERIENCE_LABEL, STATUS_LABEL, actionOwnerLabel, fromLocalInput, openActionsLabel, sessionLabel, toLocalInput, weekdayName, zonedTime, type SessionRow } from "./mentorship";

describe("mentorship labels", () => {
  it("names ISO weekdays from Monday", () => {
    expect(weekdayName(1)).toBe("Monday");
    expect(weekdayName(7)).toBe("Sunday");
    expect(weekdayName(8)).toBe("");
  });

  it("words every status and experience band", () => {
    expect(STATUS_LABEL.paused).toMatch(/not visible/);
    expect(Object.keys(EXPERIENCE_LABEL)).toHaveLength(4);
  });
});

describe("session times (H20)", () => {
  it("shows a time in the viewer's zone and names it", () => {
    expect(zonedTime("2027-01-05T07:00:00Z", "Africa/Lusaka")).toMatch(/09:00 \(Africa\/Lusaka\)$/);
    expect(zonedTime("2027-01-05T07:00:00Z", "Europe/London")).toMatch(/07:00 \(Europe\/London\)$/);
  });

  it("round-trips a local input value, across daylight saving", () => {
    expect(toLocalInput("2027-01-05T07:00:00Z", "Africa/Lusaka")).toBe("2027-01-05T09:00");
    expect(fromLocalInput("2027-01-05T09:00", "Africa/Lusaka")).toBe("2027-01-05T07:00:00Z");
    expect(fromLocalInput("2027-07-05T09:00", "Europe/London")).toBe("2027-07-05T08:00:00Z");
    expect(fromLocalInput("2027-01-05T09:00", "Europe/London")).toBe("2027-01-05T09:00:00Z");
  });

  it("words a session from the viewer's side", () => {
    const base = { status: "proposed", proposed_by_you: false, reschedule: null, cancellation: null } as unknown as SessionRow;
    expect(sessionLabel(base)).toBe("Waiting for you to confirm");
    expect(sessionLabel({ ...base, status: "cancelled", cancellation: { kind: "mentorship_ended", by_you: false, reason: null, late: false } })).toMatch(/mentorship ended/);
  });
});

describe("M7.5b labels", () => {
  it("counts open actions for the lists", () => {
    expect(openActionsLabel(0)).toBeNull();
    expect(openActionsLabel(1)).toBe("1 open action");
    expect(openActionsLabel(2)).toBe("2 open actions");
  });

  it("names who owns an action from the viewer's side", () => {
    expect(actionOwnerLabel({ owner: "mentee", mine: true })).toBe("Yours");
    expect(actionOwnerLabel({ owner: "mentor", mine: false })).toBe("The mentor's");
    expect(actionOwnerLabel({ owner: "mentee", mine: false })).toBe("The mentee's");
  });
});
