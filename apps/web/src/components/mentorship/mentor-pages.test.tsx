import { render, screen } from "@testing-library/react";
import { describe, expect, it } from "vitest";

import { StatTile } from "@/components/ui/stat-tile";
import { mentorPathForHash } from "./mentor-hash-forward";

describe("old one-page mentor links (U5)", () => {
  it("sends each old section link to its page", () => {
    expect(mentorPathForHash("#mentor-programmes-heading")).toBe("/app/mentor/programmes"); // sent in M7.8b programme notices
    expect(mentorPathForHash("#mentor-requests")).toBe("/app/mentor/requests");
    expect(mentorPathForHash("#mentor-group-sessions")).toBe("/app/mentor/sessions");
    expect(mentorPathForHash("#mentor-library")).toBe("/app/mentor/library");
    expect(mentorPathForHash("#mentor-modules")).toBe("/app/mentor/modules");
    expect(mentorPathForHash("#mentor-feedback")).toBe("/app/mentor/feedback");
    expect(mentorPathForHash("#mentor-profile")).toBe("/app/mentor/profile");
    expect(mentorPathForHash("#mentor-booking")).toBe("/app/mentor/booking");
    expect(mentorPathForHash("#mentor-organisations")).toBe("/app/mentor/organisations");
  });

  it("leaves the overview alone without a known section", () => {
    expect(mentorPathForHash("")).toBeNull();
    expect(mentorPathForHash("#")).toBeNull();
    expect(mentorPathForHash("#main")).toBeNull();
  });
});

describe("StatTile", () => {
  it("is one link carrying its label, value and hint", () => {
    render(<StatTile href="/app/mentor/requests" label="Requests waiting" value={2} hint="Answer them within 7 days" attention />);
    const link = screen.getByRole("link", { name: /Requests waiting/ });
    expect(link).toHaveAttribute("href", "/app/mentor/requests");
    expect(link).toHaveTextContent("Requests waiting2Answer them within 7 days");
  });
});
