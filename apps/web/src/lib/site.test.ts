import { describe, expect, it } from "vitest";

import { authNav, isActivePath, site } from "./site";

describe("site config", () => {
  it("uses the approved brand and tagline", () => {
    expect(site.name).toBe("Youth Talent Portal");
    expect(site.poweredBy).toBe("Powered by Miotech");
    expect(site.tagline).toBe("Your Talent. Your Opportunities. Your Future.");
  });

  it("links only to the account entry points", () => {
    expect(Object.values(authNav).map((i) => i.href)).toEqual(["/login", "/register"]);
  });
});

describe("isActivePath", () => {
  it("matches home only exactly", () => {
    expect(isActivePath("/", "/")).toBe(true);
    expect(isActivePath("/about", "/")).toBe(false);
  });

  it("matches a section and its sub-pages but not lookalike paths", () => {
    expect(isActivePath("/app/admin", "/app/admin")).toBe(true);
    expect(isActivePath("/app/admin/users", "/app/admin")).toBe(true);
    expect(isActivePath("/app/administrator", "/app/admin")).toBe(false);
  });
});
