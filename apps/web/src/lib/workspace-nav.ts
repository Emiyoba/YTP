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
  | "clock"
  | "search"
  | "privacy";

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

const mentorshipItem: NavItem = { href: "/app/mentorship", label: "Mentorship", icon: "mentorship", available: true };

/**
 * U6a (D-220): the mentee's mentorship pages, one per feature, under a "Mentorship" heading. The Talent
 * workspace has them at /app/talent/mentorship; every other account at /app/mentorship.
 */
export function menteeNav(base: "/app/talent/mentorship" | "/app/mentorship"): NavItem[] {
  const group = "Mentorship";
  return [
    { href: base, label: "Mentorship home", icon: "mentorship", available: true, exact: true, group },
    { href: `${base}/find`, label: "Find a mentor", icon: "search", available: true, group },
    { href: `${base}/organisations`, label: "Organisations and programmes", icon: "organisation", available: true, group },
    { href: `${base}/requests`, label: "My requests", icon: "requests", available: true, group },
    { href: `${base}/mentorships`, label: "My mentorships", icon: "users", available: true, group },
    { href: `${base}/privacy`, label: "Privacy and blocking", icon: "privacy", available: true, group },
  ];
}

/** The pages of a mentorship's own area (/app/mentorship): the mentee pages, notices, and the Mentor workspace for mentors. */
export function mentorshipAreaNav(isMentor: boolean): NavItem[] {
  return [
    ...menteeNav("/app/mentorship"),
    { href: "/app/mentorship/notifications", label: "Mentorship notifications", icon: "notifications", available: true, group: "More" },
    ...(isMentor ? [{ href: "/app/mentor", label: "Mentor workspace", icon: "overview", available: true, group: "More" } satisfies NavItem] : []),
  ];
}

/** The Learning Centre area (M8.5 B1): the catalogue; "My learning" joins it with enrolment (M8.6). */
export const learningAreaNav: readonly NavItem[] = [
  { href: "/app/learning", label: "Learning Centre", icon: "learning", available: true },
  // M8.6 (A13): the courses this person takes.
  { href: "/app/learning/my", label: "My learning", icon: "profile", available: true },
  // M8.10 (N1): the learning notification list and "Emails about learning".
  { href: "/app/learning/notifications", label: "Notifications", icon: "notifications", available: true },
];

/** Employer workspace: the organisations list, notices and (when payments are on) the wallet. */
export function employerNavFor(payments: boolean): NavItem[] {
  return [
    { href: "/app/employer", label: "Overview", icon: "overview", available: true, exact: true },
    { href: "/app/employer/notifications", label: "Notifications", icon: "notifications", available: true },
    ...(payments ? [{ href: "/app/employer/wallet", label: "Credits and payments", icon: "wallet", available: true } satisfies NavItem] : []),
  ];
}

/** Extra sidebar items that depend on where the person is (U7a, D-220). */
export type NavContext = "organisation";

/**
 * U7a (D-220): inside one organisation (`/app/employer/organisations/{id}/…`), its sections are listed in the
 * sidebar under "This organisation", in place of the old row of pill buttons. Elsewhere, nothing.
 */
export function organisationSectionNav(pathname: string): NavItem[] {
  const match = /^\/app\/employer\/organisations\/([0-9a-f-]{36})(?:\/|$)/i.exec(pathname);
  if (!match) return [];
  const base = `/app/employer/organisations/${match[1]}`;
  const group = "This organisation";
  return [
    { href: base, label: "Organisation overview", icon: "overview", available: true, exact: true, group },
    { href: `${base}/profile`, label: "Profile", icon: "profile", available: true, group },
    { href: `${base}/members`, label: "Members", icon: "users", available: true, group },
    { href: `${base}/verification`, label: "Verification", icon: "verification", available: true, group },
    { href: `${base}/postings`, label: "Postings", icon: "jobs", available: true, group },
    { href: `${base}/talent`, label: "Find talent", icon: "search", available: true, group },
    { href: `${base}/notices`, label: "YTP notices", icon: "flag", available: true, group },
    { href: `${base}/allowances`, label: "Allowances", icon: "sliders", available: true, group },
    { href: `${base}/mentorship`, label: "Mentorship", icon: "mentorship", available: true, group },
    { href: `${base}/learning`, label: "Learning", icon: "learning", available: true, group },
  ];
}

export function contextNav(context: NavContext | undefined, pathname: string): NavItem[] {
  return context === "organisation" ? organisationSectionNav(pathname) : [];
}

/** Mentor workspace: one page per feature since U5 (D-215). */
export const mentorNav: readonly NavItem[] = [
  { href: "/app/mentor", label: "Overview", icon: "overview", available: true, exact: true },
  { href: "/app/mentor/requests", label: "Requests and mentees", icon: "requests", available: true, group: "Mentoring" },
  { href: "/app/mentor/programmes", label: "Programmes", icon: "organisation", available: true, group: "Mentoring" },
  { href: "/app/mentor/sessions", label: "Group sessions", icon: "calendar", available: true, group: "Mentoring" },
  { href: "/app/mentor/library", label: "My library", icon: "library", available: true, group: "Content" },
  { href: "/app/mentor/modules", label: "My modules", icon: "modules", available: true, group: "Content" },
  { href: "/app/mentor/profile", label: "Mentor profile", icon: "profile", available: true, group: "You" },
  { href: "/app/mentor/booking", label: "Booking settings", icon: "clock", available: true, group: "You" },
  { href: "/app/mentor/organisations", label: "Organisations", icon: "verification", available: true, group: "You" },
  { href: "/app/mentor/feedback", label: "Feedback", icon: "feedback", available: true, group: "You" },
];

export const clientNav: readonly NavItem[] = [
  { href: "/app/client", label: "Overview", icon: "overview", available: true, exact: true },
  { ...mentorshipItem },
];

export const partnerNav: readonly NavItem[] = [
  { href: "/app/partner", label: "Overview", icon: "overview", available: true, exact: true },
  { href: "/app/partner/courses", label: "Courses", icon: "learning", available: true },
  // M8.10 (N11): YTP moderation decisions about the trainer's provider record and courses.
  { href: "/app/partner/moderation", label: "Moderation notices", icon: "moderation", available: true },
  { ...mentorshipItem },
];
