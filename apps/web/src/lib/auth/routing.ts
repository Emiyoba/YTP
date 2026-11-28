import type { SessionUser, WorkspaceSlug } from "./types";

/** URL of each workspace's dashboard. */
export const workspacePaths: Record<WorkspaceSlug, string> = {
  talent: "/app/talent",
  employer: "/app/employer",
  client: "/app/client",
  mentor: "/app/mentor",
  partner: "/app/partner",
  admin: "/app/admin",
};

/**
 * Where a signed-in user should land: their remembered (or first authorised)
 * workspace. Unverified users must confirm their email first.
 */
export function homeFor(user: SessionUser): string {
  if (!user.email_verified) return "/verify-email";
  const workspace = user.active_workspace ?? user.workspaces[0]?.slug;
  return workspace ? workspacePaths[workspace] : "/app/account";
}

/**
 * Only same-site application paths are accepted as a post-login destination,
 * so `?next=` cannot be abused as an open redirect.
 */
export function safeNext(next: string | null | undefined): string | null {
  if (!next || !next.startsWith("/") || next.startsWith("//") || next.includes("\\")) return null;
  try {
    const url = new URL(next, "http://ytp.invalid");
    const inApp = url.pathname === "/app" || url.pathname.startsWith("/app/");
    return url.origin === "http://ytp.invalid" && inApp ? url.pathname + url.search : null;
  } catch {
    return null;
  }
}

export function canAccessWorkspace(user: SessionUser, workspace: WorkspaceSlug): boolean {
  return user.workspaces.some((w) => w.slug === workspace);
}

export function hasPermission(user: SessionUser, permission: string): boolean {
  return user.permissions.includes(permission);
}
