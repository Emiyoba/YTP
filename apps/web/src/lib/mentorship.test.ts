import { describe, expect, it } from "vitest";

import { EXPERIENCE_LABEL, FILE_STATUS_LABEL, MODULE_KIND_LABEL, STATUS_LABEL, USAGE_LABEL, actionOwnerLabel, fileSize, materialProgressLabel, moduleDuration, moduleProgressLabel, fromLocalInput, openActionsLabel, sessionLabel, toLocalInput, weekdayName, zonedTime, type SessionRow } from "./mentorship";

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

describe("M7.6a labels", () => {
  it("sizes files in KB and MB", () => {
    expect(fileSize(300)).toBe("1 KB");
    expect(fileSize(350 * 1024)).toBe("350 KB");
    expect(fileSize(Math.round(1.25 * 1024 * 1024))).toBe("1.3 MB");
  });

  it("words what the mentor sees of a share (N12)", () => {
    expect(materialProgressLabel({ first_opened_at: null, done_at: null })).toBe("Not opened yet");
    expect(materialProgressLabel({ first_opened_at: "2027-01-04T06:00:00Z", done_at: null })).toMatch(/^Opened /);
    expect(materialProgressLabel({ first_opened_at: "2027-01-04T06:00:00Z", done_at: "2027-01-05T06:00:00Z" })).toMatch(/^Done /);
  });

  it("words every usage declaration and file state", () => {
    expect(Object.keys(USAGE_LABEL)).toEqual(["own", "permission", "open_licence"]);
    expect(FILE_STATUS_LABEL.pending).toMatch(/security/);
    expect(Object.keys(FILE_STATUS_LABEL)).toHaveLength(5);
  });
});

describe("M7.6b labels", () => {
  it("states module progress as required items done, never as a score", () => {
    expect(moduleProgressLabel({ done: 0, required: 3 })).toBe("0 of 3 required items done");
    expect(moduleProgressLabel({ done: 1, required: 1 })).toBe("1 of 1 required item done");
    expect(moduleProgressLabel({ done: 0, required: 0 })).toBe("No required items");
  });

  it("shows estimated time in hours and minutes", () => {
    expect(moduleDuration(null)).toBeNull();
    expect(moduleDuration(45)).toBe("45 minutes");
    expect(moduleDuration(60)).toBe("1 hour");
    expect(moduleDuration(150)).toBe("2 hours 30 minutes");
  });

  it("names every item kind in plain words", () => {
    expect(Object.keys(MODULE_KIND_LABEL)).toEqual(["topic", "resource", "activity", "reflection", "discussion"]);
    expect(MODULE_KIND_LABEL.reflection).toBe("Reflection question");
  });
});
