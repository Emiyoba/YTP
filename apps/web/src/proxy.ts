import { NextResponse, type NextRequest } from "next/server";

/**
 * Optimistic gate for the application area: without a session (or Laravel
 * "remember me") cookie there is no point rendering /app pages, so go straight
 * to the login page.
 *
 * This is NOT the security boundary. The API authorises every request, and
 * every /app page re-checks the session server-side (lib/auth/session.ts).
 */
const SESSION_COOKIE = "ytp_session";
const REMEMBER_PREFIX = "remember_web_";

export function proxy(request: NextRequest) {
  const cookies = request.cookies.getAll();
  const mayBeSignedIn = cookies.some((c) => c.name === SESSION_COOKIE || c.name.startsWith(REMEMBER_PREFIX));

  if (!mayBeSignedIn) {
    const login = new URL("/login", request.url);
    login.searchParams.set("next", request.nextUrl.pathname + request.nextUrl.search);
    return NextResponse.redirect(login);
  }
  return NextResponse.next();
}

export const config = {
  matcher: ["/app", "/app/:path*"],
};
