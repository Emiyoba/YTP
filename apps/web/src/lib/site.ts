/**
 * Central brand configuration.
 * Keep copy factual: no invented statistics, testimonials or partners (D-010).
 *
 * U8 (D-220, V4) replaces D-024: the public header links Opportunities, Mentorship,
 * Learning (marked "Coming soon") and About. /marketplace still exists but is not linked.
 */
export const site = {
  name: "Youth Talent Portal",
  shortName: "YTP",
  owner: "Miotech IT Solutions",
  ownerShort: "Miotech",
  poweredBy: "Powered by Miotech",
  tagline: "Your Talent. Your Opportunities. Your Future.",
  description:
    "The Youth Talent Portal connects young people in Zambia with jobs, internships, skills work, mentorship and learning. Owned and operated by Miotech IT Solutions.",
} as const;

export type NavItem = { href: string; label: string };

/** The public header (U8). `soon` marks a module that is not open yet. */
export const publicNav: readonly (NavItem & { soon?: boolean })[] = [
  { href: "/opportunities", label: "Opportunities" },
  { href: "/mentorship", label: "Mentorship" },
  { href: "/learning", label: "Learning", soon: true },
  { href: "/about", label: "About" },
];

export const authNav = {
  login: { href: "/login", label: "Log in" },
  register: { href: "/register", label: "Register" },
} as const;

/** Returns true when `href` should be shown as the active nav item for `pathname`. */
export function isActivePath(pathname: string, href: string): boolean {
  if (href === "/") return pathname === "/";
  return pathname === href || pathname.startsWith(`${href}/`);
}
