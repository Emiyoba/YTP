/** Only links inside YTP's own workspaces are followed (M3.8, D-113); anything else is shown without a link. Safe in client code. */
export function safeNotificationLink(link: string | null): string | null {
  return link && /^\/app\/[A-Za-z0-9/_-]*$/.test(link) ? link : null;
}
