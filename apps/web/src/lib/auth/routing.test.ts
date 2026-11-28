import { describe, expect, it } from "vitest";

import { canAccessWorkspace, hasPermission, homeFor, safeNext } from "./routing";
import { sessionUser } from "@/test/fixtures";

describe("homeFor", () => {
  it("sends unverified users to confirm their email first", () => {
    expect(homeFor(sessionUser({ email_verified: false }))).toBe("/verify-email");
  });

  it("uses the remembered workspace, then the first authorised one", () => {
    const multi = sessionUser({
      workspaces: [
        { slug: "talent", name: "Talent" },
        { slug: "mentor", name: "Mentor" },
      ],
      active_workspace: "mentor",
    });
    expect(homeFor(multi)).toBe("/app/mentor");
    expect(homeFor({ ...multi, active_workspace: null })).toBe("/app/talent");
  });

  it("falls back to account settings when the user has no workspace", () => {
    expect(homeFor(sessionUser({ workspaces: [], active_workspace: null, roles: [] }))).toBe("/app/account");
  });
});

describe("safeNext (open-redirect protection)", () => {
  it.each(["/app", "/app/admin/users?page=2", "/app/account"])("accepts application path %s", (path) => {
    expect(safeNext(path)).toBe(path);
  });

  it.each([
    null,
    "",
    "https://evil.example/app",
    "//evil.example/app",
    "/\\evil.example",
    "/login",
    "/application",
    "javascript:alert(1)",
    "/app/../login",
  ])("rejects %s", (path) => {
    expect(safeNext(path)).toBeNull();
  });
});

describe("permission helpers", () => {
  it("check workspaces and permissions from the API response", () => {
    const user = sessionUser();
    expect(canAccessWorkspace(user, "talent")).toBe(true);
    expect(canAccessWorkspace(user, "admin")).toBe(false);
    expect(hasPermission(user, "workspace.talent.access")).toBe(true);
    expect(hasPermission(user, "users.view")).toBe(false);
  });
});
