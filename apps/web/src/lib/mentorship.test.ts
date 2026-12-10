import { describe, expect, it } from "vitest";

import { EXPERIENCE_LABEL, STATUS_LABEL, weekdayName } from "./mentorship";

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
