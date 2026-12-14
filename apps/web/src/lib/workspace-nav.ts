/**
 * Navigation for every workspace sidebar and phone menu (UI step U2, D-211).
 *
 * The lists are plain data so a server layout can pass them to the client sidebar. Icons are named
 * by key and drawn by `components/app/workspace-sidebar.tsx`. Every link points at a page that
 * already exists; nothing here adds a feature (Y4, Y6).
 */
export type NavIcon =
  | "overview"
  | "profile"
  | "cvs"
  | "jobs"
  | "marketplace"
  | "mentorship"
  | "learning"
  | "wallet"
  | "settings"
  | "notifications"
  | "organisation"
  | "users"
  | "roleRequests"
  | "verification"
  | "flag"
  | "catalogue"
  | "moderation"
  | "safeguarding"
  | "decisions"
  | "monitoring"
  | "sliders"
  | "video"
  | "registry"
  | "accessLog"
  | "finance"
  | "audit"
  | "requests"
  | "calendar"
  | "library"
  | "modules"
  | "feedback"
  | "clock";

export type NavItem = {
  href: string;
  label: string;
  icon: NavIcon;
  available: boolean;
  /** Match only the exact path (Overview), not sub-pages. */
  exact?: boolean;
  /** Heading the item is listed under; items without one come first. */
  group?: string;
};

export function isCurrent(pathname: string, item: NavItem): boolean {
  if (item.href.includes("#")) return false; // a place on a page, never "the current page"
  if (item.exact) return pathname === item.href;
  return pathname === item.href || pathname.startsWith(`${item.href}/`);
}

/** The one item to mark current: the most specific match, so /registry/access-log is not also /registry. */
export function currentItem<T extends NavItem>(pathname: string, items: readonly T[]): T | undefined {
  return items
    .filter((item) => isCurrent(pathname, item))
    .sort((a, b) => b.href.length - a.href.length)[0];
}

const mentorshipItem: NavItem = { href: "/app/mentorship", label: "Find a mentor", icon: "mentorship", available: true };

/** Employer workspace: the organisations list, notices and (when payments are on) the wallet. */
export function employerNavFor(payments: boolean): NavItem[] {
  return [
    { href: "/app/employer", label: "Overview", icon: "overview", available: true, exact: true },
    { href: "/app/employer/notifications", label: "Notifications", icon: "notifications", available: true },
    ...(payments ? [{ href: "/app/employer/wallet", label: "Credits and payments", icon: "wallet", available: true } satisfies NavItem] : []),
  ];
}

/**
 * Mentor workspace. Its features share one page until U5 splits it (needs approval), so the
 * sidebar jumps to each part of that page.
 */
export const mentorNav: readonly NavItem[] = [
  { href: "/app/mentor", label: "Overview", icon: "overview", available: true, exact: true },
  { href: "/app/mentor#mentor-requests", label: "Requests and mentees", icon: "requests", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-programmes", label: "Programmes", icon: "organisation", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-group-sessions", label: "Group sessions", icon: "calendar", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-library", label: "My library", icon: "library", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-modules", label: "My modules", icon: "modules", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-feedback", label: "Feedback summary", icon: "feedback", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-profile", label: "Mentor profile", icon: "profile", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-booking", label: "Booking settings", icon: "clock", available: true, group: "On this page" },
  { href: "/app/mentor#mentor-organisations", label: "Organisations", icon: "verification", available: true, group: "On this page" },
];

export const clientNav: readonly NavItem[] = [
  { href: "/app/client", label: "Overview", icon: "overview", available: true, exact: true },
  { ...mentorshipItem },
];

export const partnerNav: readonly NavItem[] = [
  { href: "/app/partner", label: "Overview", icon: "overview", available: true, exact: true },
  { ...mentorshipItem },
];
