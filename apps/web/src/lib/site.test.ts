import { describe, expect, it } from "vitest";

import { isActivePath, mainNav, site } from "./site";

describe("site config", () => {
  it("uses the approved brand and tagline", () => {
    expect(site.name).toBe("Youth Talent Portal");
    expect(site.poweredBy).toBe("Powered by IAZ");
    expect(site.tagline).toBe("Your Talent. Your Opportunities. Your Future.");
  });

  it("links every public page in the main nav", () => {
    expect(mainNav.map((i) => i.href)).toEqual([
      "/",
      "/about",
      "/opportunities",
      "/marketplace",
      "/mentorship",
      "/learning",
    ]);
  });
});

describe("isActivePath", () => {
  it("matches home only exactly", () => {
    expect(isActivePath("/", "/")).toBe(true);
    expect(isActivePath("/about", "/")).toBe(false);
  });

  it("matches a section and its sub-pages but not lookalike paths", () => {
    expect(isActivePath("/learning", "/learning")).toBe(true);
    expect(isActivePath("/learning/course-1", "/learning")).toBe(true);
    expect(isActivePath("/learning-extra", "/learning")).toBe(false);
  });
});
