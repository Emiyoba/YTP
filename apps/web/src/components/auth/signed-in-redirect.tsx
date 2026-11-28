import { redirectIfSignedIn } from "@/lib/auth/session";

/**
 * Sends signed-in visitors of guest pages (login, register) to their
 * workspace. Render inside <Suspense>: it reads request cookies.
 */
export async function SignedInRedirect() {
  await redirectIfSignedIn();
  return null;
}
