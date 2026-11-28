/**
 * Server-side session access (Data Access Layer). Server Components only.
 *
 * The browser's cookies for this site include the API's httpOnly session
 * cookie (both run under the same parent domain; locally, cookies are not
 * port-specific on `localhost`). They are forwarded to the API over the
 * internal network; the API decides who the user is. Nothing here trusts the
 * client, and every API endpoint enforces its own permissions regardless.
 */
import { cookies, headers } from "next/headers";
import { redirect } from "next/navigation";
import { cache } from "react";

import { serverApiBaseUrl } from "@/lib/api";
import { homeFor } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";

export type SessionResult =
  | { status: "authenticated"; user: SessionUser }
  | { status: "unauthenticated" }
  | { status: "suspended" }
  | { status: "unavailable" };

/** GET from the API as the current user (server-side). */
export async function serverApiGet(path: string): Promise<Response> {
  const [cookieStore, headerStore] = await Promise.all([cookies(), headers()]);
  const host = headerStore.get("host") ?? "localhost:3000";
  const proto = headerStore.get("x-forwarded-proto") ?? "http";

  return fetch(`${serverApiBaseUrl()}${path}`, {
    headers: {
      Accept: "application/json",
      Cookie: cookieStore.toString(),
      // Sanctum treats requests from its stateful domains (the web app) as SPA
      // requests and reads the session cookie.
      Referer: `${proto}://${host}/`,
    },
    cache: "no-store",
    signal: AbortSignal.timeout(8000),
  });
}

/** The signed-in user, read once per request. */
export const getSession = cache(async (): Promise<SessionResult> => {
  try {
    const res = await serverApiGet("/me");
    if (res.status === 401 || res.status === 419) return { status: "unauthenticated" };
    if (res.status === 403) return { status: "suspended" };
    if (!res.ok) return { status: "unavailable" };
    const body = (await res.json()) as { user: SessionUser };
    return { status: "authenticated", user: body.user };
  } catch {
    return { status: "unavailable" };
  }
});

/**
 * For protected pages: returns the user or redirects. Unverified users are
 * sent to /verify-email unless `allowUnverified` is set.
 */
export async function requireUser(options: { allowUnverified?: boolean; next?: string } = {}): Promise<SessionUser> {
  const session = await getSession();

  if (session.status === "unauthenticated") {
    redirect(options.next ? `/login?next=${encodeURIComponent(options.next)}` : "/login");
  }
  if (session.status === "suspended") redirect("/login?reason=suspended");
  if (session.status === "unavailable") throw new Error("The YTP API is unavailable.");

  if (!session.user.email_verified && !options.allowUnverified) redirect("/verify-email");
  return session.user;
}

/** For guest-only pages (login, register): signed-in users go to their workspace. */
export async function redirectIfSignedIn(): Promise<void> {
  const session = await getSession();
  if (session.status === "authenticated") redirect(homeFor(session.user));
}
