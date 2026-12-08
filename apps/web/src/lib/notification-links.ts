/**
 * Only links inside YTP are followed (M3.8, D-113): its own workspaces, and (M3.10, D-135) the public
 * page of one posting, where job alerts and recommendations lead. Anything else is shown without a
 * link. Safe in client code.
 */
export function safeNotificationLink(link: string | null): string | null {
  if (!link) return null;
  return /^\/app\/[A-Za-z0-9/_-]*$/.test(link) || /^\/opportunities\/[A-Za-z0-9-]+$/.test(link) ? link : null;
}
