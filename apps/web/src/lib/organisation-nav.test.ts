import { describe, expect, it } from "vitest";

import { contextNav, currentItem, employerNavFor, organisationSectionNav } from "@/lib/workspace-nav";

const ID = "01a277cf-f907-7fae-abeb-d95a1f449563";
const BASE = `/app/employer/organisations/${ID}`;

describe("organisation sections in the Employer sidebar (U7a)", () => {
  it("lists the ten sections under one heading, inside an organisation", () => {
    const items = organisationSectionNav(`${BASE}/postings`);
    expect(items.map((i) => i.label)).toEqual([
      "Organisation overview",
      "Profile",
      "Members",
      "Verification",
      "Postings",
      "Find talent",
      "YTP notices",
      "Allowances",
      "Mentorship",
      "Learning",
    ]);
    expect(new Set(items.map((i) => i.group))).toEqual(new Set(["This organisation"]));
    expect(items[0]).toMatchObject({ href: BASE, exact: true });
  });

  it("adds nothing outside an organisation, or on the new-organisation form", () => {
    expect(organisationSectionNav("/app/employer")).toEqual([]);
    expect(organisationSectionNav("/app/employer/organisations/new")).toEqual([]);
    expect(contextNav(undefined, `${BASE}/postings`)).toEqual([]);
  });

  it("marks the deepest matching section current", () => {
    const items = [...employerNavFor(false), ...contextNav("organisation", `${BASE}/postings/x/applications`)];
    expect(currentItem(`${BASE}/postings/${ID}/applications`, items)?.label).toBe("Postings");
    expect(currentItem(BASE, items)?.label).toBe("Organisation overview");
    expect(currentItem(`${BASE}/profile`, items)?.label).toBe("Profile");
  });
});
