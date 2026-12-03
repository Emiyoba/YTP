/**
 * A full page load to `url`. Used whenever the signed-in state changes (sign-in, registration,
 * sign-out, email confirmation, workspace switch): Next.js keeps pages you have left alive but
 * hidden (cacheComponents), so a client-side move could bring back a copy rendered for the
 * previous state, for example the login page still "signing in", or a header still showing
 * "Log in". A full load starts clean. Kept in its own module so tests can replace it.
 */
export function goTo(url: string): void {
  window.location.assign(url);
}
