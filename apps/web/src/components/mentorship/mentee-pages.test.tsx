import { describe, expect, it } from "vitest";

import { menteeNav, mentorshipAreaNav } from "@/lib/workspace-nav";
import { menteePathForHash } from "./mentee-hash-forward";

describe("old one-page mentee links (U6a)", () => {
  it("sends each old section link to its page", () => {
    // Sent in M7.7a programme notices.
    expect(menteePathForHash("#my-programmes-heading", "/app/mentorship")).toBe("/app/mentorship/organisations");
    expect(menteePathForHash("#programmes", "/app/talent/mentorship")).toBe("/app/talent/mentorship/organisations");
    expect(menteePathForHash("#organisations", "/app/mentorship")).toBe("/app/mentorship/organisations");
    expect(menteePathForHash("#find", "/app/mentorship")).toBe("/app/mentorship/find");
    expect(menteePathForHash("#requests-heading", "/app/mentorship")).toBe("/app/mentorship/requests");
    expect(menteePathForHash("#mentorships", "/app/mentorship")).toBe("/app/mentorship/mentorships");
    expect(menteePathForHash("#group-sessions", "/app/mentorship")).toBe("/app/mentorship/mentorships");
    expect(menteePathForHash("#blocks", "/app/mentorship")).toBe("/app/mentorship/privacy");
    expect(menteePathForHash("#views-heading", "/app/mentorship")).toBe("/app/mentorship/privacy");
  });

  it("leaves the home page alone without a known section", () => {
    expect(menteePathForHash("", "/app/mentorship")).toBeNull();
    expect(menteePathForHash("#main", "/app/mentorship")).toBeNull();
  });
});

describe("mentee navigation (U6a)", () => {
  it("lists the six pages under one heading, for either base", () => {
    for (const base of ["/app/talent/mentorship", "/app/mentorship"] as const) {
      const items = menteeNav(base);
      expect(items.map((i) => i.href)).toEqual(["", "/find", "/organisations", "/requests", "/mentorships", "/privacy"].map((p) => base + p));
      expect(items.every((i) => i.group === "Mentorship" && i.available)).toBe(true);
      expect(items[0].exact).toBe(true);
    }
  });

  it("adds notices, and the Mentor workspace only for mentors, in the mentorship area", () => {
    expect(mentorshipAreaNav(false).map((i) => i.label)).not.toContain("Mentor workspace");
    expect(mentorshipAreaNav(true).at(-1)).toMatchObject({ href: "/app/mentor", label: "Mentor workspace" });
    expect(mentorshipAreaNav(false).map((i) => i.href)).toContain("/app/mentorship/notifications");
  });
});
