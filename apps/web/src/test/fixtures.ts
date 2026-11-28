import type { SessionUser } from "@/lib/auth/types";

/** A signed-in, verified Youth user as returned by GET /api/v1/me. */
export function sessionUser(overrides: Partial<SessionUser> = {}): SessionUser {
  return {
    id: "00000000-0000-0000-0000-000000000001",
    first_name: "Chanda",
    last_name: "Mwale",
    full_name: "Chanda Mwale",
    email: "chanda@example.org",
    email_verified: true,
    status: "active",
    roles: [{ slug: "youth", name: "Youth", workspace: "talent" }],
    permissions: ["workspace.talent.access"],
    workspaces: [{ slug: "talent", name: "Talent" }],
    active_workspace: "talent",
    ...overrides,
  };
}
